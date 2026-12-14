<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Recording;

use Cake\Chronos\Chronos;
use Crustum\AiObservability\Data\EventRecorded;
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
 * InternalEventSerializer
 *
 * Serializes internal events for queued persistence.
 */
final class InternalEventSerializer
{
    /**
     * Serialize the given event to a plain payload.
     *
     * @param object $event Internal event.
     * @return array<string, mixed>|null Serialized payload, or null when unknown.
     */
    public function serialize(object $event): ?array
    {
        $payload = match (true) {
            $event instanceof TraceStarted => [
                'type' => 'trace_started',
                'trace_id' => $event->traceId,
                'span_id' => $event->spanId,
                'name' => $event->name,
                'started_at' => $event->startedAt->format('Y-m-d\TH:i:s.uP'),
                'attributes' => $event->attributes,
                'context' => $event->context,
            ],
            $event instanceof TraceFinished => [
                'type' => 'trace_finished',
                'trace_id' => $event->traceId,
                'ended_at' => $event->endedAt->format('Y-m-d\TH:i:s.uP'),
                'status' => $event->status->value,
                'error' => $this->serializeError($event->error),
                'attributes' => $event->attributes,
            ],
            $event instanceof SpanStarted => [
                'type' => 'span_started',
                'trace_id' => $event->traceId,
                'span_id' => $event->spanId,
                'parent_span_id' => $event->parentSpanId,
                'span_type' => $event->type->value,
                'name' => $event->name,
                'started_at' => $event->startedAt->format('Y-m-d\TH:i:s.uP'),
                'request' => $event->request,
                'attributes' => $event->attributes,
            ],
            $event instanceof SpanFinished => [
                'type' => 'span_finished',
                'trace_id' => $event->traceId,
                'span_id' => $event->spanId,
                'ended_at' => $event->endedAt->format('Y-m-d\TH:i:s.uP'),
                'status' => $event->status->value,
                'response' => $event->response,
                'usage' => $this->serializeUsage($event->usage),
                'error' => $this->serializeError($event->error),
                'attributes' => $event->attributes,
            ],
            $event instanceof EventRecorded => [
                'type' => 'event_recorded',
                'trace_id' => $event->traceId,
                'span_id' => $event->spanId,
                'event_type' => $event->eventType,
                'occurred_at' => $event->occurredAt->format('Y-m-d\TH:i:s.uP'),
                'payload' => $event->payload,
            ],
            default => null,
        };

        if ($payload === null) {
            return null;
        }

        $normalized = json_decode(
            json_encode($payload, JSON_THROW_ON_ERROR),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        return is_array($normalized) ? $normalized : null;
    }

    /**
     * Unserialize the given payload to an internal event.
     *
     * @param array<string, mixed> $payload Serialized payload.
     * @return object|null Internal event, or null when unknown.
     */
    public function unserialize(array $payload): ?object
    {
        return match ($this->string($payload, 'type')) {
            'trace_started' => new TraceStarted(
                $this->string($payload, 'trace_id'),
                $this->string($payload, 'span_id'),
                $this->string($payload, 'name'),
                $this->date($payload, 'started_at'),
                $this->array($payload, 'attributes'),
                $this->array($payload, 'context'),
            ),
            'trace_finished' => new TraceFinished(
                $this->string($payload, 'trace_id'),
                $this->date($payload, 'ended_at'),
                TraceStatus::from($this->string($payload, 'status')),
                $this->error($payload['error'] ?? null),
                $this->array($payload, 'attributes'),
            ),
            'span_started' => new SpanStarted(
                $this->string($payload, 'trace_id'),
                $this->string($payload, 'span_id'),
                $this->nullableString($payload['parent_span_id'] ?? null),
                SpanType::from($this->string($payload, 'span_type')),
                $this->string($payload, 'name'),
                $this->date($payload, 'started_at'),
                $this->array($payload, 'request'),
                $this->array($payload, 'attributes'),
            ),
            'span_finished' => new SpanFinished(
                $this->string($payload, 'trace_id'),
                $this->string($payload, 'span_id'),
                $this->date($payload, 'ended_at'),
                SpanStatus::from($this->string($payload, 'status')),
                $this->array($payload, 'response'),
                $this->usage($payload['usage'] ?? null),
                $this->error($payload['error'] ?? null),
                $this->array($payload, 'attributes'),
            ),
            'event_recorded' => new EventRecorded(
                $this->nullableString($payload['trace_id'] ?? null),
                $this->nullableString($payload['span_id'] ?? null),
                $this->string($payload, 'event_type'),
                $this->date($payload, 'occurred_at'),
                $this->array($payload, 'payload'),
            ),
            default => null,
        };
    }

    /**
     * Serialize the given usage.
     *
     * @param \Crustum\AiObservability\Data\TokenUsage|null $usage Token usage.
     * @return array<string, bool|int|null>|null Serialized usage.
     */
    private function serializeUsage(?TokenUsage $usage): ?array
    {
        return $usage instanceof TokenUsage ? [
            'input' => $usage->input,
            'output' => $usage->output,
            'cached_input' => $usage->cachedInput,
            'cache_write_input' => $usage->cacheWriteInput,
            'reasoning' => $usage->reasoning,
            'total' => $usage->total,
            'input_includes_cached' => $usage->inputIncludesCached,
            'output_applicable' => $usage->outputApplicable,
        ] : null;
    }

    /**
     * Serialize the given failure data.
     *
     * @param \Crustum\AiObservability\Data\ThrowableData|null $error Failure data.
     * @return array<string, string|null>|null Serialized failure data.
     */
    private function serializeError(?ThrowableData $error): ?array
    {
        return $error instanceof ThrowableData ? [
            'type' => $error->type,
            'message' => $error->message,
            'stack' => $error->stack,
        ] : null;
    }

    /**
     * Unserialize the given usage payload.
     *
     * @param mixed $usage Usage payload.
     * @return \Crustum\AiObservability\Data\TokenUsage|null Token usage.
     */
    private function usage(mixed $usage): ?TokenUsage
    {
        if (! is_array($usage)) {
            return null;
        }

        return new TokenUsage(
            input: $this->nullableInt($usage['input'] ?? null),
            output: $this->nullableInt($usage['output'] ?? null),
            cachedInput: $this->nullableInt($usage['cached_input'] ?? null),
            reasoning: $this->nullableInt($usage['reasoning'] ?? null),
            total: $this->nullableInt($usage['total'] ?? null),
            cacheWriteInput: $this->nullableInt($usage['cache_write_input'] ?? null),
            inputIncludesCached: is_bool($usage['input_includes_cached'] ?? null)
                ? $usage['input_includes_cached']
                : true,
            outputApplicable: is_bool($usage['output_applicable'] ?? null)
                ? $usage['output_applicable']
                : true,
        );
    }

    /**
     * Unserialize the given failure payload.
     *
     * @param mixed $error Failure payload.
     * @return \Crustum\AiObservability\Data\ThrowableData|null Failure data.
     */
    private function error(mixed $error): ?ThrowableData
    {
        if (! is_array($error)) {
            return null;
        }

        return new ThrowableData(
            $this->string($error, 'type'),
            $this->string($error, 'message'),
            $this->nullableString($error['stack'] ?? null),
        );
    }

    /**
     * Read a string value from the given payload.
     *
     * @param array<string, mixed> $payload Serialized payload.
     * @param string $key Payload key.
     * @return string String value, or empty string when missing.
     */
    private function string(array $payload, string $key): string
    {
        $value = $payload[$key] ?? null;

        return is_string($value) ? $value : '';
    }

    /**
     * Cast the given value to a nullable string.
     *
     * @param mixed $value Raw value.
     * @return string|null String value, or null when not a string.
     */
    private function nullableString(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    /**
     * Cast the given value to a nullable integer.
     *
     * @param mixed $value Raw value.
     * @return int|null Integer value, or null when not an integer.
     */
    private function nullableInt(mixed $value): ?int
    {
        return is_int($value) ? $value : null;
    }

    /**
     * Parse a timestamp from the given payload.
     *
     * @param array<string, mixed> $payload Serialized payload.
     * @param string $key Payload key.
     * @return \Cake\Chronos\Chronos Parsed timestamp.
     */
    private function date(array $payload, string $key): Chronos
    {
        return Chronos::parse($this->string($payload, $key));
    }

    /**
     * Read an array value from the given payload.
     *
     * @param array<string, mixed> $payload Serialized payload.
     * @param string $key Payload key.
     * @return array<string, mixed> Array value, or empty array when missing.
     */
    private function array(array $payload, string $key): array
    {
        $value = $payload[$key] ?? null;

        return is_array($value) ? $value : [];
    }
}
