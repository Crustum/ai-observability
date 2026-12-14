<?php
declare(strict_types=1);

/**
 * Seed the Playwright e2e database.
 *
 * Usage (from the plugin root):
 *
 *   db_dsn=sqlite:///abs/path/tmp/e2e.sqlite php tests/seed-e2e.php
 *
 * Unlike the per-request e2e router, this script runs through the full test
 * bootstrap, which drops and recreates the schema — every run starts from a
 * deterministic dataset recorded straight through the recording pipeline, so
 * the dashboard reads exactly the data the product writes.
 */

if ((getenv('db_dsn') ?: '') === '') {
    fwrite(STDERR, "seed-e2e.php requires the db_dsn environment variable.\n");
    exit(1);
}

require __DIR__ . '/bootstrap.php';

use Cake\Chronos\Chronos;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Crustum\AiObservability\Context\TraceContext;
use Crustum\AiObservability\Data\SpanFinished;
use Crustum\AiObservability\Data\SpanStarted;
use Crustum\AiObservability\Data\ThrowableData;
use Crustum\AiObservability\Data\TokenUsage;
use Crustum\AiObservability\Data\TraceFinished;
use Crustum\AiObservability\Data\TraceStarted;
use Crustum\AiObservability\Enum\SpanStatus;
use Crustum\AiObservability\Enum\SpanType;
use Crustum\AiObservability\Enum\TraceStatus;
use Crustum\AiObservability\Model\Table\TracesTable;
use Crustum\AiObservability\Pricing\ConfigCostCalculator;
use Crustum\AiObservability\Recording\DatabaseRecorder;
use Crustum\AiObservability\Recording\InternalEventSerializer;
use Crustum\AiObservability\Recording\PersistenceRecorder;
use Crustum\AiObservability\Recording\RecordingPipeline;
use Crustum\AiObservability\Redaction\DefaultRedactor;
use Crustum\AiObservability\Redaction\RedactionManager;
use Crustum\AiObservability\Sampling\ConfigSampler;
use Crustum\AiObservability\Sampling\SamplingRecorder;
use Crustum\AiObservability\Support\PayloadLimiter;

/**
 * Configure the observability stack for seeding.
 *
 * @return void
 */
function configureSeeding(): void
{
    Configure::write('AiObservability.recording_mode', 'sync');
    Configure::write('AiObservability.payloads.max_bytes', 100_000);
    Configure::write('AiObservability.redaction', [
        'replacement' => '[REDACTED]',
        'keys' => ['authorization', 'api_key', 'password', 'secret'],
        'paths' => [],
    ]);
    Configure::write('AiObservability.sampling', [
        'rate' => 1.0,
        'always_record_failures' => true,
        'always_record_slow_traces_ms' => 10_000,
        'max_buffered_events' => 100,
    ]);
    Configure::write('AiObservability.dashboard', [
        'max_spans_per_trace' => 1_000,
        'max_events_per_trace' => 1_000,
        'max_filter_options' => 100,
    ]);
    Configure::write('AiObservability.pricing', [
        '_meta' => ['version' => 'e2e', 'effective_date' => '2026-01-01'],
        'e2e-provider' => [
            'e2e-model' => [
                'input_per_million' => 10,
                'output_per_million' => 20,
                'currency' => 'USD',
            ],
        ],
    ]);
}

/**
 * Build a synchronous recording pipeline on the test connection.
 *
 * @return \Crustum\AiObservability\Recording\RecordingPipeline Pipeline.
 */
function seedPipeline(): RecordingPipeline
{
    configureSeeding();

    $redaction = new RedactionManager(new DefaultRedactor(
        (array)Configure::read('AiObservability.redaction.keys', []),
        (array)Configure::read('AiObservability.redaction.paths', []),
        (string)Configure::read('AiObservability.redaction.replacement', '[REDACTED]'),
    ));
    $limiter = new PayloadLimiter(100_000);
    $context = new TraceContext($redaction, $limiter);

    return new RecordingPipeline(
        new PersistenceRecorder(
            new SamplingRecorder(
                new DatabaseRecorder($context, new ConfigCostCalculator()),
                new ConfigSampler(),
            ),
            new InternalEventSerializer(),
            function (object $job, string $connection, string $queue): void {
            },
        ),
        $redaction,
        $limiter,
        $context,
    );
}

/**
 * Record a finished agent trace with one priced model span.
 *
 * @param \Crustum\AiObservability\Recording\RecordingPipeline $pipeline Pipeline.
 * @param string $traceId Trace identifier.
 * @param \Cake\Chronos\Chronos $startedAt Start timestamp.
 * @return void
 */
function seedPricedTrace(RecordingPipeline $pipeline, string $traceId, Chronos $startedAt): void
{
    $rootSpanId = $traceId . '-root';
    $modelSpanId = $traceId . '-model';
    $attributes = ['provider' => 'e2e-provider', 'model' => 'e2e-model', 'agent_class' => 'E2eAgent'];

    $pipeline->record(new TraceStarted($traceId, $rootSpanId, 'Summarize support ticket', $startedAt, $attributes));
    $pipeline->record(new SpanStarted(
        $traceId,
        $rootSpanId,
        null,
        SpanType::Agent,
        'E2eAgent',
        $startedAt,
        attributes: $attributes,
    ));
    $pipeline->record(new SpanStarted(
        $traceId,
        $modelSpanId,
        $rootSpanId,
        SpanType::Model,
        'e2e-provider/e2e-model',
        $startedAt,
        ['messages' => [['role' => 'user', 'content' => 'Summarize ticket.']]],
        $attributes,
    ));
    $pipeline->record(new SpanFinished(
        $traceId,
        $modelSpanId,
        $startedAt->modify('+800 milliseconds'),
        SpanStatus::Successful,
        ['content' => <<<'MARKDOWN'
## Summary

Ticket **summarized** with the following points:

- Billing address updated
- Refund issued

```
order_id: 1
```
MARKDOWN,
        ],
        new TokenUsage(input: 1_000, output: 500, total: 1_500),
        null,
        $attributes,
    ));
    $pipeline->record(new SpanFinished($traceId, $rootSpanId, $startedAt->modify('+900 milliseconds'), SpanStatus::Successful));
    $pipeline->record(new TraceFinished($traceId, $startedAt->addSeconds(1), TraceStatus::Successful));
}

/**
 * Record a failed trace with a tool span carrying an error.
 *
 * @param \Crustum\AiObservability\Recording\RecordingPipeline $pipeline Pipeline.
 * @param string $traceId Trace identifier.
 * @param \Cake\Chronos\Chronos $startedAt Start timestamp.
 * @return void
 */
function seedFailedTrace(RecordingPipeline $pipeline, string $traceId, Chronos $startedAt): void
{
    $rootSpanId = $traceId . '-root';
    $toolSpanId = $traceId . '-tool';
    $attributes = ['agent_class' => 'E2eFailingAgent', 'feature' => 'refunds'];

    $pipeline->record(new TraceStarted($traceId, $rootSpanId, 'Process refund', $startedAt, $attributes));
    $pipeline->record(new SpanStarted(
        $traceId,
        $rootSpanId,
        null,
        SpanType::Agent,
        'E2eFailingAgent',
        $startedAt,
        attributes: $attributes,
    ));
    $pipeline->record(new SpanStarted(
        $traceId,
        $toolSpanId,
        $rootSpanId,
        SpanType::Tool,
        'RefundTool',
        $startedAt,
        ['input' => ['order_id' => '1']],
        $attributes,
    ));
    $pipeline->record(new SpanFinished(
        $traceId,
        $toolSpanId,
        $startedAt->modify('+300 milliseconds'),
        SpanStatus::Failed,
        [],
        null,
        new ThrowableData('RefundException', 'Refund declined by the provider.'),
        $attributes,
    ));
    $pipeline->record(new SpanFinished(
        $traceId,
        $rootSpanId,
        $startedAt->modify('+400 milliseconds'),
        SpanStatus::Failed,
        [],
        null,
        new ThrowableData('RefundException', 'Refund declined by the provider.'),
    ));
    $pipeline->record(new TraceFinished(
        $traceId,
        $startedAt->modify('+400 milliseconds'),
        TraceStatus::Failed,
        new ThrowableData('RefundException', 'Refund declined by the provider.'),
    ));
}

/**
 * Record a slow trace with a long model span.
 *
 * @param \Crustum\AiObservability\Recording\RecordingPipeline $pipeline Pipeline.
 * @param string $traceId Trace identifier.
 * @param \Cake\Chronos\Chronos $startedAt Start timestamp.
 * @return void
 */
function seedSlowTrace(RecordingPipeline $pipeline, string $traceId, Chronos $startedAt): void
{
    $rootSpanId = $traceId . '-root';
    $attributes = ['agent_class' => 'E2eAgent'];

    $pipeline->record(new TraceStarted($traceId, $rootSpanId, 'Backfill embeddings', $startedAt, $attributes));
    $pipeline->record(new SpanStarted(
        $traceId,
        $rootSpanId,
        null,
        SpanType::Agent,
        'E2eAgent',
        $startedAt,
        attributes: $attributes,
    ));
    $pipeline->record(new SpanFinished($traceId, $rootSpanId, $startedAt->modify('+2500 milliseconds'), SpanStatus::Successful));
    $pipeline->record(new TraceFinished($traceId, $startedAt->modify('+2600 milliseconds'), TraceStatus::Successful));
}

/**
 * Record a two-turn user chat grouped by one conversation id.
 *
 * @param \Crustum\AiObservability\Recording\RecordingPipeline $pipeline Pipeline.
 * @param string $conversationId Conversation identifier.
 * @param \Cake\Chronos\Chronos $startedAt Start timestamp.
 * @return void
 */
function seedChatConversation(RecordingPipeline $pipeline, string $conversationId, Chronos $startedAt): void
{
    $turns = [
        [
            'trace' => 'e2e0192f47a000000000000000000011',
            'prompt' => 'How do I reset my password?',
            'response' => "Click the reset link on the sign-in page, then follow the emailed instructions.\n\nThe link expires after 30 minutes.",
        ],
        [
            'trace' => 'e2e0192f47a000000000000000000012',
            'prompt' => 'That link expired, send a new one please.',
            'response' => 'A fresh reset link is on its way to your inbox.',
        ],
    ];

    foreach ($turns as $index => $turn) {
        $traceId = $turn['trace'];
        $rootSpanId = $traceId . '-root';
        $attributes = [
            'provider' => 'e2e-provider',
            'model' => 'e2e-model',
            'agent_class' => 'E2eChatAgent',
            'conversation_id' => $conversationId,
        ];
        $turnStartedAt = $startedAt->addMinutes($index * 5);

        $pipeline->record(new TraceStarted($traceId, $rootSpanId, 'Chat turn ' . ($index + 1), $turnStartedAt, $attributes));
        $pipeline->record(new SpanStarted(
            $traceId,
            $rootSpanId,
            null,
            SpanType::Agent,
            'E2eChatAgent',
            $turnStartedAt,
            ['prompt' => $turn['prompt']],
            $attributes,
        ));
        $pipeline->record(new SpanFinished(
            $traceId,
            $rootSpanId,
            $turnStartedAt->modify('+900 milliseconds'),
            SpanStatus::Successful,
            ['text' => $turn['response']],
        ));
        $pipeline->record(new TraceFinished($traceId, $turnStartedAt->addSeconds(1), TraceStatus::Successful));
    }
}

$pipeline = seedPipeline();
$now = Chronos::now();

seedPricedTrace($pipeline, 'e2e0192f47a000000000000000000001', $now->subMinutes(30));
seedFailedTrace($pipeline, 'e2e0192f47a000000000000000000002', $now->subMinutes(20));
seedSlowTrace($pipeline, 'e2e0192f47a000000000000000000003', $now->subMinutes(10));
seedChatConversation($pipeline, 'e2e-chat-1', $now->subMinutes(40));

/** @var \Crustum\AiObservability\Model\Table\TracesTable $table */
$table = TableRegistry::getTableLocator()->get('Traces', [
    'className' => TracesTable::class,
    'connection' => ConnectionManager::get('test'),
]);

fwrite(STDOUT, 'Seeded ' . $table->find()->count() . " traces.\n");
