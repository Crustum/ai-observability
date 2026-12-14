<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Adapter;

use Crustum\Ai\Event\GeneratingTranscription;
use Crustum\Ai\Event\TranscriptionFailed;
use Crustum\Ai\Event\TranscriptionGenerated;
use Crustum\AiObservability\Adapter\Trait\MapsAiDataTrait;
use Crustum\AiObservability\Data\SpanFinished;
use Crustum\AiObservability\Data\SpanStarted;
use Crustum\AiObservability\Data\ThrowableData;
use Crustum\AiObservability\Data\TraceFinished;
use Crustum\AiObservability\Data\TraceStarted;
use Crustum\AiObservability\Enum\SpanStatus;
use Crustum\AiObservability\Enum\SpanType;
use Crustum\AiObservability\Enum\TraceStatus;

/**
 * TranscriptionEventAdapter
 *
 * Maps transcription events from verified response properties.
 */
class TranscriptionEventAdapter implements AiSdkEventAdapter
{
    use MapsAiDataTrait;

    /**
     * Check whether the given event is supported.
     *
     * @param object $event SDK event.
     * @return bool True when the event can be adapted.
     */
    public function supports(object $event): bool
    {
        return $event instanceof GeneratingTranscription
            || $event instanceof TranscriptionGenerated
            || $event instanceof TranscriptionFailed;
    }

    /**
     * Adapt the given event to internal events.
     *
     * @param object $event SDK event.
     * @return list<object> Internal events.
     */
    public function adapt(object $event): array
    {
        $now = $this->now();

        if ($event instanceof GeneratingTranscription) {
            $attributes = [
                'provider' => $event->provider->name(),
                'model' => $event->model,
                'operation' => 'transcription.generate',
            ];

            return [
                new TraceStarted($event->invocationId, $event->invocationId, 'Transcription', $now, $attributes),
                new SpanStarted(
                    $event->invocationId,
                    $event->invocationId,
                    null,
                    SpanType::Transcription,
                    'Transcription',
                    $now,
                    [
                        'audio_type' => $event->prompt->audio::class,
                        'language' => $event->prompt->language,
                        'diarize' => $event->prompt->diarize,
                    ],
                    $attributes,
                ),
            ];
        }

        if ($event instanceof TranscriptionGenerated) {
            return [
                new SpanFinished(
                    $event->invocationId,
                    $event->invocationId,
                    $now,
                    SpanStatus::Successful,
                    [
                        'text' => $event->response->text,
                        'segments_count' => $event->response->segments->count(),
                    ],
                    $this->tokenUsage($event->response->usage, $event->provider->name()),
                    attributes: [
                        'provider' => $event->provider->name(),
                        'model' => $event->model,
                        ...array_intersect_key($event->response->usage->toArray(), ['audio_seconds' => true]),
                    ],
                ),
                new TraceFinished($event->invocationId, $now, TraceStatus::Successful),
            ];
        }

        if ($event instanceof TranscriptionFailed) {
            $error = ThrowableData::fromThrowable($event->exception);

            return [
                new SpanFinished(
                    $event->invocationId,
                    $event->invocationId,
                    $now,
                    SpanStatus::Failed,
                    error: $error,
                    attributes: [
                        'provider' => $event->provider->name(),
                        'model' => $event->model,
                    ],
                ),
                new TraceFinished(
                    $event->invocationId,
                    $now,
                    TraceStatus::Failed,
                    $error,
                    attributes: [
                        'provider' => $event->provider->name(),
                        'model' => $event->model,
                    ],
                ),
            ];
        }

        return [];
    }
}
