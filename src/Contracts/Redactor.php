<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Contracts;

/**
 * Redacts sensitive values from recorded payloads.
 */
interface Redactor
{
    /**
     * Redact sensitive keys in the given value.
     *
     * @param array<array-key, mixed>|string|null $value Value to redact.
     * @return array<array-key, mixed>|string|null Redacted value.
     */
    public function redact(array|string|null $value): array|string|null;
}
