<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Data;

use Cake\Chronos\Chronos;
use Crustum\AiObservability\Enum\SpanStatus;

/**
 * SpanFinished
 *
 * A span was finished.
 */
final readonly class SpanFinished
{
    /**
     * Constructor
     *
     * @param string $traceId Trace identifier.
     * @param string $spanId Span identifier.
     * @param \Cake\Chronos\Chronos $endedAt End timestamp.
     * @param \Crustum\AiObservability\Enum\SpanStatus $status Final status.
     * @param array<string, mixed> $response Response payload.
     * @param \Crustum\AiObservability\Data\TokenUsage|null $usage Token usage.
     * @param \Crustum\AiObservability\Data\ThrowableData|null $error Failure data.
     * @param array<string, mixed> $attributes Span attributes.
     */
    public function __construct(
        public string $traceId,
        public string $spanId,
        public Chronos $endedAt,
        public SpanStatus $status,
        public array $response = [],
        public ?TokenUsage $usage = null,
        public ?ThrowableData $error = null,
        public array $attributes = [],
    ) {
    }
}
