<?php
declare(strict_types=1);

namespace Crustum\AiObservability;

use Cake\Console\CommandCollection;
use Cake\Core\BasePlugin;
use Cake\Core\Configure;
use Cake\Core\ContainerInterface;
use Cake\Core\PluginApplicationInterface;
use Cake\Event\EventManager;
use Cake\Http\MiddlewareQueue;
use Cake\Routing\RouteBuilder;
use Crustum\AiObservability\Adapter\AiSdkEventAdapterRegistry;
use Crustum\AiObservability\Command\ClearCommand;
use Crustum\AiObservability\Command\PruneCommand;
use Crustum\AiObservability\Command\RecoverStaleCommand;
use Crustum\AiObservability\Command\StatusCommand;
use Crustum\AiObservability\Context\TraceContext;
use Crustum\AiObservability\Event\CaptureAiSdkEventListener;
use Crustum\AiObservability\Job\PersistRecordedEventsJob;
use Crustum\AiObservability\Pricing\ConfigCostCalculator;
use Crustum\AiObservability\Recording\DatabaseRecorder;
use Crustum\AiObservability\Recording\InternalEventSerializer;
use Crustum\AiObservability\Recording\PersistenceRecorder;
use Crustum\AiObservability\Recording\RecordingPipeline;
use Crustum\AiObservability\Redaction\DefaultRedactor;
use Crustum\AiObservability\Redaction\RedactionManager;
use Crustum\AiObservability\Sampling\ConfigSampler;
use Crustum\AiObservability\Sampling\SamplingRecorder;
use Crustum\AiObservability\Service\AiObservabilityService;
use Crustum\AiObservability\Support\PayloadLimiter;
use Crustum\Queue\Event\JobDataMutators;
use Override;

/**
 * Plugin for Crustum/AiObservability
 */
class AiObservabilityPlugin extends BasePlugin
{
    /**
     * Shared trace context for the recording pipeline, the injected service,
     * and queue context propagation.
     *
     * @var \Crustum\AiObservability\Context\TraceContext|null
     */
    private ?TraceContext $traceContext = null;

    /**
     * @inheritDoc
     */
    #[Override]
    public function bootstrap(PluginApplicationInterface $app): void
    {
        parent::bootstrap($app);

        if (!Configure::check('AiObservability')) {
            if (file_exists(CONFIG . 'ai_observability.php')) {
                Configure::load('ai_observability', 'default');
            } elseif (file_exists($this->getConfigPath() . 'ai_observability.php')) {
                Configure::load('Crustum/AiObservability.ai_observability', 'default', false);
            }
        }

        $this->registerQueueContextMutator();

        if ((bool)Configure::read('AiObservability.enabled', false)) {
            EventManager::instance()->on($this->captureListener());
        }
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function routes(RouteBuilder $routes): void
    {
        parent::routes($routes);
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        return $middlewareQueue;
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function console(CommandCollection $commands): CommandCollection
    {
        return $commands
            ->add('ai observability prune', PruneCommand::class)
            ->add('ai observability clear', ClearCommand::class)
            ->add('ai observability recover-stale', RecoverStaleCommand::class)
            ->add('ai observability status', StatusCommand::class);
    }

    /**
     * @inheritDoc
     */
    #[Override]
    public function services(ContainerInterface $container): void
    {
        $container->addShared(
            AiSdkEventAdapterRegistry::class,
            fn(): AiSdkEventAdapterRegistry => AiSdkEventAdapterRegistry::default(),
        );
        $container->addShared(
            TraceContext::class,
            fn(): TraceContext => $this->traceContext(),
        );
        $container->addShared(
            AiObservabilityService::class,
            fn(): AiObservabilityService => new AiObservabilityService(
                AiSdkEventAdapterRegistry::default(),
                $this->redaction(),
                $this->traceContext(),
            ),
        );
    }

    /**
     * Build the SDK event listener with the configured recording pipeline.
     *
     * @return \Crustum\AiObservability\Event\CaptureAiSdkEventListener Event listener.
     */
    protected function captureListener(): CaptureAiSdkEventListener
    {
        $redaction = $this->redaction();
        $limiter = new PayloadLimiter((int)Configure::read('AiObservability.payloads.max_bytes', 100_000));
        $context = $this->traceContext();
        $pipeline = new RecordingPipeline(
            new PersistenceRecorder(
                new SamplingRecorder(
                    new DatabaseRecorder($context, new ConfigCostCalculator()),
                    new ConfigSampler(),
                ),
                new InternalEventSerializer(),
                function (object $job, string $connection, string $queue): void {
                    if (! $job instanceof PersistRecordedEventsJob) {
                        return;
                    }

                    PersistRecordedEventsJob::dispatch(
                        ['payloads' => $job->payloads()],
                        ['config' => $connection, 'queue' => $queue],
                    );
                },
            ),
            $redaction,
            $limiter,
            $context,
        );

        return new CaptureAiSdkEventListener(AiSdkEventAdapterRegistry::default(), $pipeline);
    }

    /**
     * The shared trace context for this process.
     *
     * One instance serves the recording pipeline, the injected service, and
     * queue context propagation, so tags applied through the service are the
     * tags the recorder and the queue mutator observe.
     *
     * @return \Crustum\AiObservability\Context\TraceContext Shared trace context.
     */
    public function traceContext(): TraceContext
    {
        if (!$this->traceContext instanceof TraceContext) {
            $limiter = new PayloadLimiter((int)Configure::read('AiObservability.payloads.max_bytes', 100_000));
            $this->traceContext = new TraceContext($this->redaction(), $limiter);
        }

        return $this->traceContext;
    }

    /**
     * Inject the current trace context snapshot into every dispatched job payload.
     *
     * The `PropagateAiTraceContextMiddleware` queue middleware restores the snapshot on
     * the worker before the job runs. Empty snapshots are skipped, so repeated
     * registrations stay harmless. Skipped when the Crustum queue package is
     * unavailable.
     *
     * @return void
     */
    protected function registerQueueContextMutator(): void
    {
        if (!class_exists(JobDataMutators::class)) {
            return;
        }

        JobDataMutators::register(function (string $jobClass, array $data, array $config): array {
            $snapshot = $this->traceContext()->propagatedSnapshot();

            if ($snapshot !== []) {
                $data[TraceContext::CONTEXT_KEY] = $snapshot;
            }

            return $data;
        });
    }

    /**
     * Build the redaction manager from configuration.
     *
     * @return \Crustum\AiObservability\Redaction\RedactionManager Redaction manager.
     */
    protected function redaction(): RedactionManager
    {
        /** @var list<string> $keys */
        $keys = Configure::read('AiObservability.redaction.keys', []);
        /** @var list<string> $paths */
        $paths = Configure::read('AiObservability.redaction.paths', []);

        return new RedactionManager(new DefaultRedactor(
            $keys,
            $paths,
            (string)Configure::read('AiObservability.redaction.replacement', '[REDACTED]'),
        ));
    }
}
