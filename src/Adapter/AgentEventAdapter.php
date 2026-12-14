<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Adapter;

use Cake\Chronos\Chronos;
use Crustum\Ai\Contracts\RemembersConversations;
use Crustum\Ai\Event\AgentFailed;
use Crustum\Ai\Event\AgentFailedOver;
use Crustum\Ai\Event\AgentPrompted;
use Crustum\Ai\Event\AgentStreamed;
use Crustum\Ai\Event\PromptingAgent;
use Crustum\Ai\Event\StreamingAgent;
use Crustum\Ai\Event\ToolApprovalRequested;
use Crustum\Ai\Event\ToolApprovalResolved;
use Crustum\Ai\Prompts\AgentPrompt;
use Crustum\Ai\Responses\StreamedAgentResponse;
use Crustum\Ai\Streaming\Event\Error as StreamError;
use Crustum\Ai\Streaming\Event\StreamEnd;
use Crustum\Ai\Streaming\Event\StreamEvent;
use Crustum\Ai\Streaming\Event\StreamStart;
use Crustum\Ai\Streaming\Event\TextDelta;
use Crustum\AiObservability\Adapter\Trait\MapsAiDataTrait;
use Crustum\AiObservability\Data\EventRecorded;
use Crustum\AiObservability\Data\SpanFinished;
use Crustum\AiObservability\Data\SpanStarted;
use Crustum\AiObservability\Data\ThrowableData;
use Crustum\AiObservability\Data\TraceFinished;
use Crustum\AiObservability\Data\TraceStarted;
use Crustum\AiObservability\Enum\SpanStatus;
use Crustum\AiObservability\Enum\SpanType;
use Crustum\AiObservability\Enum\TraceStatus;

/**
 * AgentEventAdapter
 *
 * Maps agent lifecycle events to trace and span events.
 */
class AgentEventAdapter implements AiSdkEventAdapter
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
        return $event instanceof PromptingAgent
            || $event instanceof AgentPrompted
            || $event instanceof AgentFailedOver
            || $event instanceof AgentFailed
            || $event instanceof ToolApprovalRequested
            || $event instanceof ToolApprovalResolved;
    }

    /**
     * Adapt the given event to internal events.
     *
     * @param object $event SDK event.
     * @return list<object> Internal events.
     */
    public function adapt(object $event): array
    {
        return match (true) {
            $event instanceof AgentFailed => $this->failed($event),
            $event instanceof AgentFailedOver => [$this->failedOver($event)],
            $event instanceof ToolApprovalRequested => [$this->approvalRequested($event)],
            $event instanceof ToolApprovalResolved => [$this->approvalResolved($event)],
            $event instanceof AgentPrompted => $this->finished($event),
            $event instanceof PromptingAgent => $this->started($event),
            default => [],
        };
    }

    /**
     * Adapt the given agent failure.
     *
     * @param \Crustum\Ai\Event\AgentFailed $event Agent failure event.
     * @return list<object> Internal events.
     */
    private function failed(AgentFailed $event): array
    {
        $now = $this->now();
        $error = ThrowableData::fromThrowable($event->exception);
        $attributes = [
            'provider' => $event->prompt->provider->name(),
            'model' => $event->prompt->model,
        ];
        $conversationId = $this->promptConversationId($event->prompt);

        if ($conversationId !== null) {
            $attributes['conversation_id'] = $conversationId;
        }

        return [
            new SpanFinished($event->invocationId, $event->invocationId, $now, SpanStatus::Failed, error: $error, attributes: $attributes),
            new TraceFinished($event->invocationId, $now, TraceStatus::Failed, error: $error, attributes: $attributes),
        ];
    }

    /**
     * Adapt the given agent prompt start.
     *
     * @param \Crustum\Ai\Event\PromptingAgent $event Agent prompt event.
     * @return list<object> Internal events.
     */
    private function started(PromptingAgent $event): array
    {
        $now = $this->now();
        $agentClass = $event->prompt->agent::class;
        $provider = $this->providerName($event->prompt->provider);
        $attributes = [
            'operation' => 'agent.prompt',
            'agent_class' => $agentClass,
            'provider' => $provider,
            'model' => $event->prompt->model,
            'sdk_invocation_id' => $event->invocationId,
            'streaming' => $event instanceof StreamingAgent,
        ];
        $conversationId = $this->promptConversationId($event->prompt);

        if ($conversationId !== null) {
            $attributes['conversation_id'] = $conversationId;
        }

        return [
            new TraceStarted(
                traceId: $event->invocationId,
                spanId: $event->invocationId,
                name: $this->shortName($agentClass) . ' prompt',
                startedAt: $now,
                attributes: $attributes,
            ),
            new SpanStarted(
                traceId: $event->invocationId,
                spanId: $event->invocationId,
                parentSpanId: null,
                type: SpanType::Agent,
                name: $agentClass,
                startedAt: $now,
                request: [
                    'prompt' => $event->prompt->prompt,
                    'attachments_count' => $event->prompt->attachments->count(),
                ],
                attributes: $attributes,
            ),
        ];
    }

    /**
     * Adapt the given agent prompt completion.
     *
     * @param \Crustum\Ai\Event\AgentPrompted $event Agent prompted event.
     * @return list<object> Internal events.
     */
    private function finished(AgentPrompted $event): array
    {
        $now = $this->now();
        $streamError = $event->response instanceof StreamedAgentResponse
            ? $event->response->events
                ->filter(
                    fn(object $item): bool => $item instanceof StreamError
                        && $item->invocationId === $event->invocationId
                        && ! $item->recoverable,
                )
                ->first()
            : null;
        $error = $streamError instanceof StreamError
            ? new ThrowableData($streamError->type, $streamError->message)
            : null;
        $failed = $error instanceof ThrowableData;
        $attributes = [
            'provider' => $event->response->meta->provider,
            'model' => $event->response->meta->model,
            'streaming' => $event instanceof AgentStreamed,
        ];
        $conversationId = $event->response->conversationId
            ?? $this->promptConversationId($event->prompt);

        if ($conversationId !== null) {
            $attributes['conversation_id'] = $conversationId;
        }

        if ($event->response instanceof StreamedAgentResponse) {
            $invocationEvents = $event->response->events->filter(
                fn(object $item): bool => $item instanceof StreamEvent
                    && $item->invocationId === $event->invocationId,
            );
            $start = $invocationEvents
                ->filter(fn(object $item): bool => $item instanceof StreamStart)
                ->first();
            $first = $invocationEvents
                ->filter(fn(object $item): bool => $item instanceof TextDelta)
                ->first();
            $end = $invocationEvents
                ->filter(fn(object $item): bool => $item instanceof StreamEnd)
                ->last();

            if ($start instanceof StreamStart) {
                $attributes['request_started_at'] = Chronos::createFromTimestamp($start->timestamp)->toIso8601String();
                $attributes['first_token_at'] = $first instanceof TextDelta
                    ? Chronos::createFromTimestamp($first->timestamp)->toIso8601String()
                    : null;
                $attributes['time_to_first_token_ms'] = $first instanceof TextDelta
                    ? max(0, ($first->timestamp - $start->timestamp) * 1000)
                    : null;
                $attributes['response_completed_at'] = $end instanceof StreamEnd
                    ? Chronos::createFromTimestamp($end->timestamp)->toIso8601String()
                    : $now->toIso8601String();
            }
        }

        return [
            new SpanFinished(
                traceId: $event->invocationId,
                spanId: $event->invocationId,
                endedAt: $now,
                status: $failed ? SpanStatus::Failed : SpanStatus::Successful,
                response: [
                    'text' => $event->response->text,
                    'pending_approvals' => $event->response->pendingApprovals->count(),
                ],
                error: $error,
                attributes: $attributes,
            ),
            new TraceFinished(
                traceId: $event->invocationId,
                endedAt: $now,
                status: $failed ? TraceStatus::Failed : TraceStatus::Successful,
                error: $error,
                attributes: $attributes,
            ),
        ];
    }

    /**
     * Adapt the given agent failover.
     *
     * @param \Crustum\Ai\Event\AgentFailedOver $event Agent failover event.
     * @return \Crustum\AiObservability\Data\EventRecorded Recorded event.
     */
    private function failedOver(AgentFailedOver $event): EventRecorded
    {
        return new EventRecorded(
            traceId: $event->invocationId ?? null,
            spanId: $event->invocationId ?? null,
            eventType: 'provider_failed_over',
            occurredAt: $this->now(),
            payload: [
                'agent_class' => $event->agent::class,
                'provider' => $event->provider->name(),
                'model' => $event->model,
                'error' => ThrowableData::fromThrowable($event->exception),
            ],
        );
    }

    /**
     * Adapt the given approval request.
     *
     * @param \Crustum\Ai\Event\ToolApprovalRequested $event Approval request event.
     * @return \Crustum\AiObservability\Data\EventRecorded Recorded event.
     */
    private function approvalRequested(ToolApprovalRequested $event): EventRecorded
    {
        return new EventRecorded(
            traceId: $event->invocationId,
            spanId: $event->invocationId,
            eventType: 'approval_requested',
            occurredAt: $this->now(),
            payload: [
                'count' => $event->pendingApprovals->count(),
                'conversation_id' => $event->conversationId,
            ],
        );
    }

    /**
     * Adapt the given approval resolution.
     *
     * @param \Crustum\Ai\Event\ToolApprovalResolved $event Approval resolution event.
     * @return \Crustum\AiObservability\Data\EventRecorded Recorded event.
     */
    private function approvalResolved(ToolApprovalResolved $event): EventRecorded
    {
        return new EventRecorded(
            traceId: $event->invocationId,
            spanId: $event->invocationId,
            eventType: 'approval_resolved',
            occurredAt: $this->now(),
            payload: [
                'count' => $event->toolResults->count(),
                'conversation_id' => $event->conversationId,
            ],
        );
    }

    /**
     * Get the conversation identifier carried by the given prompt agent.
     *
     * New conversations have no id yet at prompt time (the store assigns it
     * after the run), so a continued conversation is the only start-time
     * source; the finished event backfills the rest from the response.
     *
     * @param \Crustum\Ai\Prompts\AgentPrompt $prompt Agent prompt.
     * @return string|null Conversation identifier, or null when absent.
     */
    private function promptConversationId(AgentPrompt $prompt): ?string
    {
        $agent = $prompt->agent;

        if (!$agent instanceof RemembersConversations) {
            return null;
        }

        $conversationId = $agent->currentConversation();

        return is_string($conversationId) && $conversationId !== '' ? $conversationId : null;
    }

    /**
     * Get the short class name.
     *
     * @param string $class Fully qualified class name.
     * @return string Short class name.
     */
    private function shortName(string $class): string
    {
        $position = strrpos($class, '\\');

        return $position === false ? $class : substr($class, $position + 1);
    }
}
