<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Unit\Frontend;

use Cake\Core\Configure;
use Crustum\AiObservability\Frontend\Assets;
use PHPUnit\Framework\TestCase;

/**
 * Assets resolves dashboard build URLs and disk paths.
 */
final class AssetsTest extends TestCase
{
    /**
     * Test that the default web path is used without configuration.
     *
     * @return void
     */
    public function testUsesDefaultWebPath(): void
    {
        Configure::delete('AiObservability.assets.path');

        $this->assertSame('ai-observability-frontend', Assets::urlPath());
        $this->assertSame('/ai-observability-frontend/app.js', Assets::url('app.js'));
    }

    /**
     * Test that stylesheet and script URLs carry cache-busting versions.
     *
     * @return void
     */
    public function testBuildUrlsAreVersioned(): void
    {
        Configure::delete('AiObservability.assets.path');

        foreach (Assets::cssUrls() as $url) {
            $this->assertStringContainsString('?v=', $url);
        }

        $this->assertStringContainsString('?v=', Assets::jsUrl());
    }

    /**
     * Test that disk files resolve under the frontend build directory.
     *
     * @return void
     */
    public function testDiskFilesResolveUnderBuildDirectory(): void
    {
        $expected = Assets::diskPath() . DIRECTORY_SEPARATOR . 'app.js';

        $this->assertSame($expected, Assets::diskFile('app.js'));
    }
}
