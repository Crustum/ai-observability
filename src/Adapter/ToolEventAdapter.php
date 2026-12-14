<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Adapter;

use Crustum\Ai\Event\InvokingTool;
use Crustum\Ai\Event\ToolFailed;
use Crustum\Ai\Event\ToolInvoked;
use Crustum\Ai\Tools\McpServerTool;
use Crustum\Ai\Tools\McpTool;
use Crustum\Ai\Tools\ToolNameResolver;
use Crustum\AiObservability\Adapter\Trait\MapsAiDataTrait;
use Crustum\AiObservability\Data\SpanFinished;
use Crustum\AiObservability\Data\SpanStarted;
use Crustum\AiObservability\Data\ThrowableData;
use Crustum\AiObservability\Enum\SpanStatus;
use Crustum\AiObservability\Enum\SpanType;

/**
 * ToolEventAdapter
 *
 * Maps tool invocation events to tool spans.
 */
class ToolEventAdapter implements AiSdkEventAdapter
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
        return $event instanceof InvokingTool || $event instanceof ToolInvoked || $event instanceof ToolFailed;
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
            $event instanceof ToolFailed => [new SpanFinished(
                $event->invocationId,
                $event->toolInvocationId,
                $this->now(),
                SpanStatus::Failed,
                error: ThrowableData::fromThrowable($event->exception),
                attributes: ['tool_name' => ToolNameResolver::resolve($event->tool), 'sdk_duration_ms' => $event->time],
            )],
            $event instanceof ToolInvoked => [$this->finished($event)],
            $event instanceof InvokingTool => [$this->started($event)],
            default => [],
        };
    }

    /**
     * Adapt the given tool start.
     *
     * @param \Crustum\Ai\Event\InvokingTool $event Tool invocation event.
     * @return \Crustum\AiObservability\Data\SpanStarted Started span.
     */
    private function started(InvokingTool $event): SpanStarted
    {
        return new SpanStarted(
            traceId: $event->invocationId,
            spanId: $event->toolInvocationId,
            parentSpanId: $event->invocationId,
            type: $this->type($event->tool),
            name: ToolNameResolver::resolve($event->tool),
            startedAt: $this->now(),
            request: ['arguments' => $event->arguments],
            attributes: ['agent_class' => $event->agent::class],
        );
    }

    /**
     * Adapt the given tool completion.
     *
     * @param \Crustum\Ai\Event\ToolInvoked $event Tool invoked event.
     * @return \Crustum\AiObservability\Data\SpanFinished Finished span.
     */
    private function finished(ToolInvoked $event): SpanFinished
    {
        return new SpanFinished(
            traceId: $event->invocationId,
            spanId: $event->toolInvocationId,
            endedAt: $this->now(),
            status: SpanStatus::Successful,
            response: ['result' => $event->result],
            attributes: [
                'tool_name' => ToolNameResolver::resolve($event->tool),
                'agent_class' => $event->agent::class,
                ...isset($event->time) ? ['sdk_duration_ms' => $event->time] : [],
            ],
        );
    }

    /**
     * Resolve the span type for the given tool.
     *
     * @param object $tool Tool instance.
     * @return \Crustum\AiObservability\Enum\SpanType Span type.
     */
    private function type(object $tool): SpanType
    {
        return $tool instanceof McpTool || $tool instanceof McpServerTool
            ? SpanType::Mcp
            : SpanType::Tool;
    }
}
