<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Adapter;

use InvalidArgumentException;

/**
 * AiSdkEventAdapterRegistry
 *
 * Resolves the adapters supporting an SDK event and maps it to internal events.
 */
class AiSdkEventAdapterRegistry
{
    /**
     * @var list<\Crustum\AiObservability\Adapter\AiSdkEventAdapter>
     */
    private array $adapters;

    /**
     * @var array<string, list<\Crustum\AiObservability\Adapter\AiSdkEventAdapter>>
     */
    private array $matches = [];

    /**
     * Constructor
     *
     * @param list<class-string<\Crustum\AiObservability\Adapter\AiSdkEventAdapter>|\Crustum\AiObservability\Adapter\AiSdkEventAdapter> $adapters Adapter classes or instances.
     */
    public function __construct(array $adapters = [])
    {
        $this->adapters = array_map(
            $this->resolve(...),
            $adapters,
        );
    }

    /**
     * Create a registry with the default adapter set.
     *
     * @return self Registry with default adapters.
     */
    public static function default(): self
    {
        return new self(self::defaultAdapters());
    }

    /**
     * Get the default adapter classes.
     *
     * @return list<class-string<\Crustum\AiObservability\Adapter\AiSdkEventAdapter>> Default adapter classes.
     */
    public static function defaultAdapters(): array
    {
        return [
            AgentEventAdapter::class,
            ProviderEventAdapter::class,
            ModelEventAdapter::class,
            StepEventAdapter::class,
            ToolEventAdapter::class,
            EmbeddingEventAdapter::class,
            ImageEventAdapter::class,
            AudioEventAdapter::class,
            TranscriptionEventAdapter::class,
            RerankEventAdapter::class,
            ClassificationEventAdapter::class,
            VectorStoreEventAdapter::class,
        ];
    }

    /**
     * Register the given adapter.
     *
     * @param \Crustum\AiObservability\Adapter\AiSdkEventAdapter|class-string<\Crustum\AiObservability\Adapter\AiSdkEventAdapter> $adapter Adapter class or instance.
     * @return void
     */
    public function register(string|AiSdkEventAdapter $adapter): void
    {
        $instance = $this->resolve($adapter);

        foreach ($this->adapters as $existing) {
            if ($existing::class === $instance::class) {
                return;
            }
        }

        $this->adapters[] = $instance;
        $this->matches = [];
    }

    /**
     * Adapt the given event to internal events.
     *
     * @param object $event SDK event.
     * @return list<object> Internal events.
     */
    public function adapt(object $event): array
    {
        $eventClass = $event::class;

        if (isset($this->matches[$eventClass])) {
            $adapted = [];

            foreach ($this->matches[$eventClass] as $adapter) {
                array_push($adapted, ...$adapter->adapt($event));
            }

            return $adapted;
        }

        $this->matches[$eventClass] = [];
        $adapted = [];

        foreach ($this->adapters as $adapter) {
            if ($adapter->supports($event)) {
                $this->matches[$eventClass][] = $adapter;
                array_push($adapted, ...$adapter->adapt($event));
            }
        }

        return $adapted;
    }

    /**
     * Get the registered adapter classes.
     *
     * @return list<class-string<\Crustum\AiObservability\Adapter\AiSdkEventAdapter>> Adapter classes.
     */
    public function adapters(): array
    {
        return array_map(
            fn(AiSdkEventAdapter $adapter): string => $adapter::class,
            $this->adapters,
        );
    }

    /**
     * Resolve the given adapter class or instance.
     *
     * @param \Crustum\AiObservability\Adapter\AiSdkEventAdapter|string $adapter Adapter class name or instance.
     * @return \Crustum\AiObservability\Adapter\AiSdkEventAdapter Adapter instance.
     */
    private function resolve(string|AiSdkEventAdapter $adapter): AiSdkEventAdapter
    {
        if (is_string($adapter)) {
            if (! is_a($adapter, AiSdkEventAdapter::class, true)) {
                throw new InvalidArgumentException(
                    sprintf('%s must implement %s.', $adapter, AiSdkEventAdapter::class),
                );
            }

            return new $adapter();
        }

        return $adapter;
    }
}
