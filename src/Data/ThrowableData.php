<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Data;

use Throwable;

/**
 * ThrowableData
 *
 * Serializable failure data.
 */
final readonly class ThrowableData
{
    /**
     * Constructor
     *
     * @param string $type Throwable class name.
     * @param string $message Throwable message.
     * @param string|null $stack Stack trace.
     */
    public function __construct(
        public string $type,
        public string $message,
        public ?string $stack = null,
    ) {
    }

    /**
     * Build failure data from the given throwable.
     *
     * @param \Throwable $throwable Source throwable.
     * @param bool $includeStack Whether to include the stack trace.
     * @return self Failure data.
     */
    public static function fromThrowable(Throwable $throwable, bool $includeStack = false): self
    {
        return new self(
            type: $throwable::class,
            message: $throwable->getMessage(),
            stack: $includeStack ? $throwable->getTraceAsString() : null,
        );
    }
}
