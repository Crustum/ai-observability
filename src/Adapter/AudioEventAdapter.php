<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Adapter;

use Crustum\Ai\Event\AudioFailed;
use Crustum\Ai\Event\AudioGenerated;
use Crustum\Ai\Event\GeneratingAudio;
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
 * AudioEventAdapter
 *
 * Maps audio events without recording generated binary data.
 */
class AudioEventAdapter implements AiSdkEventAdapter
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
        return $event instanceof GeneratingAudio
            || $event instanceof AudioGenerated
            || $event instanceof AudioFailed;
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

        if ($event instanceof GeneratingAudio) {
            $attributes = [
                'provider' => $event->provider->name(),
                'model' => $event->model,
                'operation' => 'audio.generate',
            ];

            return [
                new TraceStarted($event->invocationId, $event->invocationId, 'Audio generation', $now, $attributes),
                new SpanStarted(
                    $event->invocationId,
                    $event->invocationId,
                    null,
                    SpanType::Audio,
                    'Audio generation',
                    $now,
                    [
                        'text' => $event->prompt->text,
                        'voice' => $event->prompt->voice,
                        'instructions' => $event->prompt->instructions,
                    ],
                    $attributes,
                ),
            ];
        }

        if ($event instanceof AudioGenerated) {
            return [
                new SpanFinished(
                    $event->invocationId,
                    $event->invocationId,
                    $now,
                    SpanStatus::Successful,
                    [
                        'mime_type' => $event->response->mimeType(),
                        'encoded_bytes' => strlen($event->response->audio),
                        'audio_recorded' => false,
                    ],
                    usage: $this->tokenUsage($event->response->usage, $event->provider->name()),
                    attributes: [
                        'provider' => $event->provider->name(),
                        'model' => $event->model,
                    ],
                ),
                new TraceFinished($event->invocationId, $now, TraceStatus::Successful),
            ];
        }

        if ($event instanceof AudioFailed) {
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
