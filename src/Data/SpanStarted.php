<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Data;

use Cake\Chronos\Chronos;
use Crustum\AiObservability\Enum\SpanType;

/**
 * SpanStarted
 *
 * A span was started.
 */
final readonly class SpanStarted
{
    /**
     * Constructor
     *
     * @param string $traceId Trace identifier.
     * @param string $spanId Span identifier.
     * @param string|null $parentSpanId Parent span identifier.
     * @param \Crustum\AiObservability\Enum\SpanType $type Span operation type.
     * @param string $name Span name.
     * @param \Cake\Chronos\Chronos $startedAt Start timestamp.
     * @param array<string, mixed> $request Request payload.
     * @param array<string, mixed> $attributes Span attributes.
     */
    public function __construct(
        public string $traceId,
        public string $spanId,
        public ?string $parentSpanId,
        public SpanType $type,
        public string $name,
        public Chronos $startedAt,
        public array $request = [],
        public array $attributes = [],
    ) {
    }
}
