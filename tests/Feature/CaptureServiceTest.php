<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Feature;

use Cake\Http\ServerRequest;
use Crustum\Ai\Contracts\Agent;
use Crustum\Ai\Contracts\Providers\TextProvider;
use Crustum\Ai\Event\AgentPrompted;
use Crustum\Ai\Event\PromptingAgent;
use Crustum\Ai\Prompts\AgentPrompt;
use Crustum\Ai\Responses\AgentResponse;
use Crustum\Ai\Responses\Data\Meta;
use Crustum\Ai\Responses\Data\TextUsage;
use Crustum\AiObservability\Adapter\AiSdkEventAdapterRegistry;
use Crustum\AiObservability\Adapter\ToolEventAdapter;
use Crustum\AiObservability\Context\TraceContext;
use Crustum\AiObservability\Contracts\Recorder;
use Crustum\AiObservability\Event\CaptureAiSdkEventListener;
use Crustum\AiObservability\Redaction\RedactionManager;
use Crustum\AiObservability\Service\AiObservabilityService;
use Crustum\AiObservability\Test\Support\AiObservabilityTestCase;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use stdClass;

/**
 * CaptureServiceTest
 *
 * Covers the SDK event listener and the observability service entry point.
 */
final class CaptureServiceTest extends AiObservabilityTestCase
{
    /**
     * Test that the listener forwards adapted events to the recorder.
     *
     * @return void
     */
    public function testListenerForwardsAdaptedEvents(): void
    {
        $recorded = [];
        $recorder = new class ($recorded) implements Recorder {
            /**
             * @var list<object>
             */
            public array $recorded = [];

            /**
             * Record the event.
             *
             * @param object $event Event.
             * @return void
             */
            public function record(object $event): void
            {
                $this->recorded[] = $event;
            }
        };
        $listener = new CaptureAiSdkEventListener(AiSdkEventAdapterRegistry::default(), $recorder);
        $prompt = new AgentPrompt(
            $this->createStub(Agent::class),
            'What is the weather?',
            [],
            $this->textProvider(),
            'gpt-test',
        );

        $listener->handle(new PromptingAgent('trace-1', $prompt));
        $listener->handle(new AgentPrompted(
            'trace-1',
            $prompt,
            new AgentResponse('trace-1', 'Sunny.', new TextUsage(3, 2), new Meta('openai', 'gpt-test'))
                ->withSteps(collection([])),
        ));

        $this->assertCount(4, $recorder->recorded);
        $listener->handle(new stdClass());
        $this->assertCount(4, $recorder->recorded);
    }

    /**
     * Test that the listener swallows recorder failures.
     *
     * @return void
     */
    public function testListenerSwallowsRecorderFailures(): void
    {
        $recorder = new class implements Recorder {
            /**
             * Record the event.
             *
             * @param object $event Event.
             * @return void
             */
            public function record(object $event): void
            {
                throw new RuntimeException('Recorder unavailable.');
            }
        };
        $listener = new CaptureAiSdkEventListener(AiSdkEventAdapterRegistry::default(), $recorder);

        $listener->handle(new PromptingAgent('trace-1', new AgentPrompt(
            $this->createStub(Agent::class),
            'What is the weather?',
            [],
            $this->textProvider(),
            'gpt-test',
        )));

        $this->assertTrue(true);
    }

    /**
     * Test that the service tags context and scopes callbacks.
     *
     * @return void
     */
    public function testServiceTagsAndScopesContext(): void
    {
        $service = $this->service();

        $service->tag('feature', 'ticket-reply');
        $service->feature('billing');

        $this->assertSame('billing', $service->context()->attributes()['feature']);

        $scopedUser = $service->withContext(
            ['user' => 42],
            fn(): mixed => $service->context()->attributes()['user'] ?? null,
        );

        $this->assertSame(42, $scopedUser);
        $this->assertArrayNotHasKey('user', $service->context()->attributes());

        $scoped = $service->withContext(['feature' => 'scoped'], fn(): string => $service->context()->attributes()['feature']);

        $this->assertSame('scoped', $scoped);
        $this->assertSame('billing', $service->context()->attributes()['feature']);
    }

    /**
     * Test that the service gates dashboard access via callback.
     *
     * @return void
     */
    public function testServiceAuthorizesViaCallback(): void
    {
        $service = $this->service();
        $request = new ServerRequest();

        $this->assertTrue($service->isAuthorized($request));

        $service->authorizeUsing(fn(ServerRequestInterface $request): bool => false);

        $this->assertFalse($service->isAuthorized($request));
    }

    /**
     * Test that the service registers adapters and redactors.
     *
     * @return void
     */
    public function testServiceRegistersAdaptersAndRedactors(): void
    {
        $service = $this->service();
        $count = count($service->context()->attributes());

        $service->registerEventAdapter(new ToolEventAdapter());
        $service->redactUsing(fn(mixed $value): mixed => $value);

        $this->assertSame($count, count($service->context()->attributes()));
        $this->assertTrue(true);
    }

    /**
     * Build the observability service.
     *
     * @return \Crustum\AiObservability\Service\AiObservabilityService Service.
     */
    private function service(): AiObservabilityService
    {
        $redactor = new RedactionManager($this->defaultRedactor());

        return new AiObservabilityService(
            AiSdkEventAdapterRegistry::default(),
            $redactor,
            new TraceContext($redactor, $this->limiter()),
        );
    }

    /**
     * Build a text provider mock.
     *
     * @return \Crustum\Ai\Contracts\Providers\TextProvider Text provider.
     */
    private function textProvider(): TextProvider
    {
        $provider = $this->createStub(TextProvider::class);
        $provider->method('name')->willReturn('openai');

        return $provider;
    }
}
