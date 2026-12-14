<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Adapter;

use Crustum\Ai\Event\Reranked;
use Crustum\Ai\Event\Reranking;
use Crustum\Ai\Event\RerankingFailed;
use Crustum\Ai\Responses\Data\RankedDocument;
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
 * RerankEventAdapter
 *
 * Maps reranking events to normalized arrays.
 */
class RerankEventAdapter implements AiSdkEventAdapter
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
        return $event instanceof Reranking
            || $event instanceof Reranked
            || $event instanceof RerankingFailed;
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

        if ($event instanceof Reranking) {
            $attributes = [
                'provider' => $event->provider->name(),
                'model' => $event->model,
                'operation' => 'rerank',
            ];

            return [
                new TraceStarted($event->invocationId, $event->invocationId, 'Reranking', $now, $attributes),
                new SpanStarted(
                    $event->invocationId,
                    $event->invocationId,
                    null,
                    SpanType::Rerank,
                    'Reranking',
                    $now,
                    [
                        'query' => $event->prompt->query,
                        'documents' => $event->prompt->documents,
                        'limit' => $event->prompt->limit,
                    ],
                    $attributes,
                ),
            ];
        }

        if ($event instanceof Reranked) {
            return [
                new SpanFinished(
                    $event->invocationId,
                    $event->invocationId,
                    $now,
                    SpanStatus::Successful,
                    [
                        'results' => array_map(
                            fn(RankedDocument $result): array => $result->toArray(),
                            $event->response->results,
                        ),
                    ],
                    usage: new TokenUsage(
                        input: $event->response->usage->inputTokens,
                        total: $event->response->usage->inputTokens,
                        outputApplicable: false,
                    ),
                    attributes: [
                        'provider' => $event->provider->name(),
                        'model' => $event->model,
                        'search_units' => $event->response->usage->searchUnits,
                    ],
                ),
                new TraceFinished($event->invocationId, $now, TraceStatus::Successful),
            ];
        }

        if ($event instanceof RerankingFailed) {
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
