<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Redaction;

use Closure;
use Crustum\AiObservability\Contracts\Redactor;

/**
 * RedactionManager
 *
 * Chains the default redactor with custom callbacks.
 */
class RedactionManager implements Redactor
{
    /**
     * @var list<\Closure(mixed): mixed>
     */
    private array $callbacks = [];

    /**
     * Constructor
     *
     * @param \Crustum\AiObservability\Redaction\DefaultRedactor $default Default redactor.
     */
    public function __construct(private readonly DefaultRedactor $default)
    {
    }

    /**
     * Register a custom redaction callback.
     *
     * @param \Closure(mixed): mixed $callback Redaction callback.
     * @return void
     */
    public function add(Closure $callback): void
    {
        $this->callbacks[] = $callback;
    }

    /**
     * Redact the given value with the default redactor and callbacks.
     *
     * @param array<array-key, mixed>|string|null $value Value to redact.
     * @return array<array-key, mixed>|string|null Redacted value.
     */
    public function redact(array|string|null $value): array|string|null
    {
        $redacted = $this->default->redact($value);

        foreach ($this->callbacks as $callback) {
            $candidate = $callback($redacted);

            if (is_array($candidate) || is_string($candidate) || $candidate === null) {
                $redacted = $candidate;
            }
        }

        return $redacted;
    }
}
