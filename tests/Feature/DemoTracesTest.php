<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Feature;

use Cake\Event\EventManager;
use Crustum\AiObservability\Adapter\AiSdkEventAdapterRegistry;
use Crustum\AiObservability\Event\CaptureAiSdkEventListener;
use Crustum\AiObservability\Test\Support\AiObservabilityTestCase;
use TestApp\Ai\Demo\DemoTraceSeeder;

/**
 * DemoTracesTest
 *
 * Generates realistic demo traces without provider credentials, porting the
 * upstream `tests/Feature/WorkbenchDemoTest.php` scenarios.
 */
final class DemoTracesTest extends AiObservabilityTestCase
{
    /**
     * Test that the demo seeder generates realistic traces.
     *
     * @return void
     */
    public function testGeneratesDemoTraces(): void
    {
        $listener = new CaptureAiSdkEventListener(
            AiSdkEventAdapterRegistry::default(),
            $this->pipeline(),
        );
        EventManager::instance()->on($listener);

        try {
            DemoTraceSeeder::seed($this->traceRepository());
        } finally {
            EventManager::instance()->off($listener);
        }

        $this->assertSame(6, $this->countRows($this->traces()));
        $this->assertGreaterThanOrEqual(
            2,
            $this->spans()->find()->where(['type' => 'tool'])->count(),
        );
        $this->assertGreaterThan(
            0,
            $this->spans()->find()->whereNotNull('parent_span_id')->count(),
        );
        $this->assertTrue($this->traces()->exists([
            'agent_class LIKE' => '%StreamingAgent',
        ]));
        $this->assertTrue($this->traces()->exists([
            'agent_class LIKE' => '%ResearchAgent',
        ]));
        $this->assertTrue($this->traces()->exists([
            'agent_class LIKE' => '%FailingToolAgent',
        ]));
        $failingTrace = $this->traces()->find()
            ->where(['agent_class LIKE' => '%FailingToolAgent'])
            ->firstOrFail();
        $this->assertSame('successful', $failingTrace->get('status'));
        $this->assertGreaterThan(
            0,
            $this->spans()->find()->where([
                'trace_id' => $failingTrace->get('trace_id'),
                'type' => 'tool',
                'status' => 'failed',
            ])->count(),
        );
    }
}
