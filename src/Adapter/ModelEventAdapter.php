<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Adapter;

use Cake\Chronos\Chronos;
use Cake\Utility\Text;
use Crustum\Ai\Event\AgentPrompted;
use Crustum\Ai\Responses\Data\Step;
use Crustum\Ai\Responses\Data\ToolCall;
use Crustum\Ai\Responses\StreamedAgentResponse;
use Crustum\Ai\Streaming\Event\Error as StreamError;
use Crustum\Ai\Streaming\Event\StreamEnd;
use Crustum\Ai\Streaming\Event\StreamStart;
use Crustum\Ai\Streaming\Event\TextDelta;
use Crustum\AiObservability\Adapter\Trait\MapsAiDataTrait;
use Crustum\AiObservability\Data\EventRecorded;
use Crustum\AiObservability\Data\SpanFinished;
use Crustum\AiObservability\Data\SpanStarted;
use Crustum\AiObservability\Data\ThrowableData;
use Crustum\AiObservability\Enum\SpanStatus;
use Crustum\AiObservability\Enum\SpanType;

/**
 * ModelEventAdapter
 *
 * Reconstructs model spans from completed agent responses.
 */
class ModelEventAdapter implements AiSdkEventAdapter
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
        return $event instanceof AgentPrompted;
    }

    /**
     * Adapt the given event to internal events.
     *
     * @param object $event SDK event.
     * @return list<object> Internal events.
     */
    public function adapt(object $event): array
    {
        if (! $event instanceof AgentPrompted) {
            return [];
        }

        if ($event->response instanceof StreamedAgentResponse) {
            return $this->adaptStreamed($event, $event->response);
        }

        $events = [];
        $observedAt = $this->now();

        foreach ($event->response->steps as $index => $step) {
            $events = [
                ...$events,
                ...$this->adaptStep($event, $step, $index, $observedAt),
            ];
        }

        return $events;
    }

    /**
     * Adapt the given response step.
     *
     * @param \Crustum\Ai\Event\AgentPrompted $event Agent prompted event.
     * @param \Crustum\Ai\Responses\Data\Step $step Response step.
     * @param int $index Step index.
     * @param \Cake\Chronos\Chronos $observedAt Observation timestamp.
     * @return list<object> Internal events.
     */
    private function adaptStep(
        AgentPrompted $event,
        Step $step,
        int $index,
        Chronos $observedAt,
    ): array {
        $spanId = Text::uuid();
        $provider = $step->meta->provider ?? $event->prompt->provider->name();
        $model = $step->meta->model ?? $event->prompt->model;

        return [
            new SpanStarted(
                traceId: $event->invocationId,
                spanId: $spanId,
                parentSpanId: $event->invocationId,
                type: SpanType::Model,
                name: $provider . '/' . $model,
                startedAt: $observedAt,
                request: ['step' => $index + 1],
                attributes: [
                    'provider' => $provider,
                    'model' => $model,
                    'timing' => 'reconstructed_at_completion',
                ],
            ),
            new SpanFinished(
                traceId: $event->invocationId,
                spanId: $spanId,
                endedAt: $observedAt,
                status: SpanStatus::Successful,
                response: [
                    'text' => $step->text,
                    'finish_reason' => $step->finishReason->value,
                    'tool_calls' => array_map(
                        fn(ToolCall $toolCall): array => [
                            'id' => $toolCall->id,
                            'name' => $toolCall->name,
                            'arguments' => $toolCall->arguments,
                        ],
                        $step->toolCalls,
                    ),
                ],
                usage: $this->tokenUsage($step->usage, $provider),
                attributes: [
                    'provider' => $provider,
                    'model' => $model,
                    'timing' => 'reconstructed_at_completion',
                ],
            ),
        ];
    }

    /**
     * Adapt the given streamed response.
     *
     * @param \Crustum\Ai\Event\AgentPrompted $event Agent prompted event.
     * @param \Crustum\Ai\Responses\StreamedAgentResponse $response Streamed response.
     * @return list<object> Internal events.
     */
    private function adaptStreamed(
        AgentPrompted $event,
        StreamedAgentResponse $response,
    ): array {
        $streamStart = $response->events
            ->filter(fn(object $item): bool => $item instanceof StreamStart)
            ->first();
        $streamEnd = $response->events
            ->filter(fn(object $item): bool => $item instanceof StreamEnd)
            ->last();
        $streamError = $response->events
            ->filter(fn(object $item): bool => $item instanceof StreamError && ! $item->recoverable)
            ->first();

        if (
            ! $streamStart instanceof StreamStart
            || (
                ! $streamEnd instanceof StreamEnd
                && ! $streamError instanceof StreamError
            )
        ) {
            return [];
        }

        $spanId = Text::uuid();
        $firstToken = $response->events
            ->filter(fn(object $item): bool => $item instanceof TextDelta)
            ->first();
        $startedAt = Chronos::createFromTimestamp($streamStart->timestamp);
        $endedAt = Chronos::createFromTimestamp(
            $streamEnd instanceof StreamEnd
                ? $streamEnd->timestamp
                : $streamError->timestamp,
        );
        $firstTokenAt = $firstToken instanceof TextDelta
            ? Chronos::createFromTimestamp($firstToken->timestamp)
            : null;
        $timeToFirstToken = $firstTokenAt instanceof Chronos
            ? (int)round(($firstToken->timestamp - $streamStart->timestamp) * 1000)
            : null;
        $successful = $streamEnd instanceof StreamEnd
            && $streamEnd->reason !== 'error'
            && ! $streamError instanceof StreamError;
        $error = $streamError instanceof StreamError
            ? new ThrowableData($streamError->type, $streamError->message)
            : null;

        return [
            new SpanStarted(
                traceId: $event->invocationId,
                spanId: $spanId,
                parentSpanId: $event->invocationId,
                type: SpanType::Model,
                name: $streamStart->provider . '/' . $streamStart->model,
                startedAt: $startedAt,
                request: ['streaming' => true],
                attributes: [
                    'provider' => $streamStart->provider,
                    'model' => $streamStart->model,
                    'request_started_at' => $startedAt->toIso8601String(),
                    'first_token_at' => $firstTokenAt?->toIso8601String(),
                    'time_to_first_token_ms' => $timeToFirstToken,
                ],
            ),
            new EventRecorded(
                traceId: $event->invocationId,
                spanId: $spanId,
                eventType: 'stream_started',
                occurredAt: $startedAt,
                payload: [
                    'provider' => $streamStart->provider,
                    'model' => $streamStart->model,
                ],
            ),
            ...($firstTokenAt instanceof Chronos ? [
                new EventRecorded(
                    traceId: $event->invocationId,
                    spanId: $spanId,
                    eventType: 'first_token_received',
                    occurredAt: $firstTokenAt,
                    payload: [
                        'time_to_first_token_ms' => $timeToFirstToken,
                    ],
                ),
            ] : []),
            new SpanFinished(
                traceId: $event->invocationId,
                spanId: $spanId,
                endedAt: $endedAt,
                status: $successful ? SpanStatus::Successful : SpanStatus::Failed,
                response: [
                    'text' => $response->text,
                    'finish_reason' => $streamEnd instanceof StreamEnd
                        ? $streamEnd->reason
                        : 'error',
                ],
                usage: $streamEnd instanceof StreamEnd
                    ? $this->tokenUsage($response->usage, $streamStart->provider)
                    : null,
                error: $error,
                attributes: [
                    'provider' => $streamStart->provider,
                    'model' => $streamStart->model,
                    'response_completed_at' => $endedAt->toIso8601String(),
                    'time_to_first_token_ms' => $timeToFirstToken,
                ],
            ),
            new EventRecorded(
                traceId: $event->invocationId,
                spanId: $spanId,
                eventType: 'response_completed',
                occurredAt: $endedAt,
                payload: [
                    'finish_reason' => $streamEnd instanceof StreamEnd
                        ? $streamEnd->reason
                        : 'error',
                    'successful' => $successful,
                ],
            ),
        ];
    }
}
