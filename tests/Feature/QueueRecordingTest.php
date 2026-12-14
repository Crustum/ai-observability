<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Feature;

use Cake\Chronos\Chronos;
use Cake\Core\Configure;
use Cake\Queue\Job\Message;
use Cake\Queue\QueueManager;
use Cake\Queue\TestSuite\QueueTrait;
use Cake\Queue\TestSuite\TestQueueClient;
use Crustum\AiObservability\AiObservabilityPlugin;
use Crustum\AiObservability\Context\TraceContext;
use Crustum\AiObservability\Data\EventRecorded;
use Crustum\AiObservability\Data\SpanFinished;
use Crustum\AiObservability\Data\SpanStarted;
use Crustum\AiObservability\Data\ThrowableData;
use Crustum\AiObservability\Data\TokenUsage;
use Crustum\AiObservability\Data\TraceFinished;
use Crustum\AiObservability\Data\TraceStarted;
use Crustum\AiObservability\Enum\SpanStatus;
use Crustum\AiObservability\Enum\SpanType;
use Crustum\AiObservability\Enum\TraceStatus;
use Crustum\AiObservability\Job\PersistRecordedEventsJob;
use Crustum\AiObservability\Pricing\ConfigCostCalculator;
use Crustum\AiObservability\Queue\Middleware\PropagateAiTraceContextMiddleware;
use Crustum\AiObservability\Recording\DatabaseRecorder;
use Crustum\AiObservability\Recording\InternalEventSerializer;
use Crustum\AiObservability\Recording\PersistenceRecorder;
use Crustum\AiObservability\Sampling\ConfigSampler;
use Crustum\AiObservability\Sampling\SamplingRecorder;
use Crustum\AiObservability\Test\Support\AiObservabilityTestCase;
use Crustum\AiObservability\Test\Support\ContextProbeJob;
use Crustum\Queue\ContainerRegistry;
use Crustum\Queue\Event\JobDataMutators;
use Crustum\Queue\MiddlewareRunner;
use Crustum\Queue\Processor\MiddlewareProcessor;
use Crustum\Queue\QueuePlugin;
use Enqueue\Null\NullContext;
use Enqueue\Null\NullMessage;
use RuntimeException;
use stdClass;
use TestApp\Application;

/**
 * QueueRecordingTest
 *
 * Covers queue persistence modes and context propagation.
 */
final class QueueRecordingTest extends AiObservabilityTestCase
{
    use QueueTrait;

    /**
     * Reset queue wiring between tests.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        ContextProbeJob::reset();
        JobDataMutators::clear();
        ContainerRegistry::clear();
        Configure::delete('CrustumQueue.sync');
        Configure::delete('CrustumQueue.syncOnly');

        parent::tearDown();
    }

    /**
     * Build a real queue message carrying the given job data.
     *
     * @param array<string, mixed> $data Job data.
     * @return \Cake\Queue\Job\Message Queue message.
     */
    private function queueMessage(array $data): Message
    {
        $body = [
            'class' => [ContextProbeJob::class, 'execute'],
            'data' => $data,
            'args' => [$data],
        ];

        return new Message(
            new NullMessage((string)json_encode($body)),
            new NullContext(),
        );
    }

    /**
     * Boot the plugin against the test application.
     *
     * @return \Crustum\AiObservability\AiObservabilityPlugin Plugin instance.
     */
    private function bootPlugin(): AiObservabilityPlugin
    {
        $plugin = new AiObservabilityPlugin();
        $plugin->bootstrap(new Application(CONFIG));

        return $plugin;
    }

    /**
     * Test that every supported internal event round trips through queue-safe arrays.
     *
     * @return void
     */
    public function testRoundTripsEventsThroughQueueSafeArrays(): void
    {
        $serializer = new InternalEventSerializer();
        $now = Chronos::now();
        $events = [
            new TraceStarted('trace', 'root', 'Queued trace', $now, ['feature' => 'support']),
            new SpanStarted('trace', 'span', 'root', SpanType::Tool, 'Search', $now, [
                'arguments' => ['query' => 'order'],
            ]),
            new SpanFinished(
                'trace',
                'span',
                $now->addSeconds(1),
                SpanStatus::Failed,
                ['result' => 'unavailable'],
                new TokenUsage(8, 3, 2, 1, 11),
                new ThrowableData(RuntimeException::class, 'Failed safely'),
            ),
            new EventRecorded('trace', 'span', 'provider_failed', $now, ['attempt' => 1]),
            new TraceFinished(
                'trace',
                $now->addSeconds(1),
                TraceStatus::Failed,
                new ThrowableData(RuntimeException::class, 'Failed safely'),
            ),
        ];

        foreach ($events as $event) {
            $payload = $serializer->serialize($event);

            $this->assertIsArray($payload);
            $this->assertEquals($event, $serializer->unserialize($payload));
        }

        $this->assertNull($serializer->serialize(new stdClass()));
        $this->assertNull($serializer->unserialize(['type' => 'unknown']));
    }

    /**
     * Test that one redacted internal event batch is dispatched to the configured queue.
     *
     * @return void
     */
    public function testDispatchesOneBatchToConfiguredQueue(): void
    {
        Configure::write('AiObservability.recording_mode', 'queue');
        Configure::write('AiObservability.queue.name', 'observatory');

        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a2002';
        $rootSpanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a2003';
        $now = Chronos::now();
        $pipeline = $this->pipeline();
        $pipeline->record(new TraceStarted($traceId, $rootSpanId, 'Queued trace', $now));
        $pipeline->record(new SpanStarted(
            $traceId,
            $rootSpanId,
            null,
            SpanType::Agent,
            'Queued agent',
            $now,
            ['password' => 'queue-secret'],
        ));
        $pipeline->record(new SpanFinished($traceId, $rootSpanId, $now->addSeconds(1), SpanStatus::Successful));
        $pipeline->record(new TraceFinished($traceId, $now->addSeconds(1), TraceStatus::Successful));

        $this->assertCount(0, $this->dispatched);

        $this->flushPersistence();

        $this->assertCount(1, $this->dispatched);

        $dispatched = $this->dispatched[0];

        $this->assertSame('observatory', $dispatched['queue']);
        $this->assertInstanceOf(PersistRecordedEventsJob::class, $dispatched['job']);

        /** @var \Crustum\AiObservability\Job\PersistRecordedEventsJob $job */
        $job = $dispatched['job'];
        $payloads = $job->payloads();

        $this->assertNotEmpty($payloads);
        $this->assertSame('trace_started', $payloads[0]['type']);
        $this->assertSame('[REDACTED]', $payloads[1]['request']['password']);
        $this->assertLessThan(
            strlen((string)json_encode($payloads)) + 2_000,
            $job->payloadBytes(),
        );
        $this->assertSame(0, $this->countRows($this->traces()));

        $job->run(new InternalEventSerializer(), $this->samplingRecorder(), $payloads);

        $trace = $this->traces()->find()->first();

        $this->assertNotNull($trace);
        $this->assertSame('successful', $trace->get('status'));
        $this->assertSame(1, $this->countRows($this->spans()));
    }

    /**
     * Test that an oversized queue payload falls back to local persistence.
     *
     * @return void
     */
    public function testFallsBackToLocalPersistenceWhenPayloadTooLarge(): void
    {
        Configure::write('AiObservability.recording_mode', 'queue');
        Configure::write('AiObservability.queue.max_payload_bytes', 1);

        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a2002';
        $rootSpanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a2003';
        $now = Chronos::now();
        $pipeline = $this->pipeline();
        $pipeline->record(new TraceStarted($traceId, $rootSpanId, 'Oversized queued trace', $now));
        $pipeline->record(new SpanStarted(
            $traceId,
            $rootSpanId,
            null,
            SpanType::Agent,
            'Oversized queued agent',
            $now,
        ));
        $pipeline->record(new SpanFinished($traceId, $rootSpanId, $now->addSeconds(1), SpanStatus::Successful));
        $pipeline->record(new TraceFinished($traceId, $now->addSeconds(1), TraceStatus::Successful));

        $this->flushPersistence();

        $this->assertCount(0, $this->dispatched);

        $trace = $this->traces()->find()->first();

        $this->assertNotNull($trace);
        $this->assertSame('successful', $trace->get('status'));
    }

    /**
     * Test that malformed queued event data is ignored without failing the job.
     *
     * @return void
     */
    public function testIgnoresMalformedQueuedEventData(): void
    {
        $job = new PersistRecordedEventsJob([
            ['type' => 'span_finished', 'ended_at' => 'not-a-date'],
            ['type' => 'unknown'],
        ]);

        $job->run(new InternalEventSerializer(), $this->samplingRecorder());

        $this->assertSame(0, $this->countRows($this->traces()));
    }

    /**
     * Test that queue dispatch failures are swallowed.
     *
     * @return void
     */
    public function testSwallowsQueueDispatchFailures(): void
    {
        Configure::write('AiObservability.recording_mode', 'queue');

        $persistence = new PersistenceRecorder(
            $this->samplingRecorder(),
            new InternalEventSerializer(),
            function (object $job, string $connection, string $queue): never {
                throw new RuntimeException('Queue unavailable');
            },
        );
        $event = new TraceStarted('dispatch-failure', 'dispatch-failure', 'Dispatch failure', Chronos::now());

        $persistence->record($event);
        $persistence->flush('queue');

        $this->assertSame(0, $this->countRows($this->traces()));
    }

    /**
     * Test that after-response persistence failures are swallowed.
     *
     * @return void
     */
    public function testSwallowsAfterResponsePersistenceFailures(): void
    {
        Configure::write('AiObservability.recording_mode', 'after_response');
        $database = new class ($this->context()) extends DatabaseRecorder {
            /**
             * @param \Crustum\AiObservability\Context\TraceContext $context Trace context.
             */
            public function __construct($context)
            {
                parent::__construct($context, new ConfigCostCalculator());
            }

            public function record(object $event): void
            {
                throw new RuntimeException('Database unavailable');
            }
        };
        $persistence = new PersistenceRecorder(
            new SamplingRecorder($database, new ConfigSampler()),
            new InternalEventSerializer(),
            function (object $job, string $connection, string $queue): void {
            },
        );
        $event = new TraceStarted(
            '018f47a2-4f4e-7d10-9c2f-6f447d7a2010',
            '018f47a2-4f4e-7d10-9c2f-6f447d7a2011',
            'Persistence failure',
            Chronos::now(),
        );

        $persistence->record($event);
        $persistence->flush('after_response');

        $this->assertSame(0, $this->countRows($this->traces()));
    }

    /**
     * Test that context propagates through the real Crustum middleware pipeline.
     *
     * @return void
     */
    public function testPropagatesContextThroughQueueMiddleware(): void
    {
        $parentTraceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a2004';
        $parentSpanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a2005';
        $childTraceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a2006';
        $childRootSpanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a2007';

        $context = $this->context();
        $context->start($parentTraceId, $parentSpanId);
        $context->tag('feature', 'ticket-reply');

        $message = $this->queueMessage([TraceContext::CONTEXT_KEY => $context->propagatedSnapshot()]);
        $context->clear();

        $observed = null;
        $worker = $this->context();
        $recorder = $this->databaseRecorder($worker);

        $result = MiddlewareRunner::run(
            new stdClass(),
            $message,
            function () use (&$observed, $worker, $recorder, $childTraceId, $childRootSpanId): string {
                $observed = $worker->snapshot();
                $now = Chronos::now();
                $recorder->record(new TraceStarted($childTraceId, $childRootSpanId, 'Queued child trace', $now));
                $recorder->record(new SpanStarted(
                    $childTraceId,
                    $childRootSpanId,
                    null,
                    SpanType::Agent,
                    'Queued child agent',
                    $now,
                ));
                $recorder->record(new SpanFinished(
                    $childTraceId,
                    $childRootSpanId,
                    $now->addSeconds(1),
                    SpanStatus::Successful,
                ));
                $recorder->record(new TraceFinished($childTraceId, $now->addSeconds(1), TraceStatus::Successful));

                return 'core-result';
            },
            [new PropagateAiTraceContextMiddleware($worker)],
        );

        $trace = $this->traces()->find()->where(['trace_id' => $childTraceId])->first();

        $this->assertSame('core-result', $result);
        $this->assertNotNull($trace);
        $this->assertSame($parentTraceId, $observed['trace_id']);
        $this->assertSame([$parentSpanId], $observed['span_stack']);
        $this->assertSame('ticket-reply', $observed['attributes']['feature']);
        $this->assertSame('ticket-reply', $trace->get('feature'));
        $this->assertSame('ticket-reply', $trace->get('tags')['feature']);
        $this->assertSame($parentTraceId, $trace->get('metadata')['propagated_context']['parent_trace_id']);
        $this->assertSame($parentSpanId, $trace->get('metadata')['propagated_context']['parent_span_id']);
        $this->assertNull($context->currentTraceId());
        $this->assertSame([], $context->attributes());
        $this->assertSame([], $context->propagatedSnapshot());
    }

    /**
     * Test that a pre-existing worker scope is restored after the job runs.
     *
     * @return void
     */
    public function testRestoresWorkerScopeAfterPropagatedJob(): void
    {
        $worker = $this->context();
        $worker->tag('request_id', 'worker-before');

        $incoming = $this->context();
        $incoming->start('018f47a2-4f4e-7d10-9c2f-6f447d7a2004', '018f47a2-4f4e-7d10-9c2f-6f447d7a2005');
        $incoming->tag('feature', 'ticket-reply');

        $message = $this->queueMessage([TraceContext::CONTEXT_KEY => $incoming->propagatedSnapshot()]);

        $observed = null;
        MiddlewareRunner::run(
            new stdClass(),
            $message,
            function () use (&$observed, $worker): string {
                $observed = $worker->snapshot();

                return 'ok';
            },
            [new PropagateAiTraceContextMiddleware($worker)],
        );

        $this->assertSame('ticket-reply', $observed['attributes']['feature']);
        $this->assertSame(['request_id' => 'worker-before'], $worker->attributes());
        $this->assertNull($worker->currentTraceId());
    }

    /**
     * Test that plugin bootstrap injects the context snapshot into dispatched jobs.
     *
     * @return void
     */
    public function testMutatorInjectsContextIntoDispatchedJobs(): void
    {
        $plugin = $this->bootPlugin();
        $plugin->traceContext()->tag('feature', 'ticket-reply');

        ContextProbeJob::dispatch(['probe' => true]);

        $this->assertJobQueued(ContextProbeJob::class);

        $jobs = TestQueueClient::getQueuedJobsByClass(ContextProbeJob::class);
        $this->assertNotEmpty($jobs);

        /** @var array<string, mixed> $data */
        $data = $jobs[0]['data'];
        $this->assertSame(['probe' => true], array_diff_key($data, [TraceContext::CONTEXT_KEY => true]));
        $this->assertSame('ticket-reply', $data[TraceContext::CONTEXT_KEY]['attributes']['feature']);
    }

    /**
     * Test that a dispatched job executes in sync mode with propagated context.
     *
     * @return void
     */
    public function testSyncExecutionPropagatesContext(): void
    {
        $worker = $this->context();
        ContextProbeJob::$context = $worker;
        ContextProbeJob::$recorder = $this->databaseRecorder($worker);

        $plugin = $this->bootPlugin();
        $plugin->traceContext()->start(
            '018f47a2-4f4e-7d10-9c2f-6f447d7a2004',
            '018f47a2-4f4e-7d10-9c2f-6f447d7a2005',
        );
        $plugin->traceContext()->tag('feature', 'ticket-reply');

        Configure::write('CrustumQueue.sync', true);
        QueuePlugin::registerSyncListener();

        $config = QueueManager::getConfig('default') ?? [];
        $config['processor'] = MiddlewareProcessor::class;
        QueueManager::drop('default');
        QueueManager::setConfig('default', $config);

        $childTraceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a2006';
        $childRootSpanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a2007';

        ContextProbeJob::dispatch([
            'probe' => true,
            'trace_id' => $childTraceId,
            'span_id' => $childRootSpanId,
        ]);

        $observed = ContextProbeJob::$observed;
        $this->assertNotNull($observed);
        $this->assertSame('018f47a2-4f4e-7d10-9c2f-6f447d7a2004', $observed['trace_id']);
        $this->assertSame('ticket-reply', $observed['attributes']['feature']);
        $this->assertSame([], $worker->attributes());
        $this->assertNull($worker->currentTraceId());

        $trace = $this->traces()->find()->where(['trace_id' => $childTraceId])->first();
        $this->assertNotNull($trace);
        $this->assertSame('ticket-reply', $trace->get('feature'));
    }

    /**
     * Test that scoped execution restores manual context even when it throws.
     *
     * @return void
     */
    public function testRestoresManualContextAfterScopedExecutionThrows(): void
    {
        $context = $this->context();
        $context->tag('request_id', 'before');

        try {
            $context->scope(['feature' => 'temporary'], function (): never {
                throw new RuntimeException('Stop');
            });
            $this->fail('Scoped callback did not throw.');
        } catch (RuntimeException $runtimeException) {
            $this->assertSame('Stop', $runtimeException->getMessage());
        }

        $this->assertSame(['request_id' => 'before'], $context->attributes());
    }

    /**
     * Test that only redacted serializable values propagate.
     *
     * @return void
     */
    public function testPropagatesOnlyRedactedSerializableValues(): void
    {
        $context = $this->context();
        $context->start('018f47a2-4f4e-7d10-9c2f-6f447d7a2004', '018f47a2-4f4e-7d10-9c2f-6f447d7a2005');
        $context->tag('api_key', 'queue-secret');

        $snapshot = $context->propagatedSnapshot();

        $this->assertIsArray($snapshot);
        $this->assertSame('018f47a2-4f4e-7d10-9c2f-6f447d7a2004', $snapshot['trace_id']);
        $this->assertSame('[REDACTED]', $snapshot['attributes']['api_key']);
    }

    /**
     * Test that correlation survives when a context tag cannot be serialized.
     *
     * @return void
     */
    public function testPreservesCorrelationForUnserializableTags(): void
    {
        $context = $this->context();
        $context->start('018f47a2-4f4e-7d10-9c2f-6f447d7a2004', '018f47a2-4f4e-7d10-9c2f-6f447d7a2005');
        $context->tag('callback', fn(): string => 'unsafe');

        $snapshot = $context->propagatedSnapshot();

        $this->assertSame('018f47a2-4f4e-7d10-9c2f-6f447d7a2004', $snapshot['trace_id']);
        $this->assertSame(['018f47a2-4f4e-7d10-9c2f-6f447d7a2005'], $snapshot['span_stack']);
        $this->assertSame([], $snapshot['attributes']);
    }

    /**
     * Test that large application context is truncated without losing correlation.
     *
     * @return void
     */
    public function testTruncatesLargeQueuedContext(): void
    {
        Configure::write('AiObservability.payloads.max_bytes', 100);

        $context = $this->context();
        $context->start('018f47a2-4f4e-7d10-9c2f-6f447d7a2004', '018f47a2-4f4e-7d10-9c2f-6f447d7a2005');
        $context->tag('large', str_repeat('x', 1_000));

        $snapshot = $context->propagatedSnapshot();

        $this->assertSame('018f47a2-4f4e-7d10-9c2f-6f447d7a2004', $snapshot['trace_id']);
        $this->assertSame(['018f47a2-4f4e-7d10-9c2f-6f447d7a2005'], $snapshot['span_stack']);
        $this->assertSame(
            ['_truncated' => true, '_original_bytes' => 1_012],
            $snapshot['attributes'],
        );
    }
}
