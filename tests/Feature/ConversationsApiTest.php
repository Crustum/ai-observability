<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Feature;

use Cake\Chronos\Chronos;
use Cake\TestSuite\IntegrationTestTrait;
use Crustum\AiObservability\Data\SpanFinished;
use Crustum\AiObservability\Data\SpanStarted;
use Crustum\AiObservability\Data\TokenUsage;
use Crustum\AiObservability\Data\TraceFinished;
use Crustum\AiObservability\Data\TraceStarted;
use Crustum\AiObservability\Enum\SpanStatus;
use Crustum\AiObservability\Enum\SpanType;
use Crustum\AiObservability\Enum\TraceStatus;
use Crustum\AiObservability\Test\Support\AiObservabilityTestCase;

/**
 * ConversationsApiTest
 *
 * Covers the conversation JSON API: grouped user chats and chat turns.
 */
final class ConversationsApiTest extends AiObservabilityTestCase
{
    use IntegrationTestTrait;

    /**
     * Test that the conversation list groups turns with metadata.
     *
     * @return void
     */
    public function testListsConversations(): void
    {
        $this->seedChatConversation();
        $this->seedLoneTrace();

        $this->get('/ai-observability/api/conversations');

        $this->assertResponseOk();
        $body = $this->responseBody();

        $this->assertCount(1, $body['data']);
        $this->assertSame(1, $body['meta']['total']);

        $conversation = $body['data'][0];

        $this->assertSame('conv-chat-1', $conversation['conversation_id']);
        $this->assertSame(2, $conversation['turn_count']);
        $this->assertSame('failed', $conversation['status']);
        $this->assertTrue($conversation['has_error']);
        $this->assertSame(30, $conversation['total_tokens']);
        $this->assertSame(['ChatAgent'], $body['meta']['filter_options']['agents']);
        $this->assertSame(['test-model'], $body['meta']['filter_options']['models']);
        $this->assertSame(['test-provider'], $body['meta']['filter_options']['providers']);
    }

    /**
     * Test that conversation detail renders full turns in order.
     *
     * @return void
     */
    public function testShowsConversationTurns(): void
    {
        $this->seedChatConversation();

        $this->get('/ai-observability/api/conversations/conv-chat-1');

        $this->assertResponseOk();
        $body = $this->responseBody();

        $this->assertSame('conv-chat-1', $body['data']['conversation_id']);
        $this->assertSame(2, $body['data']['turn_count']);
        $this->assertCount(2, $body['data']['turns']);

        $first = $body['data']['turns'][0];
        $second = $body['data']['turns'][1];

        $this->assertSame(
            '018f47a2-4f4e-7d10-9c2f-6f447d7a8001',
            $first['trace_id'],
        );
        $this->assertSame('How do I reset my password?', $first['prompt']);
        $this->assertSame(
            'Click the reset link on the sign-in page, then follow the emailed instructions.',
            $first['response_text'],
        );
        $this->assertSame('successful', $first['status']);
        $this->assertSame('That link expired, send a new one please.', $second['prompt']);
        $this->assertSame('failed', $second['status']);
    }

    /**
     * Test that an unknown conversation returns 404.
     *
     * @return void
     */
    public function testShows404ForUnknownConversation(): void
    {
        $this->get('/ai-observability/api/conversations/no-such-chat');

        $this->assertResponseCode(404);
    }

    /**
     * Test that invalid pagination is rejected.
     *
     * @return void
     */
    public function testRejectsInvalidPagination(): void
    {
        $this->get('/ai-observability/api/conversations?page=0');

        $this->assertResponseCode(422);
    }

    /**
     * Test that the trace list filters by conversation.
     *
     * @return void
     */
    public function testFiltersTracesByConversation(): void
    {
        $this->seedChatConversation();
        $this->seedLoneTrace();

        $this->get('/ai-observability/api/traces?conversation_id=conv-chat-1');

        $this->assertResponseOk();
        $body = $this->responseBody();

        $this->assertCount(2, $body['data']);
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
     * Seed a two-turn chat conversation, the second turn failed.
     *
     * @return void
     */
    private function seedChatConversation(): void
    {
        $recorder = $this->pipeline();
        $now = Chronos::now();
        $attributes = [
            'provider' => 'test-provider',
            'model' => 'test-model',
            'agent_class' => 'ChatAgent',
            'conversation_id' => 'conv-chat-1',
        ];

        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a8001';
        $spanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a8002';
        $modelSpanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a8003';
        $recorder->record(new TraceStarted($traceId, $spanId, 'Chat turn 1', $now, $attributes));
        $recorder->record(new SpanStarted(
            $traceId,
            $spanId,
            null,
            SpanType::Agent,
            'ChatAgent',
            $now,
            ['prompt' => 'How do I reset my password?'],
            $attributes,
        ));
        $recorder->record(new SpanStarted(
            $traceId,
            $modelSpanId,
            $spanId,
            SpanType::Model,
            'Chat model call',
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
        $recorder->record(new SpanFinished(
            $traceId,
            $spanId,
            $now->addSeconds(1),
            SpanStatus::Successful,
            ['text' => 'Click the reset link on the sign-in page, then follow the emailed instructions.'],
        ));
        $recorder->record(new TraceFinished($traceId, $now->addSeconds(1), TraceStatus::Successful));

        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a8011';
        $spanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a8012';
        $modelSpanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a8013';
        $recorder->record(new TraceStarted($traceId, $spanId, 'Chat turn 2', $now->addMinutes(5), $attributes));
        $recorder->record(new SpanStarted(
            $traceId,
            $spanId,
            null,
            SpanType::Agent,
            'ChatAgent',
            $now->addMinutes(5),
            ['prompt' => 'That link expired, send a new one please.'],
            $attributes,
        ));
        $recorder->record(new SpanStarted(
            $traceId,
            $modelSpanId,
            $spanId,
            SpanType::Model,
            'Chat model call',
            $now->addMinutes(5),
            [],
            $attributes,
        ));
        $recorder->record(new SpanFinished(
            $traceId,
            $modelSpanId,
            $now->addMinutes(5)->addSeconds(2),
            SpanStatus::Successful,
            [],
            new TokenUsage(input: 10, output: 5, total: 15),
        ));
        $recorder->record(new SpanFinished(
            $traceId,
            $spanId,
            $now->addMinutes(5)->addSeconds(2),
            SpanStatus::Failed,
            ['text' => 'A new link is on its way.'],
        ));
        $recorder->record(new TraceFinished(
            $traceId,
            $now->addMinutes(5)->addSeconds(2),
            TraceStatus::Failed,
        ));
    }

    /**
     * Seed a lone trace without a conversation.
     *
     * @return void
     */
    private function seedLoneTrace(): void
    {
        $traceId = '018f47a2-4f4e-7d10-9c2f-6f447d7a8021';
        $spanId = '018f47a2-4f4e-7d10-9c2f-6f447d7a8022';
        $now = Chronos::now();
        $recorder = $this->pipeline();

        $recorder->record(new TraceStarted($traceId, $spanId, 'Lone trace', $now));
        $recorder->record(new SpanStarted($traceId, $spanId, null, SpanType::Internal, 'Lone span', $now));
        $recorder->record(new SpanFinished($traceId, $spanId, $now->addSeconds(1), SpanStatus::Successful));
        $recorder->record(new TraceFinished($traceId, $now->addSeconds(1), TraceStatus::Successful));
    }
}
