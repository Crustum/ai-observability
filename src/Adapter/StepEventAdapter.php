<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Adapter;

use Cake\Utility\Text;
use Crustum\Ai\Event\AgentFailed;
use Crustum\Ai\Event\AgentPrompted;
use Crustum\Ai\Event\StartingStep;
use Crustum\Ai\Event\StepCompleted;
use Crustum\Ai\Event\StepFailed;
use Crustum\Ai\Responses\Data\ToolCall;
use Crustum\AiObservability\Adapter\Trait\MapsAiDataTrait;
use Crustum\AiObservability\Data\SpanFinished;
use Crustum\AiObservability\Data\SpanStarted;
use Crustum\AiObservability\Data\ThrowableData;
use Crustum\AiObservability\Enum\SpanStatus;
use Crustum\AiObservability\Enum\SpanType;

/**
 * StepEventAdapter
 *
 * Maps model step events to model spans as they happen, including failed attempts.
 */
class StepEventAdapter implements AiSdkEventAdapter
{
    use MapsAiDataTrait;

    /**
     * @var array<string, array<int, string>>
     */
    private array $spans = [];

    /**
     * Check whether the given event is supported.
     *
     * @param object $event SDK event.
     * @return bool True when the event can be adapted.
     */
    public function supports(object $event): bool
    {
        return $event instanceof StartingStep
            || $event instanceof StepCompleted
            || $event instanceof StepFailed
            || $event instanceof AgentFailed
            || $event instanceof AgentPrompted;
    }

    /**
     * Adapt the given event to internal events.
     *
     * @param object $event SDK event.
     * @return list<object> Internal events.
     */
    public function adapt(object $event): array
    {
        if ($event instanceof AgentFailed || $event instanceof AgentPrompted) {
            unset($this->spans[$event->invocationId]);

            return [];
        }

        if ($event instanceof StartingStep) {
            $spanId = Text::uuid();
            $this->spans[$event->invocationId][$event->stepNumber] = $spanId;

            return [new SpanStarted(
                $event->invocationId,
                $spanId,
                $event->invocationId,
                SpanType::Model,
                $event->provider->name() . '/' . $event->model,
                $this->now(),
                ['step' => $event->stepNumber],
                [
                    'provider' => $event->provider->name(),
                    'model' => $event->model,
                    'is_final_step' => $event->isFinalStep,
                    'timing' => 'sdk_step_events',
                ],
            )];
        }

        if (! $event instanceof StepCompleted && ! $event instanceof StepFailed) {
            return [];
        }

        $spanId = $this->spans[$event->invocationId][$event->stepNumber] ?? null;
        unset($this->spans[$event->invocationId][$event->stepNumber]);

        if (($this->spans[$event->invocationId] ?? []) === []) {
            unset($this->spans[$event->invocationId]);
        }

        if ($spanId === null) {
            return [];
        }

        $attributes = [
            'provider' => $event->provider->name(),
            'model' => $event->model,
            'sdk_duration_ms' => $event->time,
            'timing' => 'sdk_step_events',
        ];

        if ($event instanceof StepFailed) {
            return [new SpanFinished(
                $event->invocationId,
                $spanId,
                $this->now(),
                SpanStatus::Failed,
                error: ThrowableData::fromThrowable($event->exception),
                attributes: $attributes,
            )];
        }

        $response = $event->response;
        $provider = $response->meta->provider ?? $event->provider->name();

        return [new SpanFinished(
            $event->invocationId,
            $spanId,
            $this->now(),
            SpanStatus::Successful,
            [
                'text' => $response->text,
                'finish_reason' => $response->finishReason->value,
                'tool_calls' => array_map(fn(ToolCall $call): array => [
                    'id' => $call->id,
                    'name' => $call->name,
                    'arguments' => $call->arguments,
                ], $response->toolCalls),
            ],
            $this->tokenUsage($response->usage, $provider),
            attributes: [
                ...$attributes,
                'provider' => $provider,
                'model' => $response->meta->model ?? $event->model,
            ],
        )];
    }

    /**
     * Reset the tracked step spans.
     *
     * @return void
     */
    public function reset(): void
    {
        $this->spans = [];
    }
}
