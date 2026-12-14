<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Contracts;

/**
 * Records observability events.
 */
interface Recorder
{
    /**
     * Record the given event.
     *
     * @param object $event Recorded event.
     * @return void
     */
    public function record(object $event): void;
}
