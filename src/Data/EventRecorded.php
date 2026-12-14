<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Data;

use Cake\Chronos\Chronos;

/**
 * EventRecorded
 *
 * A standalone observability event was recorded.
 */
final readonly class EventRecorded
{
    /**
     * Constructor
     *
     * @param string|null $traceId Trace identifier.
     * @param string|null $spanId Span identifier.
     * @param string $eventType Event type name.
     * @param \Cake\Chronos\Chronos $occurredAt Occurrence timestamp.
     * @param array<string, mixed> $payload Event payload.
     */
    public function __construct(
        public ?string $traceId,
        public ?string $spanId,
        public string $eventType,
        public Chronos $occurredAt,
        public array $payload = [],
    ) {
    }
}
