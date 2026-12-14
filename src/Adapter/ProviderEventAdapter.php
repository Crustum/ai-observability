<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Adapter;

use Crustum\Ai\Event\ProviderFailedOver;
use Crustum\AiObservability\Adapter\Trait\MapsAiDataTrait;
use Crustum\AiObservability\Data\EventRecorded;
use Crustum\AiObservability\Data\ThrowableData;
use Throwable;

/**
 * ProviderEventAdapter
 *
 * Maps provider failover events without inventing trace correlation.
 */
class ProviderEventAdapter implements AiSdkEventAdapter
{
    use MapsAiDataTrait;

    /**
     * Check whether the given event is supported.
     *
     * @param object $event SDK event.
     * @return bool True when the event can be adapted.
     */
    public function supports(object $event): bool
    {
        return $event instanceof ProviderFailedOver;
    }

    /**
     * Adapt the given event to internal events.
     *
     * @param object $event SDK event.
     * @return list<object> Internal events.
     */
    public function adapt(object $event): array
    {
        if (! $event instanceof ProviderFailedOver) {
            return [];
        }

        $exception = $event->getData('exception');

        return [
            new EventRecorded(
                traceId: null,
                spanId: null,
                eventType: 'provider_failed_over',
                occurredAt: $this->now(),
                payload: [
                    'from' => $event->getData('from'),
                    'to' => $event->getData('to'),
                    'error' => $exception instanceof Throwable
                        ? ThrowableData::fromThrowable($exception)
                        : null,
                ],
            ),
        ];
    }
}
