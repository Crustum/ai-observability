<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Recording;

use Cake\Core\Configure;
use Cake\Log\Log;
use Closure;
use Crustum\AiObservability\Contracts\Recorder;
use Crustum\AiObservability\Job\PersistRecordedEventsJob;
use Crustum\AiObservability\Sampling\SamplingRecorder;
use Throwable;

/**
 * PersistenceRecorder
 *
 * Persists events synchronously, after the response, or through the queue.
 */
final class PersistenceRecorder implements Recorder
{
    /**
     * @var list<object>
     */
    private array $events = [];

    /**
     * @var bool
     */
    private bool $scheduled = false;

    /**
     * Constructor
     *
     * @param \Crustum\AiObservability\Sampling\SamplingRecorder $recorder Sampling recorder.
     * @param \Crustum\AiObservability\Recording\InternalEventSerializer $serializer Event serializer.
     * @param \Closure $dispatcher Queue dispatcher receiving the job, connection, and queue name.
     */
    public function __construct(
        private readonly SamplingRecorder $recorder,
        private readonly InternalEventSerializer $serializer,
        private readonly Closure $dispatcher,
    ) {
    }

    /**
     * Record the given event in the configured mode.
     *
     * @param object $event Recorded event.
     * @return void
     */
    public function record(object $event): void
    {
        $mode = $this->mode();

        if ($mode === 'sync') {
            $this->recorder->record($event);

            return;
        }

        $this->events[] = $event;

        if ($this->scheduled) {
            return;
        }

        $this->scheduled = true;

        register_shutdown_function(function () use ($mode): void {
            $this->flush($mode);
        });
    }

    /**
     * Flush buffered events in the given mode.
     *
     * @param string|null $mode Recording mode, or null for the configured mode.
     * @return void
     */
    public function flush(?string $mode = null): void
    {
        $events = $this->events;
        $this->events = [];
        $this->scheduled = false;

        if ($events === []) {
            return;
        }

        if (($mode ?? $this->mode()) === 'queue') {
            $this->dispatch($events);

            return;
        }

        foreach ($events as $event) {
            try {
                $this->recorder->record($event);
            } catch (Throwable $throwable) {
                $this->debug('AI Observability failed to persist an after-response event.', $throwable);
            }
        }
    }

    /**
     * Dispatch the given events to the queue.
     *
     * @param list<object> $events Buffered events.
     * @return void
     */
    private function dispatch(array $events): void
    {
        try {
            $payloads = [];

            foreach ($events as $event) {
                $payload = $this->serializer->serialize($event);

                if ($payload !== null) {
                    $payloads[] = $payload;
                }
            }

            if ($payloads === []) {
                return;
            }

            $job = new PersistRecordedEventsJob($payloads);
            $maxPayloadBytes = max(
                1,
                (int)Configure::read(
                    'AiObservability.queue.max_payload_bytes',
                    180_000,
                ),
            );

            if ($job->payloadBytes() > $maxPayloadBytes) {
                foreach ($events as $event) {
                    $this->recorder->record($event);
                }

                return;
            }

            ($this->dispatcher)(
                $job,
                (string)Configure::read('AiObservability.queue.connection', 'default'),
                (string)Configure::read('AiObservability.queue.name', 'default'),
            );
        } catch (Throwable $throwable) {
            $this->debug('AI Observability failed to dispatch queued recording.', $throwable);
        }
    }

    /**
     * Get the configured recording mode.
     *
     * @return string Recording mode.
     */
    private function mode(): string
    {
        $mode = Configure::read('AiObservability.recording_mode', 'sync');

        return in_array($mode, ['sync', 'after_response', 'queue'], true)
            ? $mode
            : 'sync';
    }

    /**
     * Log a debug message when debugging is enabled.
     *
     * @param string $message Log message.
     * @param \Throwable $throwable Logged exception.
     * @return void
     */
    private function debug(string $message, Throwable $throwable): void
    {
        if (Configure::read('AiObservability.debug')) {
            Log::debug($message, ['exception' => $throwable]);
        }
    }
}
