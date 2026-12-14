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
use RuntimeException;

/**
 * QueryRepositoryTest
 *
 * Covers trace pagination, search, and detail payloads.
 */
final class QueryRepositoryTest extends AiObservabilityTestCase
{
    /**
     * Test that pagination returns summaries with metadata.
     *
     * @return void
     */
    public function testPaginatesTraceSummaries(): void
    {
        $this->seedTicketTrace();
        $this->seedPlainTrace();

        $result = $this->queryRepository()->paginate([]);

        $this->assertCount(2, $result['data']);
        $this->assertSame(2, $result['meta']['total']);
        $this->assertSame(1, $result['meta']['current_page']);
        $this->assertSame(25, $result['meta']['per_page']);
        $this->assertSame(1, $result['meta']['last_page']);

        $first = null;

        foreach ($result['data'] as $row) {
            if ($row['name'] === 'Ticket trace') {
                $first = $row;
            }
        }

        $this->assertNotNull($first);
        $this->assertSame(2, $first['span_count']);
        $this->assertSame(1, $first['tool_count']);
        $this->assertTrue($first['has_error']);
        $this->assertNotNull($result['meta']['filter_options']);
        $this->assertContains('successful', $result['meta']['filter_options']['statuses']);
        $this->assertContains('ticket-reply', $result['meta']['filter_options']['features']);
        $this->assertContains('tool', $result['meta']['filter_options']['span_types']);
    }

    /**
     * Test that status, feature, and error filters narrow the list.
     *
     * @return void
     */
    public function testFiltersNarrowTheList(): void
    {
        $this->seedTicketTrace();
        $this->seedPlainTrace();
        $repository = $this->queryRepository();

        $this->assertCount(1, $repository->paginate(['status' => 'successful'])['data']);
        $this->assertCount(1, $repository->paginate(['status' => 'failed'])['data']);
        $this->assertCount(1, $repository->paginate(['feature' => 'ticket-reply'])['data']);
        $this->assertCount(1, $repository->paginate(['has_error' => true])['data']);
        $this->assertCount(1, $repository->paginate(['has_error' => false])['data']);
        $this->assertCount(1, $repository->paginate(['has_tool_calls' => true])['data']);
        $this->assertCount(1, $repository->paginate(['has_tool_calls' => false])['data']);
        $this->assertCount(1, $repository->paginate(['span_type' => 'tool'])['data']);
        $this->assertCount(2, $repository->paginate(['min_duration' => 0])['data']);
        $this->assertCount(0, $repository->paginate(['min_duration' => 60_000])['data']);
    }

    /**
     * Test that free-text search matches traces and spans.
     *
     * @return void
     */
    public function testSearchesTracesAndSpans(): void
    {
        $this->seedTicketTrace();
        $this->seedPlainTrace();
        $repository = $this->queryRepository();

        $this->assertCount(1, $repository->paginate(['search' => 'ticket'])['data']);
        $this->assertCount(1, $repository->paginate(['search' => 'Weather'])['data']);
        $this->assertCount(0, $repository->paginate(['search' => 'no-such-thing'])['data']);
    }

    /**
     * Test that detail payloads include the span tree and redacted errors.
     *
     * @return void
     */
    public function testFindsTraceDetail(): void
    {
        $this->seedTicketTrace();

        $result = $this->queryRepository()->find('018f47a2-4f4e-7d10-9c2f-6f447d7a7001');

        $this->assertNotNull($result);
        $data = $result['data'];

        $this->assertSame('Ticket trace', $data['name']);
        $this->assertSame('ticket-reply', $data['feature']);
        $this->assertCount(1, $data['spans']);
        $this->assertSame('agent', $data['spans'][0]['type']);
        $this->assertCount(1, $data['spans'][0]['children']);
        $this->assertSame('tool', $data['spans'][0]['children'][0]['type']);
        $this->assertSame('[REDACTED]', $data['spans'][0]['children'][0]['error']['message']);
        $this->assertNull($data['spans'][0]['children'][0]['error']['stack']);
        $this->assertFalse($data['detail_limits']['spans_truncated']);
        $this->assertFalse($data['detail_limits']['events_truncated']);
        $this->assertNull($this->queryRepository()->find('no-such-trace'));
    }

    /**
     * Seed a trace with an agent span and a failed tool span.
     *
     * @return void
     */
    private function seedTicketTrace(): void
    {
        Configure::write('AiObservability.redaction.paths', ['error.message']);

        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a7001';
        $rootSpanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a7002';
        $toolSpanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a7003';
        $now = Chronos::now();
        $recorder = $this->pipeline();
        $attributes = ['feature' => 'ticket-reply', 'provider' => 'test-provider', 'model' => 'test-model'];

        $recorder->record(new TraceStarted($traceId, $rootSpanId, 'Ticket trace', $now, $attributes));
        $recorder->record(new SpanStarted($traceId, $rootSpanId, null, SpanType::Agent, 'Ticket agent', $now, attributes: $attributes));
        $recorder->record(new SpanFinished($traceId, $rootSpanId, $now->addSeconds(1), SpanStatus::Successful, attributes: $attributes));
        $recorder->record(new SpanStarted(
            $traceId,
            $toolSpanId,
            $rootSpanId,
            SpanType::Tool,
            'Weather lookup',
            $now,
            ['arguments' => ['city' => 'Amman']],
            $attributes,
        ));
        $recorder->record(new SpanFinished(
            $traceId,
            $toolSpanId,
            $now->addSeconds(2),
            SpanStatus::Failed,
            ['result' => 'unavailable'],
            new TokenUsage(input: 10, output: 5, total: 15),
            new ThrowableData(RuntimeException::class, 'Provider stopped'),
            $attributes,
        ));
        $recorder->record(new TraceFinished($traceId, $now->addSeconds(2), TraceStatus::Failed));
    }

    /**
     * Seed a plain successful trace.
     *
     * @return void
     */
    private function seedPlainTrace(): void
    {
        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a7011';
        $spanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a7012';
        $now = Chronos::now();
        $recorder = $this->pipeline();

        $recorder->record(new TraceStarted($traceId, $spanId, 'Plain trace', $now));
        $recorder->record(new SpanStarted($traceId, $spanId, null, SpanType::Internal, 'Plain span', $now));
        $recorder->record(new SpanFinished($traceId, $spanId, $now->addSeconds(1), SpanStatus::Successful));
        $recorder->record(new TraceFinished($traceId, $now->addSeconds(1), TraceStatus::Successful));
    }
}
