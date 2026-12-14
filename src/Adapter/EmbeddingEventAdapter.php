<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Adapter;

use Crustum\Ai\Event\EmbeddingsFailed;
use Crustum\Ai\Event\EmbeddingsGenerated;
use Crustum\Ai\Event\GeneratingEmbeddings;
use Crustum\AiObservability\Adapter\Trait\MapsAiDataTrait;
use Crustum\AiObservability\Data\SpanFinished;
use Crustum\AiObservability\Data\SpanStarted;
use Crustum\AiObservability\Data\ThrowableData;
use Crustum\AiObservability\Data\TokenUsage;
use Crustum\AiObservability\Data\TraceFinished;
use Crustum\AiObservability\Data\TraceStarted;
use Crustum\AiObservability\Enum\SpanStatus;
use Crustum\AiObservability\Enum\SpanType;
use Crustum\AiObservability\Enum\TraceStatus;

/**
 * EmbeddingEventAdapter
 *
 * Maps embedding events without recording vectors.
 */
class EmbeddingEventAdapter implements AiSdkEventAdapter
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
        return $event instanceof GeneratingEmbeddings
            || $event instanceof EmbeddingsGenerated
            || $event instanceof EmbeddingsFailed;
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

        if ($event instanceof GeneratingEmbeddings) {
            $attributes = [
                'provider' => $event->provider->name(),
                'model' => $event->model,
                'operation' => 'embeddings.generate',
            ];

            return [
                new TraceStarted($event->invocationId, $event->invocationId, 'Embeddings generation', $now, $attributes),
                new SpanStarted(
                    $event->invocationId,
                    $event->invocationId,
                    null,
                    SpanType::Embedding,
                    'Embeddings generation',
                    $now,
                    [
                        'inputs' => $event->prompt->inputs,
                        'dimensions' => $event->prompt->dimensions,
                    ],
                    $attributes,
                ),
            ];
        }

        if ($event instanceof EmbeddingsGenerated) {
            $inputTokens = $event->response->usage->inputTokens;

            return [
                new SpanFinished(
                    $event->invocationId,
                    $event->invocationId,
                    $now,
                    SpanStatus::Successful,
                    [
                        'embedding_count' => count($event->response->embeddings),
                        'vectors_recorded' => false,
                    ],
                    new TokenUsage(
                        input: $inputTokens,
                        total: $inputTokens,
                        outputApplicable: false,
                    ),
                    attributes: [
                        'provider' => $event->provider->name(),
                        'model' => $event->model,
                    ],
                ),
                new TraceFinished($event->invocationId, $now, TraceStatus::Successful),
            ];
        }

        if ($event instanceof EmbeddingsFailed) {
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
