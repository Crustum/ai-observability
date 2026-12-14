<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Feature;

use Cake\Chronos\Chronos;
use Cake\Core\Configure;
use Crustum\AiObservability\Data\SpanFinished;
use Crustum\AiObservability\Data\SpanStarted;
use Crustum\AiObservability\Data\ThrowableData;
use Crustum\AiObservability\Data\TokenUsage;
use Crustum\AiObservability\Data\TraceFinished;
use Crustum\AiObservability\Data\TraceStarted;
use Crustum\AiObservability\Enum\SpanStatus;
use Crustum\AiObservability\Enum\SpanType;
use Crustum\AiObservability\Enum\TraceStatus;
use Crustum\AiObservability\Test\Support\AiObservabilityTestCase;

/**
 * RecordingFlowTest
 *
 * Covers sampling, privacy, cost aggregation, and nested traces.
 */
final class RecordingFlowTest extends AiObservabilityTestCase
{
    /**
     * Test that a successful trace is dropped when sampling is disabled.
     *
     * @return void
     */
    public function testDropsSuccessfulTraceWhenSamplingDisabled(): void
    {
        Configure::write('AiObservability.sampling.rate', 0.0);
        Configure::write('AiObservability.sampling.always_record_failures', false);
        Configure::write('AiObservability.sampling.always_record_slow_traces_ms');

        $this->recordTrace(TraceStatus::Successful);

        $this->assertSame(0, $this->countRows($this->traces()));
        $this->assertSame(0, $this->countRows($this->spans()));
    }

    /**
     * Test that the sampling decision is made only once at trace start.
     *
     * @return void
     */
    public function testMakesSamplingDecisionOnlyOnce(): void
    {
        Configure::write('AiObservability.sampling.rate', 0.0);
        Configure::write('AiObservability.sampling.always_record_failures', false);
        Configure::write('AiObservability.sampling.always_record_slow_traces_ms');

        $recorder = $this->pipeline();
        $startedAt = Chronos::now();
        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a4201';
        $spanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a4202';

        $recorder->record(new TraceStarted($traceId, $spanId, 'Fixed decision', $startedAt));
        Configure::write('AiObservability.sampling.rate', 1.0);
        $recorder->record(new SpanStarted(
            $traceId,
            $spanId,
            null,
            SpanType::Agent,
            'Fixed decision agent',
            $startedAt,
        ));
        $recorder->record(new SpanFinished(
            $traceId,
            $spanId,
            $startedAt->addSeconds(1),
            SpanStatus::Successful,
        ));
        $recorder->record(new TraceFinished(
            $traceId,
            $startedAt->addSeconds(1),
            TraceStatus::Successful,
        ));

        $this->assertSame(0, $this->countRows($this->traces()));
        $this->assertSame(0, $this->countRows($this->spans()));
    }

    /**
     * Test that an unsampled trace is promoted before its buffer grows unbounded.
     *
     * @return void
     */
    public function testPromotesUnsampledTraceBeforeBufferGrows(): void
    {
        Configure::write('AiObservability.sampling.rate', 0.0);
        Configure::write('AiObservability.sampling.always_record_failures', true);
        Configure::write('AiObservability.sampling.always_record_slow_traces_ms');
        Configure::write('AiObservability.sampling.max_buffered_events', 2);

        $this->recordTrace(TraceStatus::Successful);

        $trace = $this->traces()->find()->first();
        $span = $this->spans()->find()->first();

        $this->assertNotNull($trace);
        $this->assertSame('successful', $trace->get('status'));
        $this->assertNotNull($span);
        $this->assertSame('successful', $span->get('status'));
    }

    /**
     * Test that a failed trace is promoted with redacted buffered payloads.
     *
     * @return void
     */
    public function testPromotesFailedTraceWithRedactedPayload(): void
    {
        Configure::write('AiObservability.sampling.rate', 0.0);
        Configure::write('AiObservability.sampling.always_record_failures', true);
        Configure::write('AiObservability.sampling.always_record_slow_traces_ms');

        $this->recordTrace(TraceStatus::Failed, request: ['password' => 'buffered-secret']);

        $trace = $this->traces()->find()->first();
        $span = $this->spans()->find()->first();

        $this->assertNotNull($trace);
        $this->assertSame('failed', $trace->get('status'));
        $this->assertNotNull($span);
        $this->assertSame('failed', $span->get('status'));
        $this->assertSame(['password' => '[REDACTED]'], $span->get('request_payload'));
    }

    /**
     * Test that the conversation id persists from the start attributes.
     *
     * @return void
     */
    public function testPersistsConversationIdFromStartAttributes(): void
    {
        $recorder = $this->pipeline();
        $startedAt = Chronos::now();
        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a4201';
        $spanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a4202';

        $recorder->record(new TraceStarted(
            $traceId,
            $spanId,
            'Chat turn',
            $startedAt,
            ['conversation_id' => 'conv-1'],
        ));
        $recorder->record(new TraceFinished($traceId, $startedAt->addSeconds(1), TraceStatus::Successful));

        $trace = $this->traces()->getByTraceId($traceId);

        $this->assertNotNull($trace);
        $this->assertSame('conv-1', $trace->get('conversation_id'));
    }

    /**
     * Test that the conversation id backfills on finish for new conversations.
     *
     * @return void
     */
    public function testBackfillsConversationIdOnFinish(): void
    {
        $recorder = $this->pipeline();
        $startedAt = Chronos::now();
        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a4211';
        $spanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a4212';

        $recorder->record(new TraceStarted($traceId, $spanId, 'Chat turn', $startedAt));
        $recorder->record(new TraceFinished(
            $traceId,
            $startedAt->addSeconds(1),
            TraceStatus::Successful,
            null,
            ['conversation_id' => 'conv-2'],
        ));

        $trace = $this->traces()->getByTraceId($traceId);

        $this->assertNotNull($trace);
        $this->assertSame('conv-2', $trace->get('conversation_id'));
    }

    /**
     * Test that a slow successful trace is promoted.
     *
     * @return void
     */
    public function testPromotesSlowSuccessfulTrace(): void
    {
        Configure::write('AiObservability.sampling.rate', 0.0);
        Configure::write('AiObservability.sampling.always_record_failures', false);
        Configure::write('AiObservability.sampling.always_record_slow_traces_ms', 1_000);

        $this->recordTrace(
            TraceStatus::Successful,
            Chronos::now()->subSeconds(2),
            Chronos::now(),
        );

        $trace = $this->traces()->find()->first();

        $this->assertNotNull($trace);
        $this->assertSame('successful', $trace->get('status'));
    }

    /**
     * Test that nested traces restore the parent context with propagated metadata.
     *
     * @return void
     */
    public function testRestoresParentContextBetweenNestedTraces(): void
    {
        $context = $this->context();
        $recorder = $this->pipeline($context);
        $now = Chronos::now();
        $parentTraceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a5101';
        $parentSpanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a5102';

        $recorder->record(new TraceStarted($parentTraceId, $parentSpanId, 'Parent trace', $now));
        $recorder->record(new SpanStarted(
            $parentTraceId,
            $parentSpanId,
            null,
            SpanType::Agent,
            'Parent agent',
            $now,
        ));

        foreach ([1, 2] as $index) {
            $childTraceId = "018f47a2-4f4e-7d10-9c2f-6f447d7a511{$index}";
            $childSpanId = "018f47a2-4f4e-7d10-9c2f-6f447d7a512{$index}";

            $recorder->record(new TraceStarted($childTraceId, $childSpanId, "Child trace {$index}", $now));
            $recorder->record(new SpanStarted(
                $childTraceId,
                $childSpanId,
                null,
                SpanType::Agent,
                "Child agent {$index}",
                $now,
            ));
            $recorder->record(new SpanFinished(
                $childTraceId,
                $childSpanId,
                $now->addSeconds(1),
                SpanStatus::Successful,
            ));
            $recorder->record(new TraceFinished($childTraceId, $now->addSeconds(1), TraceStatus::Successful));

            $this->assertSame($parentTraceId, $context->currentTraceId());
            $this->assertSame($parentSpanId, $context->currentSpanId());
        }

        $children = $this->traces()->find()
            ->where(['trace_id !=' => $parentTraceId])
            ->orderByAsc('trace_id')
            ->all()
            ->toList();

        $this->assertCount(2, $children);

        foreach ($children as $child) {
            $this->assertSame($parentTraceId, $child->get('metadata')['propagated_context']['parent_trace_id']);
        }

        $recorder->record(new SpanFinished(
            $parentTraceId,
            $parentSpanId,
            $now->addSeconds(2),
            SpanStatus::Successful,
        ));
        $recorder->record(new TraceFinished($parentTraceId, $now->addSeconds(2), TraceStatus::Successful));

        $this->assertNull($context->currentTraceId());
    }

    /**
     * Test that a tool completion is recovered by tool name when the span id is unknown.
     *
     * @return void
     */
    public function testRecoversToolCompletionByToolName(): void
    {
        $context = $this->context();
        $recorder = $this->pipeline($context);
        $now = Chronos::now();
        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a5201';
        $rootSpanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a5202';
        $toolSpanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a5203';

        $recorder->record(new TraceStarted($traceId, $rootSpanId, 'Nested tool', $now));
        $recorder->record(new SpanStarted(
            $traceId,
            $rootSpanId,
            null,
            SpanType::Agent,
            'Parent agent',
            $now,
        ));
        $recorder->record(new SpanStarted(
            $traceId,
            $toolSpanId,
            $rootSpanId,
            SpanType::Tool,
            'DelegatedAgent',
            $now,
        ));
        $recorder->record(new SpanFinished(
            $traceId,
            '018f47a2-4f4e-7d10-9c2f-6f447d7a5299',
            $now->addSeconds(1),
            SpanStatus::Successful,
            response: ['result' => 'Completed'],
            attributes: ['tool_name' => 'DelegatedAgent'],
        ));

        $tool = $this->spans()->find()->where(['span_id' => $toolSpanId])->first();

        $this->assertNotNull($tool);
        $this->assertSame('successful', $tool->get('status'));
        $this->assertSame(['result' => 'Completed'], $tool->get('response_payload'));
        $this->assertSame($rootSpanId, $context->currentSpanId());
    }

    /**
     * Test that model costs are stored and aggregated without double counting.
     *
     * @return void
     */
    public function testStoresAndAggregatesModelCosts(): void
    {
        $this->configurePricing();

        $recorder = $this->pipeline();
        $startedAt = Chronos::now();
        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a4001';
        $rootSpanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a4002';

        $recorder->record(new TraceStarted($traceId, $rootSpanId, 'Priced trace', $startedAt));

        foreach ([1, 2] as $index) {
            $spanId = "018f47a2-4f4e-7d10-9c2f-6f447d7a401{$index}";
            $attributes = ['provider' => 'test-provider', 'model' => 'test-model'];

            $recorder->record(new SpanStarted(
                $traceId,
                $spanId,
                $rootSpanId,
                SpanType::Model,
                'test-provider/test-model',
                $startedAt,
                attributes: $attributes,
            ));
            $recorder->record(new SpanFinished(
                $traceId,
                $spanId,
                $startedAt->addSeconds(1),
                SpanStatus::Successful,
                usage: new TokenUsage(input: 1_000, output: 500, cachedInput: 200, total: 1_500),
                attributes: $attributes,
            ));
        }

        $recorder->record(new TraceFinished($traceId, $startedAt->addSeconds(2), TraceStatus::Successful));

        $trace = $this->traces()->find()->first();
        $spans = $this->spans()->find()->where(['type' => SpanType::Model->value])->all()->toList();

        $this->assertNotNull($trace);
        $this->assertCount(2, $spans);

        foreach ($spans as $span) {
            $this->assertSame('0.01840000', $span->get('estimated_cost'));
        }

        $this->assertSame('0.03680000', $trace->get('estimated_cost'));
        $this->assertSame('USD', $trace->get('currency'));
        $this->assertSame(3_000, $trace->get('total_tokens'));

        $first = $spans[0]->get('metadata')['pricing'] ?? null;

        $this->assertSame('USD', $first['currency'] ?? null);
        $this->assertSame('test-v1', $first['catalog_version'] ?? null);
        $this->assertSame('2026-07-01', $first['effective_date'] ?? null);
        $this->assertTrue($first['estimated'] ?? false);
    }

    /**
     * Test that usage and cost aggregate for standalone operation spans.
     *
     * @return void
     */
    public function testAggregatesStandaloneSpanUsageAndCost(): void
    {
        $this->configurePricing();

        $recorder = $this->pipeline();
        $startedAt = Chronos::now();
        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a4021';
        $spanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a4022';
        $attributes = ['provider' => 'test-provider', 'model' => 'test-model'];

        $recorder->record(new TraceStarted($traceId, $spanId, 'Standalone embeddings', $startedAt, $attributes));
        $recorder->record(new SpanStarted(
            $traceId,
            $spanId,
            null,
            SpanType::Embedding,
            'Standalone embeddings',
            $startedAt,
            attributes: $attributes,
        ));
        $recorder->record(new SpanFinished(
            $traceId,
            $spanId,
            $startedAt->addSeconds(1),
            SpanStatus::Successful,
            usage: new TokenUsage(input: 1_000, output: 500, total: 1_500),
            attributes: $attributes,
        ));
        $recorder->record(new TraceFinished($traceId, $startedAt->addSeconds(1), TraceStatus::Successful));

        $trace = $this->traces()->find()->first();
        $span = $this->spans()->find()->first();

        $this->assertNotNull($trace);
        $this->assertNotNull($span);
        $this->assertSame('0.02000000', $span->get('estimated_cost'));
        $this->assertSame(1_000, $trace->get('input_tokens'));
        $this->assertSame(500, $trace->get('output_tokens'));
        $this->assertSame(1_500, $trace->get('total_tokens'));
        $this->assertSame('0.02000000', $trace->get('estimated_cost'));
        $this->assertSame('USD', $trace->get('currency'));
    }

    /**
     * Test that payloads are redacted and limited before persistence.
     *
     * @return void
     */
    public function testRedactsAndLimitsPayloadsBeforePersistence(): void
    {
        Configure::write('AiObservability.payloads.max_bytes', 60);
        Configure::write('AiObservability.redaction.paths', ['request.arguments.pin']);

        $recorder = $this->pipeline();
        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a3001';
        $spanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a3002';
        $now = Chronos::now();

        $recorder->record(new TraceStarted($traceId, $spanId, 'Privacy', $now));
        $recorder->record(new SpanStarted(
            $traceId,
            $spanId,
            null,
            SpanType::Tool,
            'Secret tool',
            $now,
            ['arguments' => ['pin' => '1234', 'large' => str_repeat('x', 100)]],
        ));
        $recorder->record(new SpanFinished($traceId, $spanId, $now, SpanStatus::Successful));

        $span = $this->spans()->find()->where(['span_id' => $spanId])->first();

        $this->assertNotNull($span);
        $this->assertTrue($span->get('request_payload')['_truncated']);
        $this->assertArrayHasKey('_original_bytes', $span->get('request_payload'));
    }

    /**
     * Test that metadata context and errors are redacted before persistence.
     *
     * @return void
     */
    public function testRedactsMetadataContextAndErrors(): void
    {
        Configure::write('AiObservability.capture.stack_traces', false);
        Configure::write('AiObservability.redaction.paths', ['error.message']);

        $context = $this->context();
        $context->tag('api_key', 'context-secret');

        $recorder = $this->pipeline($context);
        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a3011';
        $spanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a3012';
        $now = Chronos::now();

        $recorder->record(new TraceStarted(
            $traceId,
            $spanId,
            'Private metadata',
            $now,
            ['authorization' => 'Bearer trace-secret'],
        ));
        $recorder->record(new SpanStarted(
            $traceId,
            $spanId,
            null,
            SpanType::Internal,
            'Private span',
            $now,
            attributes: ['client_secret' => 'span-secret'],
        ));
        $recorder->record(new SpanFinished(
            $traceId,
            $spanId,
            $now->addSeconds(1),
            SpanStatus::Failed,
            error: new ThrowableData(
                RuntimeException::class,
                'Error contained a credential',
                'Sensitive stack trace',
            ),
        ));
        $recorder->record(new TraceFinished($traceId, $now->addSeconds(1), TraceStatus::Failed));

        $trace = $this->traces()->find()->first();
        $span = $this->spans()->find()->first();

        $this->assertNotNull($trace);
        $this->assertNotNull($span);
        $this->assertSame('[REDACTED]', $trace->get('metadata')['authorization']);
        $this->assertSame('[REDACTED]', $trace->get('tags')['api_key']);
        $this->assertSame('[REDACTED]', $span->get('metadata')['client_secret']);
        $this->assertSame('[REDACTED]', $span->get('error_message'));
        $this->assertNull($span->get('error_stack'));
    }

    /**
     * Test that object payloads are normalized before redaction.
     *
     * @return void
     */
    public function testNormalizesObjectPayloadsBeforeRedaction(): void
    {
        $recorder = $this->pipeline();
        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a3021';
        $spanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a3022';
        $now = Chronos::now();

        $recorder->record(new TraceStarted($traceId, $spanId, 'Object redaction', $now));
        $recorder->record(new SpanStarted(
            $traceId,
            $spanId,
            null,
            SpanType::Tool,
            'DTO tool',
            $now,
        ));
        $recorder->record(new SpanFinished(
            $traceId,
            $spanId,
            $now->addSeconds(1),
            SpanStatus::Successful,
            response: [
                'result' => (object)[
                    'api_key' => 'sk-live-secret',
                    'note' => 'safe',
                ],
            ],
        ));

        $span = $this->spans()->find()->where(['span_id' => $spanId])->first();

        $this->assertNotNull($span);
        // JSON object key order is not preserved by MySQL/Postgres JSON columns.
        $response = $span->get('response_payload');
        $this->assertIsArray($response);
        $this->assertSame('[REDACTED]', $response['result']['api_key']);
        $this->assertSame('safe', $response['result']['note']);
    }

    /**
     * Test that invalid UTF-8 is substituted without dropping the span.
     *
     * @return void
     */
    public function testSubstitutesInvalidUtf8(): void
    {
        $recorder = $this->pipeline();
        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a3031';
        $spanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a3032';
        $now = Chronos::now();

        $recorder->record(new TraceStarted($traceId, $spanId, 'Invalid UTF-8', $now));
        $recorder->record(new SpanStarted(
            $traceId,
            $spanId,
            null,
            SpanType::Model,
            'Streamed response',
            $now,
        ));
        $recorder->record(new SpanFinished(
            $traceId,
            $spanId,
            $now->addSeconds(1),
            SpanStatus::Successful,
            response: ['text' => "partial \xC3\x28 response"],
        ));

        $span = $this->spans()->find()->where(['span_id' => $spanId])->first();

        $this->assertNotNull($span);
        $this->assertSame('successful', $span->get('status'));
        $this->assertStringContainsString('�', (string)$span->get('response_payload')['text']);
    }

    /**
     * Test that long provider error messages are stored up to the payload limit.
     *
     * @return void
     */
    public function testStoresLongProviderErrorMessages(): void
    {
        $recorder = $this->pipeline();
        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a3041';
        $spanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a3042';
        $now = Chronos::now();
        $message = str_repeat('provider-error-', 5_500);

        $recorder->record(new TraceStarted($traceId, $spanId, 'Large error', $now));
        $recorder->record(new SpanStarted(
            $traceId,
            $spanId,
            null,
            SpanType::Model,
            'Failed provider call',
            $now,
        ));
        $recorder->record(new SpanFinished(
            $traceId,
            $spanId,
            $now->addSeconds(1),
            SpanStatus::Failed,
            error: new ThrowableData(RuntimeException::class, $message),
        ));

        $span = $this->spans()->find()->where(['span_id' => $spanId])->first();

        $this->assertNotNull($span);
        $this->assertSame('failed', $span->get('status'));
        $this->assertSame($message, $span->get('error_message'));
        $this->assertGreaterThan(65_535, strlen($span->get('error_message')));
    }

    /**
     * Record a minimal trace with the given status.
     *
     * @param \Crustum\AiObservability\Enum\TraceStatus $status Final status.
     * @param \Cake\Chronos\Chronos|null $startedAt Start timestamp.
     * @param \Cake\Chronos\Chronos|null $endedAt End timestamp.
     * @param array<string, mixed> $request Span request payload.
     * @return void
     */
    private function recordTrace(
        TraceStatus $status,
        ?Chronos $startedAt = null,
        ?Chronos $endedAt = null,
        array $request = [],
    ): void {
        $recorder = $this->pipeline();
        $startedAt ??= Chronos::now();
        $endedAt ??= $startedAt->addSeconds(1);
        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a4101';
        $spanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a4102';
        $spanStatus = $status === TraceStatus::Failed
            ? SpanStatus::Failed
            : SpanStatus::Successful;

        $recorder->record(new TraceStarted($traceId, $spanId, 'Sampled trace', $startedAt));
        $recorder->record(new SpanStarted(
            $traceId,
            $spanId,
            null,
            SpanType::Agent,
            'Sampled agent',
            $startedAt,
            request: $request,
        ));
        $recorder->record(new SpanFinished($traceId, $spanId, $endedAt, $spanStatus));
        $recorder->record(new TraceFinished($traceId, $endedAt, $status));
    }

    /**
     * Configure test pricing.
     *
     * @return void
     */
    private function configurePricing(): void
    {
        Configure::write('AiObservability.pricing', [
            '_meta' => [
                'version' => 'test-v1',
                'effective_date' => '2026-07-01',
            ],
            'test-provider' => [
                'test-model' => [
                    'input_per_million' => 10,
                    'output_per_million' => 20,
                    'cached_input_per_million' => 2,
                    'cache_write_input_per_million' => 5,
                    'currency' => 'USD',
                ],
            ],
        ]);
    }
}
