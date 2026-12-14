<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Adapter;

/**
 * AiSdkEventAdapter
 *
 * Maps Cake AI SDK events to internal recording events.
 */
interface AiSdkEventAdapter
{
    /**
     * Check whether the given event is supported.
     *
     * @param object $event SDK event.
     * @return bool True when the event can be adapted.
     */
    public function supports(object $event): bool;

    /**
     * Adapt the given event to internal events.
     *
     * @param object $event SDK event.
     * @return list<object> Internal events.
     */
    public function adapt(object $event): array;
}
