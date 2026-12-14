<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Adapter;

use Crustum\Ai\Event\GeneratingImage;
use Crustum\Ai\Event\ImageFailed;
use Crustum\Ai\Event\ImageGenerated;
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
 * ImageEventAdapter
 *
 * Maps image events without recording generated binary data.
 */
class ImageEventAdapter implements AiSdkEventAdapter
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
        return $event instanceof GeneratingImage
            || $event instanceof ImageGenerated
            || $event instanceof ImageFailed;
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

        if ($event instanceof GeneratingImage) {
            $attributes = [
                'provider' => $event->provider->name(),
                'model' => $event->model,
                'operation' => 'image.generate',
            ];

            return [
                new TraceStarted($event->invocationId, $event->invocationId, 'Image generation', $now, $attributes),
                new SpanStarted(
                    $event->invocationId,
                    $event->invocationId,
                    null,
                    SpanType::Image,
                    'Image generation',
                    $now,
                    [
                        'prompt' => $event->prompt->prompt,
                        'size' => $event->prompt->size,
                        'quality' => $event->prompt->quality,
                        'attachments_count' => $event->prompt->attachments->count(),
                    ],
                    $attributes,
                ),
            ];
        }

        if ($event instanceof ImageGenerated) {
            return [
                new SpanFinished(
                    $event->invocationId,
                    $event->invocationId,
                    $now,
                    SpanStatus::Successful,
                    ['image_count' => count($event->response)],
                    $this->tokenUsage($event->response->usage, $event->provider->name()),
                    attributes: [
                        'provider' => $event->provider->name(),
                        'model' => $event->model,
                        ...array_intersect_key($event->response->usage->toArray(), array_flip([
                            'image_input_tokens', 'image_output_tokens',
                        ])),
                    ],
                ),
                new TraceFinished($event->invocationId, $now, TraceStatus::Successful),
            ];
        }

        if ($event instanceof ImageFailed) {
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
