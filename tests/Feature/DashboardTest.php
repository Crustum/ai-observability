<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Feature;

use Cake\TestSuite\IntegrationTestTrait;
use Crustum\AiObservability\Test\Support\AiObservabilityTestCase;

/**
 * DashboardTest
 *
 * Covers the dashboard shell: the Vue frontend owns every route below it.
 */
final class DashboardTest extends AiObservabilityTestCase
{
    use IntegrationTestTrait;

    /**
     * Test that the overview path serves the dashboard shell.
     *
     * @return void
     */
    public function testServesDashboardShell(): void
    {
        $this->get('/ai-observability/overview');

        $this->assertResponseOk();
        $this->assertResponseContains('id="ai-observability"');
        $this->assertResponseContains('window.AiObservability');
        $this->assertResponseContains('"path":"ai-observability"');
        $this->assertResponseContains('/ai-observability-frontend/app.js');
        $this->assertResponseContains('/ai-observability-frontend/styles.css');
    }

    /**
     * Test that the dashboard root redirects to the overview screen.
     *
     * @return void
     */
    public function testRedirectsRootToOverview(): void
    {
        $this->get('/ai-observability');

        $this->assertRedirect('/ai-observability/overview');
    }

    /**
     * Test that deep trace links serve the shell for client-side routing.
     *
     * @return void
     */
    public function testServesShellOnDeepTraceLink(): void
    {
        $this->get('/ai-observability/traces/018f47a2-4f4e-7d10-9c2f-6f447d7a6001');

        $this->assertResponseOk();
        $this->assertResponseContains('window.AiObservability');
    }
}
