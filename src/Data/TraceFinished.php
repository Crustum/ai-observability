<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Data;

use Cake\Chronos\Chronos;
use Crustum\AiObservability\Enum\TraceStatus;

/**
 * TraceFinished
 *
 * A trace was finished.
 */
final readonly class TraceFinished
{
    /**
     * Constructor
     *
     * @param string $traceId Trace identifier.
     * @param \Cake\Chronos\Chronos $endedAt End timestamp.
     * @param \Crustum\AiObservability\Enum\TraceStatus $status Final status.
     * @param \Crustum\AiObservability\Data\ThrowableData|null $error Failure data.
     * @param array<string, mixed> $attributes Trace attributes.
     */
    public function __construct(
        public string $traceId,
        public Chronos $endedAt,
        public TraceStatus $status,
        public ?ThrowableData $error = null,
        public array $attributes = [],
    ) {
    }
}
