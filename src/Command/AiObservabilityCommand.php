<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Command;

use Cake\Command\Command;
use Crustum\AiObservability\Contracts\TraceRepository;
use Crustum\AiObservability\Repositories\DatabaseTraceRepository;

/**
 * Observatory commands share one wiring point.
 *
 * Actions compose the trace repository here from the table locator.
 */
abstract class AiObservabilityCommand extends Command
{
    /**
     * Trace maintenance over the observability tables.
     *
     * @return \Crustum\AiObservability\Contracts\TraceRepository Trace repository.
     */
    protected function repository(): TraceRepository
    {
        $locator = $this->getTableLocator();
        $traces = $locator->get('Crustum/AiObservability.Traces');
        $spans = $locator->get('Crustum/AiObservability.Spans');
        $events = $locator->get('Crustum/AiObservability.ObservatoryEvents');

        return new DatabaseTraceRepository($traces, $spans, $events);
    }
}
