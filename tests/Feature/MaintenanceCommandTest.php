<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Feature;

use Cake\Chronos\Chronos;
use Cake\Console\TestSuite\ConsoleIntegrationTestTrait;
use Crustum\AiObservability\Data\SpanFinished;
use Crustum\AiObservability\Data\SpanStarted;
use Crustum\AiObservability\Data\TraceFinished;
use Crustum\AiObservability\Data\TraceStarted;
use Crustum\AiObservability\Enum\SpanStatus;
use Crustum\AiObservability\Enum\SpanType;
use Crustum\AiObservability\Enum\TraceStatus;
use Crustum\AiObservability\Test\Support\AiObservabilityTestCase;

/**
 * MaintenanceCommandTest
 *
 * Covers the prune, clear, recover-stale, and status commands.
 */
final class MaintenanceCommandTest extends AiObservabilityTestCase
{
    use ConsoleIntegrationTestTrait;

    private const string TRACE_OLD = '018f47a2-4f4e-7d10-9c2f-6f447d7a6101';
    private const string TRACE_NEW = '018f47a2-4f4e-7d10-9c2f-6f447d7a6102';
    private const string TRACE_STALE = '018f47a2-4f4e-7d10-9c2f-6f447d7a6103';

    /**
     * Test that prune deletes traces older than the retention window.
     *
     * @return void
     */
    public function testPrunesOldTraces(): void
    {
        $this->seedTrace(self::TRACE_OLD, '-30 days');
        $this->seedTrace(self::TRACE_NEW, '-1 day');

        $this->exec('ai observability prune --days 7');

        $this->assertExitCode(0);
        $this->assertOutputContains('Pruned 1 trace(s).');
        $this->assertFalse($this->traces()->exists(['trace_id' => self::TRACE_OLD]));
        $this->assertTrue($this->traces()->exists(['trace_id' => self::TRACE_NEW]));
    }

    /**
     * Test that prune rejects invalid options.
     *
     * @return void
     */
    public function testPruneRejectsInvalidOptions(): void
    {
        $this->exec('ai observability prune --days=-1');

        $this->assertExitCode(1);
        $this->assertErrorContains('Days must be zero or greater and chunk must be greater than zero.');
    }

    /**
     * Test that clear deletes everything with force.
     *
     * @return void
     */
    public function testClearsWithForce(): void
    {
        $this->seedTrace(self::TRACE_OLD, '-30 days');
        $this->seedTrace(self::TRACE_NEW, '-1 day');

        $this->exec('ai observability clear --force');

        $this->assertExitCode(0);
        $this->assertOutputContains('Cleared 2 trace(s).');
        $this->assertSame(0, $this->countRows($this->traces()));
    }

    /**
     * Test that clear asks for confirmation without force.
     *
     * @return void
     */
    public function testClearAsksWithoutForce(): void
    {
        $this->seedTrace(self::TRACE_OLD, '-30 days');

        $this->exec('ai observability clear', ['n']);

        $this->assertExitCode(0);
        $this->assertErrorContains('No traces were deleted.');
        $this->assertTrue($this->traces()->exists(['trace_id' => self::TRACE_OLD]));
    }

    /**
     * Test that recover-stale closes old running traces.
     *
     * @return void
     */
    public function testRecoversStaleTraces(): void
    {
        $this->seedRunningTrace(self::TRACE_STALE, '-60 minutes');

        $this->exec('ai observability recover-stale --minutes 15');

        $this->assertExitCode(0);
        $this->assertOutputContains('Recovered 1 trace(s) and 1 span(s).');
    }

    /**
     * Test that status reports the installation.
     *
     * @return void
     */
    public function testStatusReportsInstallation(): void
    {
        $this->seedTrace(self::TRACE_NEW, '-1 day');

        $this->exec('ai observability status');

        $this->assertExitCode(0);
        $this->assertOutputContains('Migrations');
        $this->assertOutputContains('applied (');
        $this->assertOutputContains('Cake AI SDK');
        $this->assertOutputContains('Recording mode');
        $this->assertOutputContains('Authorization');
    }

    /**
     * Seed a finished trace backdated by the given modifier.
     *
     * @param string $traceId Trace identifier.
     * @param string $modifier Relative time modifier.
     * @return void
     */
    private function seedTrace(string $traceId, string $modifier): void
    {
        $now = Chronos::now();
        $recorder = $this->pipeline();
        // Span ids are UUIDs too; derive a sibling UUID from the trace id.
        $spanId = substr($traceId, 0, -2) . '1' . substr($traceId, -1);

        $recorder->record(new TraceStarted($traceId, $spanId, 'Command trace', $now));
        $recorder->record(new SpanStarted($traceId, $spanId, null, SpanType::Internal, 'Span', $now));
        $recorder->record(new SpanFinished($traceId, $spanId, $now, SpanStatus::Successful));
        $recorder->record(new TraceFinished($traceId, $now, TraceStatus::Successful));

        $this->traces()->updateAll(
            ['started_at' => new Chronos($modifier)],
            ['trace_id' => $traceId],
        );
        $this->spans()->updateAll(
            ['started_at' => new Chronos($modifier)],
            ['trace_id' => $traceId],
        );
    }

    /**
     * Seed a running trace backdated by the given modifier.
     *
     * @param string $traceId Trace identifier.
     * @param string $modifier Relative time modifier.
     * @return void
     */
    private function seedRunningTrace(string $traceId, string $modifier): void
    {
        $now = Chronos::now();
        $recorder = $this->pipeline();
        // Span ids are UUIDs too; derive a sibling UUID from the trace id.
        $spanId = substr($traceId, 0, -2) . '1' . substr($traceId, -1);

        $recorder->record(new TraceStarted($traceId, $spanId, 'Stale trace', $now));
        $recorder->record(new SpanStarted($traceId, $spanId, null, SpanType::Internal, 'Span', $now));

        $this->traces()->updateAll(
            ['started_at' => new Chronos($modifier)],
            ['trace_id' => $traceId],
        );
        $this->spans()->updateAll(
            ['started_at' => new Chronos($modifier)],
            ['trace_id' => $traceId],
        );
    }
}
