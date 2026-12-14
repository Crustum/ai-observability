<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Redaction;

use Crustum\AiObservability\Contracts\Redactor;

/**
 * DefaultRedactor
 *
 * Redacts configured keys and dot-notation paths.
 */
class DefaultRedactor implements Redactor
{
    /**
     * @var list<string>
     */
    private array $keys;

    /**
     * @var list<string>
     */
    private array $paths;

    /**
     * Constructor
     *
     * @param list<string> $keys Case-insensitive keys to redact.
     * @param list<string> $paths Dot-notation paths to redact.
     * @param string $replacement Replacement value.
     */
    public function __construct(
        array $keys,
        array $paths,
        private readonly string $replacement = '[REDACTED]',
    ) {
        $this->keys = array_map(strtolower(...), $keys);
        $this->paths = $paths;
    }

    /**
     * Redact sensitive keys in the given value.
     *
     * @param array<array-key, mixed>|string|null $value Value to redact.
     * @return array<array-key, mixed>|string|null Redacted value.
     */
    public function redact(array|string|null $value): array|string|null
    {
        if (! is_array($value)) {
            return $value;
        }

        $redacted = $this->redactKeys($value);

        foreach ($this->paths as $path) {
            $this->redactPath($redacted, explode('.', $path));
        }

        return $redacted;
    }

    /**
     * Redact configured keys recursively.
     *
     * @param array<array-key, mixed> $value Value to redact.
     * @return array<array-key, mixed> Redacted value.
     */
    private function redactKeys(array $value): array
    {
        foreach ($value as $key => $item) {
            if (is_string($key) && in_array(strtolower($key), $this->keys, true)) {
                $value[$key] = $this->replacement;
            } elseif (is_array($item)) {
                $value[$key] = $this->redactKeys($item);
            }
        }

        return $value;
    }

    /**
     * Redact the given dot-notation path segments.
     *
     * @param array<array-key, mixed> $value Value to redact.
     * @param list<string> $segments Remaining path segments.
     * @return void
     */
    private function redactPath(array &$value, array $segments): void
    {
        $segment = array_shift($segments);

        if ($segment === null) {
            return;
        }

        foreach ($value as $key => &$item) {
            if ($segment !== '*' && (string)$key !== $segment) {
                continue;
            }

            if ($segments === []) {
                $item = $this->replacement;
            } elseif (is_array($item)) {
                $this->redactPath($item, $segments);
            }
        }
    }
}
