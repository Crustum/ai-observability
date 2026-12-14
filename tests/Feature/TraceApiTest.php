<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Feature;

use Cake\Chronos\Chronos;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\TestSuite\IntegrationTestTrait;
use Crustum\AiObservability\Data\SpanFinished;
use Crustum\AiObservability\Data\SpanStarted;
use Crustum\AiObservability\Data\TokenUsage;
use Crustum\AiObservability\Data\TraceFinished;
use Crustum\AiObservability\Data\TraceStarted;
use Crustum\AiObservability\Enum\SpanStatus;
use Crustum\AiObservability\Enum\SpanType;
use Crustum\AiObservability\Enum\TraceStatus;
use Crustum\AiObservability\Middleware\AuthorizeMiddleware;
use Crustum\AiObservability\Service\AiObservabilityService;
use Crustum\AiObservability\Test\Support\AiObservabilityTestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * TraceApiTest
 *
 * Covers the traces and overview JSON API plus dashboard authorization.
 */
final class TraceApiTest extends AiObservabilityTestCase
{
    use IntegrationTestTrait;

    /**
     * Test that the trace list paginates with metadata.
     *
     * @return void
     */
    public function testListsTraces(): void
    {
        $this->seedTicketTrace();
        $this->seedPlainTrace();

        $this->get('/ai-observability/api/traces');

        $this->assertResponseOk();
        $body = $this->responseBody();

        $this->assertCount(2, $body['data']);
        $this->assertSame(2, $body['meta']['total']);
        $this->assertArrayHasKey('filter_options', $body['meta']);
    }

    /**
     * Test that list filters narrow the results.
     *
     * @return void
     */
    public function testFiltersTraceList(): void
    {
        $this->seedTicketTrace();
        $this->seedPlainTrace();

        $this->get('/ai-observability/api/traces?feature=ticket-reply');

        $this->assertResponseOk();
        $this->assertCount(1, $this->responseBody()['data']);

        $this->get('/ai-observability/api/traces?status=nope');

        $this->assertResponseCode(422);
    }

    /**
     * Test that trace detail renders with the span tree.
     *
     * @return void
     */
    public function testShowsTraceDetail(): void
    {
        $this->seedTicketTrace();

        $this->get('/ai-observability/api/traces/018f47a2-4f4e-7d10-9c2f-6f447d7a7001');

        $this->assertResponseOk();
        $body = $this->responseBody();

        $this->assertSame('Ticket trace', $body['data']['name']);
        $this->assertCount(1, $body['data']['spans']);
    }

    /**
     * Test that an unknown trace returns 404.
     *
     * @return void
     */
    public function testShows404ForUnknownTrace(): void
    {
        $this->get('/ai-observability/api/traces/does-not-exist');

        $this->assertResponseCode(404);
    }

    /**
     * Test that the overview renders today's metrics.
     *
     * @return void
     */
    public function testShowsOverview(): void
    {
        $this->seedTicketTrace();
        $this->seedPlainTrace();

        $this->get('/ai-observability/api/overview');

        $this->assertResponseOk();
        $body = $this->responseBody();

        $this->assertSame(2, $body['data']['metrics']['trace_count']);
        $this->assertSame(1, $body['data']['metrics']['failure_count']);
        $this->assertEquals(50.0, $body['data']['metrics']['failure_rate']);
        $this->assertSame(25, $body['data']['metrics']['total_tokens']);
        $this->assertNotEmpty($body['data']['top_agents']);
        $this->assertNotEmpty($body['data']['top_models']);
        $this->assertNotEmpty($body['data']['top_tools']);
        $this->assertCount(1, $body['data']['recent_failures']);
    }

    /**
     * Test that the authorize middleware denies with 403 when rejected.
     *
     * @return void
     */
    public function testDeniesWith403WhenUnauthorized(): void
    {
        $service = AiObservabilityService::fromConfigure();
        $service->authorizeUsing(fn(): bool => false);

        $middleware = new AuthorizeMiddleware($service);
        $handler = new class implements RequestHandlerInterface {
            /**
             * Handle the request.
             *
             * @param \Psr\Http\Message\ServerRequestInterface $request Request.
             * @return \Psr\Http\Message\ResponseInterface Response.
             */
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response();
            }
        };

        $response = $middleware->process(
            new ServerRequest(),
            $handler,
        );

        $this->assertSame(403, $response->getStatusCode());
    }

    /**
     * Decode the last JSON response body.
     *
     * @return array<string, mixed> Response payload.
     */
    private function responseBody(): array
    {
        /** @var string $body */
        $body = (string)$this->_response->getBody();

        return json_decode($body, true);
    }

    /**
     * Seed a failed ticket trace with an agent and a tool span.
     *
     * @return void
     */
    private function seedTicketTrace(): void
    {
        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a7001';
        $rootSpanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a7002';
        $modelSpanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a7004';
        $toolSpanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a7003';
        $now = Chronos::now();
        $recorder = $this->pipeline();
        $attributes = ['feature' => 'ticket-reply', 'provider' => 'test-provider', 'model' => 'test-model', 'agent_class' => 'TicketAgent'];

        $recorder->record(new TraceStarted($traceId, $rootSpanId, 'Ticket trace', $now, $attributes));
        $recorder->record(new SpanStarted($traceId, $rootSpanId, null, SpanType::Agent, 'Ticket agent', $now, [], $attributes));
        $recorder->record(new SpanFinished(
            $traceId,
            $rootSpanId,
            $now->addSeconds(1),
            SpanStatus::Successful,
            ['text' => 'Done'],
            null,
            null,
            $attributes,
        ));
        $recorder->record(new SpanStarted(
            $traceId,
            $modelSpanId,
            $rootSpanId,
            SpanType::Model,
            'Ticket model call',
            $now,
            [],
            $attributes,
        ));
        $recorder->record(new SpanFinished(
            $traceId,
            $modelSpanId,
            $now->addSeconds(1),
            SpanStatus::Successful,
            [],
            new TokenUsage(input: 10, output: 5, total: 15),
        ));
        $recorder->record(new SpanStarted(
            $traceId,
            $toolSpanId,
            $rootSpanId,
            SpanType::Tool,
            'Weather lookup',
            $now,
            ['arguments' => ['city' => 'Amman']],
            $attributes,
        ));
        $recorder->record(new SpanFinished($traceId, $toolSpanId, $now->addSeconds(2), SpanStatus::Failed));
        $recorder->record(new TraceFinished($traceId, $now->addSeconds(2), TraceStatus::Failed));
    }

    /**
     * Seed a plain successful trace.
     *
     * @return void
     */
    private function seedPlainTrace(): void
    {
        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a7011';
        $spanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a7012';
        $now = Chronos::now();
        $recorder = $this->pipeline();

        $recorder->record(new TraceStarted($traceId, $spanId, 'Plain trace', $now));
        $recorder->record(new SpanStarted($traceId, $spanId, null, SpanType::Internal, 'Plain span', $now));
        $recorder->record(new SpanFinished(
            $traceId,
            $spanId,
            $now->addSeconds(1),
            SpanStatus::Successful,
            [],
            new TokenUsage(input: 5, output: 5, total: 10),
        ));
        $recorder->record(new TraceFinished($traceId, $now->addSeconds(1), TraceStatus::Successful));
    }
}
