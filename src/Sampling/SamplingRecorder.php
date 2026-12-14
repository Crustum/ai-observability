<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Sampling;

use Cake\Chronos\Chronos;
use Cake\Core\Configure;
use Crustum\AiObservability\Contracts\Recorder;
use Crustum\AiObservability\Contracts\Sampler;
use Crustum\AiObservability\Data\EventRecorded;
use Crustum\AiObservability\Data\SpanFinished;
use Crustum\AiObservability\Data\SpanStarted;
use Crustum\AiObservability\Data\TraceFinished;
use Crustum\AiObservability\Data\TraceStarted;
use Crustum\AiObservability\Enum\TraceStatus;
use Crustum\AiObservability\Recording\DatabaseRecorder;

/**
 * SamplingRecorder
 *
 * Buffers unsampled traces and promotes failures and slow traces.
 */
final class SamplingRecorder implements Recorder
{
    /**
     * @var array<string, array{
     *     sampled: bool,
     *     started_at: \Cake\Chronos\Chronos,
     *     buffer: bool,
     *     always_record_failures: bool,
     *     slow_threshold_ms: int|null,
     *     max_buffered_events: int,
     *     events: list<object>
     * }>
     */
    private array $traces = [];

    /**
     * @var list<string>
     */
    private array $activeTraces = [];

    /**
     * Constructor
     *
     * @param \Crustum\AiObservability\Recording\DatabaseRecorder $recorder Persisting recorder.
     * @param \Crustum\AiObservability\Contracts\Sampler $sampler Sampling decision maker.
     */
    public function __construct(
        private readonly DatabaseRecorder $recorder,
        private readonly Sampler $sampler,
    ) {
    }

    /**
     * Record the given event, buffering when the trace is unsampled.
     *
     * @param object $event Recorded event.
     * @return void
     */
    public function record(object $event): void
    {
        if ($event instanceof TraceStarted) {
            $this->start($event);

            return;
        }

        $traceId = $this->traceId($event);

        if ($traceId === null || ! isset($this->traces[$traceId])) {
            return;
        }

        $state = &$this->traces[$traceId];

        if ($state['sampled']) {
            $this->recorder->record($event);
        } elseif ($state['buffer']) {
            if (count($state['events']) >= $state['max_buffered_events']) {
                foreach ($state['events'] as $bufferedEvent) {
                    $this->recorder->record($bufferedEvent);
                }

                $state['sampled'] = true;
                $state['buffer'] = false;
                $state['events'] = [];
                $this->recorder->record($event);
            } else {
                $state['events'][] = $event;
            }
        }

        if ($event instanceof TraceFinished) {
            if (! $state['sampled'] && $this->shouldPromote($state, $event)) {
                foreach ($state['events'] as $bufferedEvent) {
                    $this->recorder->record($bufferedEvent);
                }
            }

            unset($state, $this->traces[$traceId]);
            $this->finish($traceId);
        }
    }

    /**
     * Reset all tracked trace state.
     *
     * @return void
     */
    public function reset(): void
    {
        $this->traces = [];
        $this->activeTraces = [];
    }

    /**
     * Start tracking the given trace.
     *
     * @param \Crustum\AiObservability\Data\TraceStarted $event Trace started event.
     * @return void
     */
    private function start(TraceStarted $event): void
    {
        if (isset($this->traces[$event->traceId])) {
            return;
        }

        $rate = (float)Configure::read('AiObservability.sampling.rate', 1.0);
        $sampled = $this->sampler->shouldSample($event->traceId, $rate);
        $alwaysRecordFailures = (bool)Configure::read(
            'AiObservability.sampling.always_record_failures',
            true,
        );
        $slowThreshold = Configure::read(
            'AiObservability.sampling.always_record_slow_traces_ms',
        );
        $slowThreshold = is_numeric($slowThreshold) && (int)$slowThreshold > 0
            ? (int)$slowThreshold
            : null;
        $buffer = ! $sampled && ($alwaysRecordFailures || $slowThreshold !== null);
        $maxBufferedEvents = max(
            1,
            (int)Configure::read('AiObservability.sampling.max_buffered_events', 100),
        );

        $this->traces[$event->traceId] = [
            'sampled' => $sampled,
            'started_at' => $event->startedAt,
            'buffer' => $buffer,
            'always_record_failures' => $alwaysRecordFailures,
            'slow_threshold_ms' => $slowThreshold,
            'max_buffered_events' => $maxBufferedEvents,
            'events' => $buffer ? [$event] : [],
        ];
        $this->activeTraces[] = $event->traceId;

        if ($sampled) {
            $this->recorder->record($event);
        }
    }

    /**
     * Decide whether a finished unsampled trace is promoted to storage.
     *
     * @param array{
     *     sampled: bool,
     *     started_at: \Cake\Chronos\Chronos,
     *     buffer: bool,
     *     always_record_failures: bool,
     *     slow_threshold_ms: int|null,
     *     max_buffered_events: int,
     *     events: list<object>
     * } $state Tracked trace state.
     * @param \Crustum\AiObservability\Data\TraceFinished $event Trace finished event.
     * @return bool True when the buffered events are promoted.
     */
    private function shouldPromote(array $state, TraceFinished $event): bool
    {
        if (
            $state['always_record_failures']
            && in_array($event->status, [TraceStatus::Failed, TraceStatus::Cancelled], true)
        ) {
            return true;
        }

        return $state['slow_threshold_ms'] !== null
            && $this->elapsedMilliseconds($state['started_at'], $event->endedAt)
                >= $state['slow_threshold_ms'];
    }

    /**
     * Measure the absolute elapsed milliseconds between two timestamps.
     *
     * @param \Cake\Chronos\Chronos $start Start timestamp.
     * @param \Cake\Chronos\Chronos $end End timestamp.
     * @return float Elapsed milliseconds.
     */
    private function elapsedMilliseconds(Chronos $start, Chronos $end): float
    {
        return abs(
            ((float)$end->format('U.u') - (float)$start->format('U.u')) * 1000,
        );
    }

    /**
     * Resolve the trace identifier for the given event.
     *
     * @param object $event Recorded event.
     * @return string|null Trace identifier, or null when unknown.
     */
    private function traceId(object $event): ?string
    {
        return match (true) {
            $event instanceof SpanStarted,
            $event instanceof SpanFinished,
            $event instanceof TraceFinished => $event->traceId,
            $event instanceof EventRecorded => $event->traceId ?? $this->currentTraceId(),
            default => null,
        };
    }

    /**
     * Get the most recently started active trace identifier.
     *
     * @return string|null Trace identifier, or null when none is active.
     */
    private function currentTraceId(): ?string
    {
        return $this->activeTraces === [] ? null : $this->activeTraces[array_key_last($this->activeTraces)];
    }

    /**
     * Drop the given trace from the active traces.
     *
     * @param string $traceId Trace identifier.
     * @return void
     */
    private function finish(string $traceId): void
    {
        $position = array_search($traceId, $this->activeTraces, true);

        if ($position !== false) {
            array_splice($this->activeTraces, $position, 1);
        }
    }
}
