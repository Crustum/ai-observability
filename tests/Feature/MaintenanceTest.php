<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Feature;

use Cake\Chronos\Chronos;
use Crustum\AiObservability\Data\SpanFinished;
use Crustum\AiObservability\Data\SpanStarted;
use Crustum\AiObservability\Data\TraceFinished;
use Crustum\AiObservability\Data\TraceStarted;
use Crustum\AiObservability\Enum\SpanStatus;
use Crustum\AiObservability\Enum\SpanType;
use Crustum\AiObservability\Enum\TraceStatus;
use Crustum\AiObservability\Test\Support\AiObservabilityTestCase;

/**
 * MaintenanceTest
 *
 * Covers pruning, clearing, and stale recovery.
 */
final class MaintenanceTest extends AiObservabilityTestCase
{
    /**
     * Test that traces older than the cutoff are pruned with their children.
     *
     * @return void
     */
    public function testPrunesOldTracesWithChildren(): void
    {
        $old = Chronos::now()->subMinutes(60 * 24 * 30);
        $this->recordFinishedTrace('018f47a2-4f4e-7d10-9c2f-6f447d7a6001', $old);
        $this->recordFinishedTrace('018f47a2-4f4e-7d10-9c2f-6f447d7a6002', Chronos::now());

        $deleted = $this->traceRepository()->pruneBefore(Chronos::now()->subMinutes(60 * 24 * 15));

        $this->assertSame(1, $deleted);
        $this->assertSame(1, $this->countRows($this->traces()));
        $this->assertSame(1, $this->countRows($this->spans()));
        $this->assertNull($this->traces()->find()->where(['trace_id' => '018f47a2-4f4e-7d10-9c2f-6f447d7a6001'])->first());
    }

    /**
     * Test that all stored records are cleared.
     *
     * @return void
     */
    public function testClearsAllStoredRecords(): void
    {
        $this->recordFinishedTrace('018f47a2-4f4e-7d10-9c2f-6f447d7a6001', Chronos::now());
        $this->recordFinishedTrace('018f47a2-4f4e-7d10-9c2f-6f447d7a6002', Chronos::now());

        $deleted = $this->traceRepository()->clear();

        $this->assertSame(2, $deleted);
        $this->assertSame(0, $this->countRows($this->traces()));
        $this->assertSame(0, $this->countRows($this->spans()));
        $this->assertSame(0, $this->countRows($this->events()));
    }

    /**
     * Test that stale running traces and spans are recovered in bounded chunks.
     *
     * @return void
     */
    public function testRecoversStaleRunningTracesAndSpans(): void
    {
        $old = $this->recordRunningTrace(
            '018f47a2-4f4e-7d10-9c2f-6f447d7a6001',
            Chronos::now()->subMinutes(30),
        );
        $fresh = $this->recordRunningTrace(
            '018f47a2-4f4e-7d10-9c2f-6f447d7a6002',
            Chronos::now()->subMinutes(2),
        );

        $recovered = $this->traceRepository()->recoverStaleBefore(Chronos::now()->subMinutes(15), 1);

        $this->assertSame(['traces' => 1, 'spans' => 1], $recovered);

        $oldTrace = $this->traces()->find()->where(['trace_id' => $old])->first();
        $oldSpan = $this->spans()->find()->where(['trace_id' => $old])->first();
        $freshTrace = $this->traces()->find()->where(['trace_id' => $fresh])->first();
        $freshSpan = $this->spans()->find()->where(['trace_id' => $fresh])->first();

        $this->assertNotNull($oldTrace);
        $this->assertNotNull($oldSpan);
        $this->assertNotNull($freshTrace);
        $this->assertNotNull($freshSpan);
        $this->assertSame('cancelled', $oldTrace->get('status'));
        $this->assertNotNull($oldTrace->get('ended_at'));
        $this->assertSame('incomplete_trace', $oldTrace->get('metadata')['stale_recovery']['reason']);
        $this->assertSame('cancelled', $oldSpan->get('status'));
        $this->assertGreaterThan(0, $oldSpan->get('duration_ms'));
        $this->assertSame('running', $freshTrace->get('status'));
        $this->assertSame('running', $freshSpan->get('status'));
    }

    /**
     * Record a finished trace with one span.
     *
     * @param string $traceId Trace identifier.
     * @param \Cake\Chronos\Chronos $startedAt Start timestamp.
     * @return void
     */
    private function recordFinishedTrace(string $traceId, Chronos $startedAt): void
    {
        $recorder = $this->pipeline();
        // Span ids are UUIDs too; derive a sibling UUID from the trace id.
        $spanId = substr($traceId, 0, -2) . '1' . substr($traceId, -1);

        $recorder->record(new TraceStarted($traceId, $spanId, 'Finished trace', $startedAt));
        $recorder->record(new SpanStarted($traceId, $spanId, null, SpanType::Agent, 'Agent', $startedAt));
        $recorder->record(new SpanFinished($traceId, $spanId, $startedAt->addSeconds(1), SpanStatus::Successful));
        $recorder->record(new TraceFinished($traceId, $startedAt->addSeconds(2), TraceStatus::Successful));
    }

    /**
     * Record a still-running trace with one span.
     *
     * @param string $traceId Trace identifier.
     * @param \Cake\Chronos\Chronos $startedAt Start timestamp.
     * @return string Trace identifier.
     */
    private function recordRunningTrace(string $traceId, Chronos $startedAt): string
    {
        $recorder = $this->pipeline();
        // Span ids are UUIDs too; derive a sibling UUID from the trace id.
        $spanId = substr($traceId, 0, -2) . '1' . substr($traceId, -1);

        $recorder->record(new TraceStarted($traceId, $spanId, 'Running trace', $startedAt));
        $recorder->record(new SpanStarted($traceId, $spanId, null, SpanType::Agent, 'Agent', $startedAt));

        return $traceId;
    }
}
