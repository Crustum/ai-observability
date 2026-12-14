<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Context;

use Closure;
use Crustum\AiObservability\Contracts\Redactor;
use Crustum\AiObservability\Support\PayloadLimiter;
use Throwable;

/**
 * TraceContext
 *
 * Tracks the current trace, span stack, and attributes with scoped overrides.
 */
class TraceContext
{
    /**
     * Queue payload key for the propagated context snapshot.
     *
     * Kept free of dots on purpose: `Cake\Queue\Job\Message::getArgument()`
     * resolves keys through `Hash::get()`, where dots are path separators.
     *
     * @var string
     */
    public const CONTEXT_KEY = 'ai_observability_trace_context';

    /**
     * @var string|null
     */
    private ?string $currentTraceId = null;

    /**
     * @var list<string>
     */
    private array $spanStack = [];

    /**
     * @var array<string, mixed>
     */
    private array $attributes = [];

    /**
     * @var list<array{
     *     trace_id: string|null,
     *     span_stack: list<string>,
     *     attributes: array<string, mixed>
     * }>
     */
    private array $traceStack = [];

    /**
     * @var array<string, mixed>
     */
    private array $propagatedSnapshot = [];

    /**
     * Constructor
     *
     * @param \Crustum\AiObservability\Contracts\Redactor $redactor Attribute redactor.
     * @param \Crustum\AiObservability\Support\PayloadLimiter $limiter Attribute payload limiter.
     */
    public function __construct(
        private readonly Redactor $redactor,
        private readonly PayloadLimiter $limiter,
    ) {
    }

    /**
     * Start tracking the given trace with the given root span.
     *
     * @param string $traceId Trace identifier.
     * @param string $rootSpanId Root span identifier.
     * @return void
     */
    public function start(string $traceId, string $rootSpanId): void
    {
        if (
            $this->currentTraceId !== $traceId
            && (
                $this->currentTraceId !== null
                || $this->spanStack !== []
                || $this->attributes !== []
            )
        ) {
            $this->traceStack[] = $this->currentSnapshot();
        }

        $this->currentTraceId = $traceId;
        $this->spanStack = [$rootSpanId];
        $this->syncPropagatedContext();
    }

    /**
     * Get the current trace identifier.
     *
     * @return string|null Current trace identifier.
     */
    public function currentTraceId(): ?string
    {
        return $this->currentTraceId;
    }

    /**
     * Get the current span identifier.
     *
     * @return string|null Current span identifier.
     */
    public function currentSpanId(): ?string
    {
        return $this->spanStack === [] ? null : $this->spanStack[array_key_last($this->spanStack)];
    }

    /**
     * Enter the given span.
     *
     * @param string $spanId Span identifier.
     * @return void
     */
    public function enterSpan(string $spanId): void
    {
        if (! in_array($spanId, $this->spanStack, true)) {
            $this->spanStack[] = $spanId;
            $this->syncPropagatedContext();
        }
    }

    /**
     * Leave the given span.
     *
     * @param string $spanId Span identifier.
     * @return void
     */
    public function leaveSpan(string $spanId): void
    {
        $position = array_search($spanId, $this->spanStack, true);

        if ($position !== false) {
            array_splice($this->spanStack, $position, 1);
            $this->syncPropagatedContext();
        }
    }

    /**
     * Tag the current context with the given key and value.
     *
     * @param string $key Attribute key.
     * @param mixed $value Attribute value.
     * @return void
     */
    public function tag(string $key, mixed $value): void
    {
        $this->attributes[$key] = $value;
        $this->syncPropagatedContext();
    }

    /**
     * Get the current attributes.
     *
     * @return array<string, mixed> Current attributes.
     */
    public function attributes(): array
    {
        return $this->attributes;
    }

    /**
     * Snapshot the full context including the trace stack.
     *
     * @return array{
     *     trace_id: string|null,
     *     span_stack: list<string>,
     *     attributes: array<string, mixed>,
     *     trace_stack: list<array{
     *         trace_id: string|null,
     *         span_stack: list<string>,
     *         attributes: array<string, mixed>
     *     }>
     * } Full context snapshot.
     */
    public function snapshot(): array
    {
        return [
            ...$this->currentSnapshot(),
            'trace_stack' => $this->traceStack,
        ];
    }

    /**
     * Restore the context from the given snapshot.
     *
     * @param array<string, mixed> $snapshot Context snapshot.
     * @return void
     */
    public function restore(array $snapshot): void
    {
        $traceId = $snapshot['trace_id'] ?? null;
        $spanStack = $snapshot['span_stack'] ?? [];
        $attributes = $snapshot['attributes'] ?? [];
        $traceStack = $snapshot['trace_stack'] ?? [];

        $this->currentTraceId = is_string($traceId) ? $traceId : null;
        $this->spanStack = is_array($spanStack)
            ? array_values(array_filter($spanStack, is_string(...)))
            : [];
        $this->attributes = is_array($attributes) ? $attributes : [];
        $this->traceStack = $this->normalizeTraceStack($traceStack);
        $this->syncPropagatedContext();
    }

    /**
     * Run the given callback with the given attributes applied.
     *
     * @template TReturn
     * @param array<string, mixed> $attributes Scoped attributes.
     * @param callable(): TReturn $callback Scoped callback.
     * @return TReturn Callback result.
     */
    public function scope(array $attributes, callable $callback): mixed
    {
        $before = $this->snapshot();

        foreach ($attributes as $key => $value) {
            $this->tag($key, $value);
        }

        try {
            return $callback();
        } finally {
            $this->restore($before);
        }
    }

    /**
     * Clear the context for the given trace, or the whole context.
     *
     * @param string|null $traceId Trace identifier, or null to clear everything.
     * @return void
     */
    public function clear(?string $traceId = null): void
    {
        if ($traceId !== null && $this->currentTraceId !== $traceId) {
            return;
        }

        if ($traceId !== null && $this->traceStack !== []) {
            $parent = array_pop($this->traceStack);
            $this->currentTraceId = $parent['trace_id'];
            $this->spanStack = $parent['span_stack'];
            $this->attributes = $parent['attributes'];
            $this->syncPropagatedContext();

            return;
        }

        $this->currentTraceId = null;
        $this->spanStack = [];
        $this->attributes = [];
        $this->traceStack = [];
        $this->syncPropagatedContext();
    }

    /**
     * Get the last queue-safe propagated snapshot.
     *
     * @return array<string, mixed> Propagated snapshot.
     */
    public function propagatedSnapshot(): array
    {
        return $this->propagatedSnapshot;
    }

    /**
     * Snapshot the current trace without the trace stack.
     *
     * @return array{
     *     trace_id: string|null,
     *     span_stack: list<string>,
     *     attributes: array<string, mixed>
     * } Current trace snapshot.
     */
    private function currentSnapshot(): array
    {
        return [
            'trace_id' => $this->currentTraceId,
            'span_stack' => $this->spanStack,
            'attributes' => $this->attributes,
        ];
    }

    /**
     * Normalize the given raw trace stack.
     *
     * @param mixed $traceStack Raw trace stack.
     * @return list<array{
     *     trace_id: string|null,
     *     span_stack: list<string>,
     *     attributes: array<string, mixed>
     * }> Normalized trace stack.
     */
    private function normalizeTraceStack(mixed $traceStack): array
    {
        if (! is_array($traceStack)) {
            return [];
        }

        $normalized = [];

        foreach ($traceStack as $snapshot) {
            if (! is_array($snapshot)) {
                continue;
            }

            $traceId = $snapshot['trace_id'] ?? null;
            $spanStack = $snapshot['span_stack'] ?? [];
            $attributes = $snapshot['attributes'] ?? [];

            $normalized[] = [
                'trace_id' => is_string($traceId) ? $traceId : null,
                'span_stack' => is_array($spanStack)
                    ? array_values(array_filter($spanStack, is_string(...)))
                    : [],
                'attributes' => is_array($attributes) ? $attributes : [],
            ];
        }

        return $normalized;
    }

    /**
     * Refresh the queue-safe propagated snapshot.
     *
     * @return void
     */
    private function syncPropagatedContext(): void
    {
        if (
            $this->currentTraceId === null
            && $this->spanStack === []
            && $this->attributes === []
        ) {
            $this->propagatedSnapshot = [];

            return;
        }

        $this->propagatedSnapshot = $this->queueSafeSnapshot();
    }

    /**
     * Build a redacted, size-limited, queue-safe snapshot.
     *
     * @return array<string, mixed> Queue-safe snapshot.
     */
    private function queueSafeSnapshot(): array
    {
        $snapshot = $this->snapshot();

        try {
            if ($this->containsUnserializableValue($snapshot)) {
                return $this->correlationOnlySnapshot($snapshot);
            }

            $encoded = json_encode(
                $snapshot,
                JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE,
            );
            $normalized = json_decode($encoded, true, flags: JSON_THROW_ON_ERROR);

            if (! is_array($normalized)) {
                return $this->correlationOnlySnapshot($snapshot);
            }

            $redacted = $this->redactor->redact($normalized);

            if (! is_array($redacted)) {
                return $this->correlationOnlySnapshot($snapshot);
            }

            $attributes = $redacted['attributes'] ?? [];
            $redacted['attributes'] = is_array($attributes)
                ? $this->limiter->limit($attributes)
                : [];
            $redacted['trace_stack'] = [];

            return $redacted;
        } catch (Throwable) {
            return $this->correlationOnlySnapshot($snapshot);
        }
    }

    /**
     * Check whether the given value contains closures or resources.
     *
     * @param mixed $value Value to check.
     * @return bool True when unserializable values are present.
     */
    private function containsUnserializableValue(mixed $value): bool
    {
        if ($value instanceof Closure || is_resource($value)) {
            return true;
        }

        if (! is_array($value)) {
            return false;
        }

        return array_any($value, fn($item): bool => $this->containsUnserializableValue($item));
    }

    /**
     * Keep correlation usable when an application attaches a value that cannot
     * be serialized into the queued context.
     *
     * @param array<string, mixed> $snapshot Full snapshot.
     * @return array<string, mixed> Correlation-only snapshot.
     */
    private function correlationOnlySnapshot(array $snapshot): array
    {
        return [
            'trace_id' => $snapshot['trace_id'] ?? null,
            'span_stack' => $snapshot['span_stack'] ?? [],
            'attributes' => [],
            'trace_stack' => [],
        ];
    }
}
