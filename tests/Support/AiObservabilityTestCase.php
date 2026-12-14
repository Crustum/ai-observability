<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Support;

use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Table;
use Cake\TestSuite\TestCase;
use Crustum\AiObservability\Context\TraceContext;
use Crustum\AiObservability\Model\Table\ObservatoryEventsTable;
use Crustum\AiObservability\Model\Table\SpansTable;
use Crustum\AiObservability\Model\Table\TracesTable;
use Crustum\AiObservability\Pricing\ConfigCostCalculator;
use Crustum\AiObservability\Recording\DatabaseRecorder;
use Crustum\AiObservability\Recording\InternalEventSerializer;
use Crustum\AiObservability\Recording\PersistenceRecorder;
use Crustum\AiObservability\Recording\RecordingPipeline;
use Crustum\AiObservability\Redaction\DefaultRedactor;
use Crustum\AiObservability\Redaction\RedactionManager;
use Crustum\AiObservability\Repositories\DatabaseTraceQueryRepository;
use Crustum\AiObservability\Repositories\DatabaseTraceRepository;
use Crustum\AiObservability\Sampling\ConfigSampler;
use Crustum\AiObservability\Sampling\SamplingRecorder;
use Crustum\AiObservability\Support\PayloadLimiter;

/**
 * AiObservabilityTestCase
 *
 * Builds isolated recorder stacks against the test database.
 */
abstract class AiObservabilityTestCase extends TestCase
{
    use LocatorAwareTrait;

    /**
     * @var list<array{job: object, connection: string, queue: string}>
     */
    protected array $dispatched = [];

    /**
     * @var array<string, mixed>
     */
    protected array $fixtures = [];

    /**
     * @var \Crustum\AiObservability\Recording\PersistenceRecorder|null
     */
    protected ?PersistenceRecorder $persistence = null;

    /**
     * Set up the test database and configuration.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        Configure::write('AiObservability', [
            'enabled' => true,
            'debug' => false,
            'path' => 'ai-observability',
            'ui' => [
                'path' => 'ai-observability',
            ],
            'connection' => null,
            'recording_mode' => 'sync',
            'queue' => [
                'connection' => null,
                'name' => 'default',
                'max_payload_bytes' => 180_000,
            ],
            'capture' => [
                'prompts' => true,
                'responses' => true,
                'tool_arguments' => true,
                'tool_results' => true,
                'embeddings' => false,
                'stack_traces' => false,
            ],
            'payloads' => [
                'max_bytes' => 100_000,
            ],
            'redaction' => [
                'replacement' => '[REDACTED]',
                'keys' => [
                    'authorization',
                    'api_key',
                    'apikey',
                    'access_token',
                    'refresh_token',
                    'password',
                    'secret',
                    'client_secret',
                    'cookie',
                    'set-cookie',
                    'private_key',
                ],
                'paths' => [],
            ],
            'sampling' => [
                'rate' => 1.0,
                'always_record_failures' => true,
                'always_record_slow_traces_ms' => 10_000,
                'max_buffered_events' => 100,
            ],
            'retention' => [
                'days' => 14,
            ],
            'recovery' => [
                'stale_after_minutes' => 15,
            ],
            'pricing' => [
                '_meta' => [
                    'version' => null,
                    'effective_date' => null,
                ],
            ],
            'dashboard' => [
                'max_spans_per_trace' => 1_000,
                'max_events_per_trace' => 1_000,
                'max_filter_options' => 100,
            ],
        ]);

        $this->dispatched = [];
        $this->persistence = null;
        $this->truncateTables();
        $this->getTableLocator()->clear();
    }

    /**
     * Remove all rows from the observability tables.
     *
     * @return void
     */
    protected function truncateTables(): void
    {
        $connection = ConnectionManager::get('test');
        $connection->execute('DELETE FROM ai_observatory_events');
        $connection->execute('DELETE FROM ai_observatory_spans');
        $connection->execute('DELETE FROM ai_observatory_traces');
    }

    /**
     * Get the traces table on the test connection.
     *
     * @return \Crustum\AiObservability\Model\Table\TracesTable Traces table.
     */
    protected function traces(): TracesTable
    {
        /** @var \Crustum\AiObservability\Model\Table\TracesTable $table */
        $table = $this->getTableLocator()->get('Traces', [
            'className' => TracesTable::class,
            'connection' => ConnectionManager::get('test'),
        ]);

        return $table;
    }

    /**
     * Get the spans table on the test connection.
     *
     * @return \Crustum\AiObservability\Model\Table\SpansTable Spans table.
     */
    protected function spans(): SpansTable
    {
        /** @var \Crustum\AiObservability\Model\Table\SpansTable $table */
        $table = $this->getTableLocator()->get('Spans', [
            'className' => SpansTable::class,
            'connection' => ConnectionManager::get('test'),
        ]);

        return $table;
    }

    /**
     * Get the events table on the test connection.
     *
     * @return \Crustum\AiObservability\Model\Table\ObservatoryEventsTable Events table.
     */
    protected function events(): ObservatoryEventsTable
    {
        /** @var \Crustum\AiObservability\Model\Table\ObservatoryEventsTable $table */
        $table = $this->getTableLocator()->get('ObservatoryEvents', [
            'className' => ObservatoryEventsTable::class,
            'connection' => ConnectionManager::get('test'),
        ]);

        return $table;
    }

    /**
     * Build the default redactor from configuration.
     *
     * @return \Crustum\AiObservability\Redaction\DefaultRedactor Default redactor.
     */
    protected function defaultRedactor(): DefaultRedactor
    {
        return new DefaultRedactor(
            (array)Configure::read('AiObservability.redaction.keys', []),
            (array)Configure::read('AiObservability.redaction.paths', []),
            (string)Configure::read('AiObservability.redaction.replacement', '[REDACTED]'),
        );
    }

    /**
     * Build a payload limiter from configuration.
     *
     * @return \Crustum\AiObservability\Support\PayloadLimiter Payload limiter.
     */
    protected function limiter(): PayloadLimiter
    {
        return new PayloadLimiter((int)Configure::read('AiObservability.payloads.max_bytes', 100_000));
    }

    /**
     * Build a trace context.
     *
     * @return \Crustum\AiObservability\Context\TraceContext Trace context.
     */
    protected function context(): TraceContext
    {
        return new TraceContext(new RedactionManager($this->defaultRedactor()), $this->limiter());
    }

    /**
     * Build the database recorder.
     *
     * @param \Crustum\AiObservability\Context\TraceContext|null $context Trace context.
     * @return \Crustum\AiObservability\Recording\DatabaseRecorder Database recorder.
     */
    protected function databaseRecorder(?TraceContext $context = null): DatabaseRecorder
    {
        return new DatabaseRecorder(
            $context ?? $this->context(),
            new ConfigCostCalculator(),
        );
    }

    /**
     * Build the sampling recorder.
     *
     * @param \Crustum\AiObservability\Recording\DatabaseRecorder|null $recorder Database recorder.
     * @return \Crustum\AiObservability\Sampling\SamplingRecorder Sampling recorder.
     */
    protected function samplingRecorder(?DatabaseRecorder $recorder = null): SamplingRecorder
    {
        return new SamplingRecorder(
            $recorder ?? $this->databaseRecorder(),
            new ConfigSampler(),
        );
    }

    /**
     * Build the recording pipeline wired to the test dispatcher.
     *
     * @param \Crustum\AiObservability\Context\TraceContext|null $context Trace context.
     * @return \Crustum\AiObservability\Recording\RecordingPipeline Recording pipeline.
     */
    public function pipeline(?TraceContext $context = null): RecordingPipeline
    {
        $redactor = new RedactionManager($this->defaultRedactor());
        $limiter = $this->limiter();
        $context ??= new TraceContext($redactor, $limiter);
        $this->persistence = new PersistenceRecorder(
            new SamplingRecorder(
                new DatabaseRecorder($context, new ConfigCostCalculator()),
                new ConfigSampler(),
            ),
            new InternalEventSerializer(),
            function (object $job, string $connection, string $queue): void {
                $this->dispatched[] = [
                    'job' => $job,
                    'connection' => $connection,
                    'queue' => $queue,
                ];
            },
        );

        return new RecordingPipeline(
            $this->persistence,
            $redactor,
            $limiter,
            $context,
        );
    }

    /**
     * Flush the persistence recorder behind the last built pipeline.
     *
     * @return void
     */
    protected function flushPersistence(): void
    {
        $this->persistence?->flush();
    }

    /**
     * Build the trace query repository.
     *
     * @return \Crustum\AiObservability\Repositories\DatabaseTraceQueryRepository Query repository.
     */
    protected function queryRepository(): DatabaseTraceQueryRepository
    {
        return new DatabaseTraceQueryRepository(
            new RedactionManager($this->defaultRedactor()),
            $this->limiter(),
            $this->traces(),
            $this->spans(),
            $this->events(),
        );
    }

    /**
     * Build the trace repository.
     *
     * @return \Crustum\AiObservability\Repositories\DatabaseTraceRepository Trace repository.
     */
    protected function traceRepository(): DatabaseTraceRepository
    {
        return new DatabaseTraceRepository($this->traces(), $this->spans(), $this->events());
    }

    /**
     * Count rows in the given table.
     *
     * @param \Cake\ORM\Table $table Table instance.
     * @return int Row count.
     */
    protected function countRows(Table $table): int
    {
        return $table->find()->count();
    }
}
