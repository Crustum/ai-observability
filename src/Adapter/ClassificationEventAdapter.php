<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Adapter;

use Crustum\Ai\Event\ClassificationFailed;
use Crustum\Ai\Event\Classified;
use Crustum\Ai\Event\Classifying;
use Crustum\Ai\Responses\Data\Answer;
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
 * ClassificationEventAdapter
 *
 * Maps classification events to model spans.
 */
class ClassificationEventAdapter implements AiSdkEventAdapter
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
        return $event instanceof Classifying
            || $event instanceof Classified
            || $event instanceof ClassificationFailed;
    }

    /**
     * Adapt the given event to internal events.
     *
     * @param object $event SDK event.
     * @return list<object> Internal events.
     */
    public function adapt(object $event): array
    {
        if (
            ! $event instanceof Classifying
            && ! $event instanceof Classified
            && ! $event instanceof ClassificationFailed
        ) {
            return [];
        }

        $now = $this->now();
        $attributes = [
            'operation' => 'classification',
            'provider' => $event->provider->name(),
            'model' => $event->model,
        ];

        if ($event instanceof Classifying) {
            return [
                new TraceStarted($event->invocationId, $event->invocationId, 'Classification', $now, $attributes),
                new SpanStarted(
                    $event->invocationId,
                    $event->invocationId,
                    null,
                    SpanType::Model,
                    'Classification',
                    $now,
                    ['prompt' => $event->prompt->state, 'questions_count' => count($event->prompt->questions)],
                    $attributes,
                ),
            ];
        }

        if ($event instanceof Classified) {
            return [
                new SpanFinished(
                    $event->invocationId,
                    $event->invocationId,
                    $now,
                    SpanStatus::Successful,
                    ['answers' => array_map(fn(Answer $answer): array => $answer->toArray(), $event->response->answers)],
                    $this->tokenUsage($event->response->usage, $event->provider->name()),
                    attributes: $attributes,
                ),
                new TraceFinished($event->invocationId, $now, TraceStatus::Successful),
            ];
        }

        $error = ThrowableData::fromThrowable($event->exception);

        return [
            new SpanFinished(
                $event->invocationId,
                $event->invocationId,
                $now,
                SpanStatus::Failed,
                error: $error,
                attributes: $attributes,
            ),
            new TraceFinished($event->invocationId, $now, TraceStatus::Failed, $error, attributes: $attributes),
        ];
    }
}
