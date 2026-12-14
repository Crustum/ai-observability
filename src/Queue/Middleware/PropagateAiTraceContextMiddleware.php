<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Queue\Middleware;

use Cake\Core\Configure;
use Cake\Core\ContainerInterface;
use Cake\Queue\Job\Message;
use Crustum\AiObservability\Context\TraceContext;
use Crustum\AiObservability\Redaction\DefaultRedactor;
use Crustum\AiObservability\Redaction\RedactionManager;
use Crustum\AiObservability\Support\PayloadLimiter;
use Crustum\Queue\ContainerRegistry;
use Crustum\Queue\Contract\MiddlewareInterface;

/**
 * PropagateAiTraceContextMiddleware
 *
 * Crustum Queue job middleware restoring the trace context snapshot carried
 * on the queue message around job execution.
 *
 * The snapshot is injected into every dispatched job payload by the plugin
 * bootstrap through `JobDataMutators` under `TraceContext::CONTEXT_KEY`, so
 * queued work inherits the feature, user, and tags active at dispatch time
 * without leaking them into later jobs on the same worker.
 */
final readonly class PropagateAiTraceContextMiddleware implements MiddlewareInterface
{
    /**
     * Constructor
     *
     * @param \Crustum\AiObservability\Context\TraceContext|null $context Trace context,
     *  or null to resolve the shared instance from the application container.
     */
    public function __construct(private ?TraceContext $context = null)
    {
    }

    /**
     * Handle the given job with the propagated snapshot applied.
     *
     * @param object $job Job instance (the same instance that executes).
     * @param \Cake\Queue\Job\Message $message Job message (args, target, context).
     * @param callable(object, \Cake\Queue\Job\Message): mixed $next Next middleware / core invocation.
     * @return mixed Whatever `$next` returns.
     */
    public function handle(object $job, Message $message, callable $next): mixed
    {
        $context = $this->context ?? $this->sharedContext();
        $before = $context->snapshot();
        $context->clear();

        $snapshot = $message->getArgument(TraceContext::CONTEXT_KEY);

        if (is_array($snapshot) && $snapshot !== []) {
            $context->restore($snapshot);
        }

        try {
            return $next($job, $message);
        } finally {
            $context->restore($before);
        }
    }

    /**
     * Resolve the shared trace context from the application container.
     *
     * @return \Crustum\AiObservability\Context\TraceContext Shared trace context.
     */
    private function sharedContext(): TraceContext
    {
        $container = ContainerRegistry::getInstance();

        if ($container instanceof ContainerInterface && $container->has(TraceContext::class)) {
            $context = $container->get(TraceContext::class);

            if ($context instanceof TraceContext) {
                return $context;
            }
        }

        /** @var list<string> $keys */
        $keys = Configure::read('AiObservability.redaction.keys', []);
        /** @var list<string> $paths */
        $paths = Configure::read('AiObservability.redaction.paths', []);

        return new TraceContext(
            new RedactionManager(new DefaultRedactor(
                $keys,
                $paths,
                (string)Configure::read('AiObservability.redaction.replacement', '[REDACTED]'),
            )),
            new PayloadLimiter((int)Configure::read('AiObservability.payloads.max_bytes', 100_000)),
        );
    }
}
