<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Model\Entity;

use Cake\ORM\Entity;

/**
 * ObservatoryEvent
 *
 * A stored standalone observability event.
 *
 * @property string|null $id Record identifier.
 * @property string|null $trace_id Trace identifier.
 * @property string|null $span_id Span identifier.
 * @property string|null $event_type Event type name.
 * @property \Cake\Chronos\Chronos|null $occurred_at Occurrence timestamp.
 * @property array<string, mixed>|null $payload Event payload.
 * @property \Cake\Chronos\Chronos|null $created_at Creation timestamp.
 */
class ObservatoryEvent extends Entity
{
    /**
     * @var array<string, bool>
     */
    protected array $_accessible = [
        'trace_id' => true,
        'span_id' => true,
        'event_type' => true,
        'occurred_at' => true,
        'payload' => true,
        'created_at' => true,
    ];
}
