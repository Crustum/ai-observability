<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Service;

use Cake\Core\Configure;
use Closure;
use Crustum\AiObservability\Adapter\AiSdkEventAdapter;
use Crustum\AiObservability\Adapter\AiSdkEventAdapterRegistry;
use Crustum\AiObservability\Context\TraceContext;
use Crustum\AiObservability\Redaction\DefaultRedactor;
use Crustum\AiObservability\Redaction\RedactionManager;
use Crustum\AiObservability\Support\PayloadLimiter;
use Psr\Http\Message\ServerRequestInterface;

/**
 * AiObservabilityService
 */
final class AiObservabilityService
{
    /**
     * @var \Closure(\Psr\Http\Message\ServerRequestInterface): bool|null
     */
    private ?Closure $authorizer = null;

    /**
     * Constructor
     *
     * @param \Crustum\AiObservability\Adapter\AiSdkEventAdapterRegistry $adapters Adapter registry.
     * @param \Crustum\AiObservability\Redaction\RedactionManager $redaction Redaction manager.
     * @param \Crustum\AiObservability\Context\TraceContext $context Trace context.
     */
    public function __construct(
        private readonly AiSdkEventAdapterRegistry $adapters,
        private readonly RedactionManager $redaction,
        private readonly TraceContext $context,
    ) {
    }

    /**
     * Build the service from plugin configuration.
     *
     * @return self Service with default adapters and configured redaction.
     */
    public static function fromConfigure(): self
    {
        $keys = Configure::read('AiObservability.redaction.keys', []);
        $paths = Configure::read('AiObservability.redaction.paths', []);
        $replacement = Configure::read('AiObservability.redaction.replacement', '[REDACTED]');
        $redaction = new RedactionManager(new DefaultRedactor(
            is_array($keys) ? array_values(array_filter($keys, is_string(...))) : [],
            is_array($paths) ? array_values(array_filter($paths, is_string(...))) : [],
            is_string($replacement) ? $replacement : '[REDACTED]',
        ));
        $limiter = new PayloadLimiter((int)Configure::read('AiObservability.payloads.max_bytes', 100_000));

        return new self(
            AiSdkEventAdapterRegistry::default(),
            $redaction,
            new TraceContext($redaction, $limiter),
        );
    }

    /**
     * Register the given event adapter.
     *
     * @param \Crustum\AiObservability\Adapter\AiSdkEventAdapter|class-string<\Crustum\AiObservability\Adapter\AiSdkEventAdapter> $adapterClass Adapter class or instance.
     * @return void
     */
    public function registerEventAdapter(string|AiSdkEventAdapter $adapterClass): void
    {
        $this->adapters->register($adapterClass);
    }

    /**
     * Add the given redaction callback.
     *
     * @param \Closure(mixed): mixed $callback Redaction callback.
     * @return void
     */
    public function redactUsing(Closure $callback): void
    {
        $this->redaction->add($callback);
    }

    /**
     * Set the dashboard authorization callback.
     *
     * @param \Closure(\Psr\Http\Message\ServerRequestInterface): bool $callback Authorization callback.
     * @return void
     */
    public function authorizeUsing(Closure $callback): void
    {
        $this->authorizer = $callback;
    }

    /**
     * Check whether the given request may access the dashboard.
     *
     * @param \Psr\Http\Message\ServerRequestInterface $request Server request.
     * @return bool True when access is granted.
     */
    public function isAuthorized(ServerRequestInterface $request): bool
    {
        if (!$this->authorizer instanceof Closure) {
            return true;
        }

        return (bool)($this->authorizer)($request);
    }

    /**
     * Tag the current context with the given key and value.
     *
     * @param string $key Attribute key.
     * @param mixed $value Attribute value.
     * @return void
     */
    public function tag(string $key, mixed $value): void
    {
        $this->context->tag($key, $value);
    }

    /**
     * Tag the current context with the given feature.
     *
     * @param string $feature Feature name.
     * @return void
     */
    public function feature(string $feature): void
    {
        $this->tag('feature', $feature);
    }

    /**
     * Check whether a custom authorization callback is set.
     *
     * @return bool True when a custom callback guards the dashboard.
     */
    public function hasCustomAuthorizer(): bool
    {
        return $this->authorizer instanceof Closure;
    }

    /**
     * Describe dashboard authorization.
     *
     * @return string Authorization description.
     */
    public function authorizationDescription(): string
    {
        return $this->hasCustomAuthorizer() ? 'custom callback' : 'allow all';
    }

    /**
     * Run the given callback with the given context attributes applied.
     *
     * @template TReturn
     * @param array<string, mixed> $context Scoped attributes.
     * @param \Closure(): TReturn $callback Scoped callback.
     * @return TReturn Callback result.
     */
    public function withContext(array $context, Closure $callback): mixed
    {
        return $this->context->scope($context, $callback);
    }

    /**
     * Get the trace context.
     *
     * @return \Crustum\AiObservability\Context\TraceContext Trace context.
     */
    public function context(): TraceContext
    {
        return $this->context;
    }
}
