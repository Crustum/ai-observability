<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Data;

use Cake\Chronos\Chronos;

/**
 * TraceStarted
 *
 * A trace was started.
 */
final readonly class TraceStarted
{
    /**
     * Constructor
     *
     * @param string $traceId Trace identifier.
     * @param string $spanId Root span identifier.
     * @param string $name Trace name.
     * @param \Cake\Chronos\Chronos $startedAt Start timestamp.
     * @param array<string, mixed> $attributes Trace attributes.
     * @param array<string, mixed> $context Trace context snapshot.
     */
    public function __construct(
        public string $traceId,
        public string $spanId,
        public string $name,
        public Chronos $startedAt,
        public array $attributes = [],
        public array $context = [],
    ) {
    }
}
