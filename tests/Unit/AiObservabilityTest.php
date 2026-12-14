<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Unit;

use Crustum\AiObservability\AiObservability;
use PHPUnit\Framework\TestCase;

/**
 * AiObservability static surface: version metadata and dashboard variables.
 */
final class AiObservabilityTest extends TestCase
{
    /**
     * Test that version returns a non-empty string.
     *
     * @return void
     */
    public function testReportsVersionString(): void
    {
        $this->assertNotSame('', AiObservability::version());
    }

    /**
     * Test that script variables expose the dashboard bootstrap keys.
     *
     * @return void
     */
    public function testExposesFrontendBootstrapVariables(): void
    {
        $variables = AiObservability::scriptVariables();

        $this->assertArrayHasKey('path', $variables);
        $this->assertArrayHasKey('version', $variables);
        $this->assertSame(AiObservability::version(), $variables['version']);
    }
}
