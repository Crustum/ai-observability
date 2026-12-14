<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Support;

use RuntimeException;

/**
 * Fake request identity that throws on identifier access.
 */
final class FakeThrowingIdentity
{
    /**
     * Get the identifier.
     *
     * @return never
     */
    public function getIdentifier(): never
    {
        throw new RuntimeException('No identifier');
    }
}
