<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Support;

/**
 * Fake request identity with a configurable identifier.
 */
final readonly class FakeIdentity
{
    /**
     * Constructor
     *
     * @param mixed $identifier Identifier value.
     * @param mixed $original Original data.
     */
    public function __construct(
        private mixed $identifier,
        private mixed $original = null,
    ) {
    }

    /**
     * Get the identifier.
     *
     * @return mixed Identifier value.
     */
    public function getIdentifier(): mixed
    {
        return $this->identifier;
    }

    /**
     * Get the original data.
     *
     * @return mixed Original data.
     */
    public function getOriginalData(): mixed
    {
        return $this->original;
    }
}
