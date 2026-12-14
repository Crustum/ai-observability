<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Unit;

use Crustum\AiObservability\Support\AiSdkCompatibility;
use PHPUnit\Framework\TestCase;

/**
 * AiSdkCompatibilityTest
 *
 * Only Cake AI SDK 2.2+ is supported: 1.x targets CakePHP 4, the captured
 * failure events were added in SDK 2.1.0, and tool failure recovery
 * arrived in SDK 2.2.0.
 */
final class AiSdkCompatibilityTest extends TestCase
{
    /**
     * Test that 2.2+ versions are supported with the adapter set name.
     *
     * @return void
     */
    public function testSupportsVersionTwo(): void
    {
        $compatibility = new AiSdkCompatibility('2.2.0');

        $this->assertTrue($compatibility->isSupported());
        $this->assertSame('tested', $compatibility->status());
        $this->assertSame('Cake AI SDK adapter set', $compatibility->adapter());
    }

    /**
     * Test that other 2.x versions are untested but supported.
     *
     * @return void
     */
    public function testUntestedVersionTwo(): void
    {
        $compatibility = new AiSdkCompatibility('2.3.0');

        $this->assertTrue($compatibility->isSupported());
        $this->assertSame('untested', $compatibility->status());
        $this->assertSame('Cake AI SDK adapter set', $compatibility->adapter());
    }

    /**
     * Test that pre-2.2 versions are unsupported (events/recovery missing).
     *
     * @return void
     */
    public function testRejectsPreTwoTwoVersions(): void
    {
        foreach (['2.0.0', '2.1.0'] as $version) {
            $compatibility = new AiSdkCompatibility($version);

            $this->assertFalse($compatibility->isSupported(), $version);
            $this->assertSame('unsupported', $compatibility->status(), $version);
            $this->assertNull($compatibility->adapter(), $version);
        }
    }

    /**
     * Test that 1.x versions are unsupported.
     *
     * @return void
     */
    public function testRejectsVersionOne(): void
    {
        $compatibility = new AiSdkCompatibility('1.0.0');

        $this->assertFalse($compatibility->isSupported());
        $this->assertSame('unsupported', $compatibility->status());
        $this->assertNull($compatibility->adapter());
    }

    /**
     * Test that a missing version reports not installed.
     *
     * @return void
     */
    public function testReportsNotInstalled(): void
    {
        $compatibility = new AiSdkCompatibility(null);

        $this->assertFalse($compatibility->isSupported());
        $this->assertSame('not_installed', $compatibility->status());
        $this->assertNull($compatibility->adapter());
    }
}
