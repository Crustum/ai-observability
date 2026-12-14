<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Test\Feature;

use Cake\Collection\Collection;
use Crustum\Ai\Contracts\Agent;
use Crustum\Ai\Contracts\Files\TranscribableAudio;
use Crustum\Ai\Contracts\Providers\AudioProvider;
use Crustum\Ai\Contracts\Providers\ClassificationProvider;
use Crustum\Ai\Contracts\Providers\EmbeddingProvider;
use Crustum\Ai\Contracts\Providers\ImageProvider;
use Crustum\Ai\Contracts\Providers\RerankingProvider;
use Crustum\Ai\Contracts\Providers\TextProvider;
use Crustum\Ai\Contracts\Providers\TranscriptionProvider;
use Crustum\Ai\Event\AddingFileToStore;
use Crustum\Ai\Event\AddingFileToStoreFailed;
use Crustum\Ai\Event\AgentFailed;
use Crustum\Ai\Event\AgentFailedOver;
use Crustum\Ai\Event\AgentPrompted;
use Crustum\Ai\Event\AgentStreamed;
use Crustum\Ai\Event\AudioFailed;
use Crustum\Ai\Event\AudioGenerated;
use Crustum\Ai\Event\ClassificationFailed;
use Crustum\Ai\Event\Classified;
use Crustum\Ai\Event\Classifying;
use Crustum\Ai\Event\CreatingStore;
use Crustum\Ai\Event\CreatingStoreFailed;
use Crustum\Ai\Event\EmbeddingsFailed;
use Crustum\Ai\Event\EmbeddingsGenerated;
use Crustum\Ai\Event\FileAddedToStore;
use Crustum\Ai\Event\FileDeleted;
use Crustum\Ai\Event\FileRemovedFromStore;
use Crustum\Ai\Event\FileStored;
use Crustum\Ai\Event\GeneratingAudio;
use Crustum\Ai\Event\GeneratingEmbeddings;
use Crustum\Ai\Event\GeneratingImage;
use Crustum\Ai\Event\GeneratingTranscription;
use Crustum\Ai\Event\ImageFailed;
use Crustum\Ai\Event\ImageGenerated;
use Crustum\Ai\Event\InvokingTool;
use Crustum\Ai\Event\PromptingAgent;
use Crustum\Ai\Event\ProviderFailedOver;
use Crustum\Ai\Event\RemovingFileFromStore;
use Crustum\Ai\Event\RemovingFileFromStoreFailed;
use Crustum\Ai\Event\Reranked;
use Crustum\Ai\Event\Reranking;
use Crustum\Ai\Event\RerankingFailed;
use Crustum\Ai\Event\StartingStep;
use Crustum\Ai\Event\StepFailed;
use Crustum\Ai\Event\StoreCreated;
use Crustum\Ai\Event\StoreDeleted;
use Crustum\Ai\Event\StoringFile;
use Crustum\Ai\Event\StoringFileFailed;
use Crustum\Ai\Event\ToolFailed;
use Crustum\Ai\Event\ToolInvoked;
use Crustum\Ai\Event\TranscriptionFailed;
use Crustum\Ai\Event\TranscriptionGenerated;
use Crustum\Ai\Exception\FailoverableException;
use Crustum\Ai\Files\Document;
use Crustum\Ai\Prompts\AgentPrompt;
use Crustum\Ai\Prompts\AudioPrompt;
use Crustum\Ai\Prompts\ClassificationPrompt;
use Crustum\Ai\Prompts\EmbeddingsPrompt;
use Crustum\Ai\Prompts\ImagePrompt;
use Crustum\Ai\Prompts\RerankingPrompt;
use Crustum\Ai\Prompts\TranscriptionPrompt;
use Crustum\Ai\Providers\Provider;
use Crustum\Ai\Responses\AgentResponse;
use Crustum\Ai\Responses\AudioResponse;
use Crustum\Ai\Responses\ClassificationResponse;
use Crustum\Ai\Responses\Data\BooleanAnswer;
use Crustum\Ai\Responses\Data\FinishReason;
use Crustum\Ai\Responses\Data\GeneratedImage;
use Crustum\Ai\Responses\Data\ImageUsage;
use Crustum\Ai\Responses\Data\Meta;
use Crustum\Ai\Responses\Data\RankedDocument;
use Crustum\Ai\Responses\Data\RerankingUsage;
use Crustum\Ai\Responses\Data\Step;
use Crustum\Ai\Responses\Data\StoreFileCounts;
use Crustum\Ai\Responses\Data\TextUsage;
use Crustum\Ai\Responses\Data\TranscriptionUsage;
use Crustum\Ai\Responses\Data\Usage;
use Crustum\Ai\Responses\EmbeddingsResponse;
use Crustum\Ai\Responses\ImageResponse;
use Crustum\Ai\Responses\RerankingResponse;
use Crustum\Ai\Responses\StoredFileResponse;
use Crustum\Ai\Responses\StreamedAgentResponse;
use Crustum\Ai\Responses\TranscriptionResponse;
use Crustum\Ai\Store;
use Crustum\Ai\Streaming\Event\Error as StreamError;
use Crustum\Ai\Streaming\Event\StreamEnd;
use Crustum\Ai\Streaming\Event\StreamStart;
use Crustum\Ai\Streaming\Event\TextDelta;
use Crustum\AiObservability\Adapter\AgentEventAdapter;
use Crustum\AiObservability\Adapter\AiSdkEventAdapter;
use Crustum\AiObservability\Adapter\AiSdkEventAdapterRegistry;
use Crustum\AiObservability\Adapter\AudioEventAdapter;
use Crustum\AiObservability\Adapter\ClassificationEventAdapter;
use Crustum\AiObservability\Adapter\EmbeddingEventAdapter;
use Crustum\AiObservability\Adapter\ImageEventAdapter;
use Crustum\AiObservability\Adapter\ModelEventAdapter;
use Crustum\AiObservability\Adapter\ProviderEventAdapter;
use Crustum\AiObservability\Adapter\RerankEventAdapter;
use Crustum\AiObservability\Adapter\StepEventAdapter;
use Crustum\AiObservability\Adapter\ToolEventAdapter;
use Crustum\AiObservability\Adapter\TranscriptionEventAdapter;
use Crustum\AiObservability\Adapter\VectorStoreEventAdapter;
use Crustum\AiObservability\Data\EventRecorded;
use Crustum\AiObservability\Data\SpanFinished;
use Crustum\AiObservability\Data\SpanStarted;
use Crustum\AiObservability\Data\TraceFinished;
use Crustum\AiObservability\Data\TraceStarted;
use Crustum\AiObservability\Enum\SpanType;
use Crustum\AiObservability\Test\Fixture\ConversationalAgent;
use Crustum\AiObservability\Test\Fixture\WeatherTool;
use Crustum\AiObservability\Test\Support\AiObservabilityTestCase;
use DateInterval;
use Exception;
use ReflectionClass;
use RuntimeException;
use stdClass;

/**
 * AdapterEventTest
 *
 * Maps Cake AI SDK events to internal recording events.
 */
final class AdapterEventTest extends AiObservabilityTestCase
{
    /**
     * Test that agent start and completion events map to traces and spans.
     *
     * @return void
     */
    public function testMapsAgentStartAndCompletion(): void
    {
        $adapter = new AgentEventAdapter();
        $prompt = $this->agentPrompt();

        $started = $adapter->adapt(new PromptingAgent('trace-1', $prompt));
        $response = new AgentResponse(
            'trace-1',
            'It is sunny.',
            new TextUsage(10, 4, 0, 2, 1),
            new Meta('openai', 'gpt-test'),
        )->withSteps(collection([]));
        $finished = $adapter->adapt(new AgentPrompted('trace-1', $prompt, $response));

        $this->assertCount(2, $started);
        $this->assertInstanceOf(TraceStarted::class, $started[0]);
        $this->assertInstanceOf(SpanStarted::class, $started[1]);
        $this->assertSame(SpanType::Agent, $started[1]->type);
        $this->assertSame('What is the weather?', $started[1]->request['prompt']);
        $this->assertCount(2, $finished);
        $this->assertInstanceOf(SpanFinished::class, $finished[0]);
        $this->assertNull($finished[0]->usage);
        $this->assertInstanceOf(TraceFinished::class, $finished[1]);
    }

    /**
     * Test that a continued conversation rides along the start attributes.
     *
     * @return void
     */
    public function testCarriesConversationIdFromContinuedConversation(): void
    {
        $adapter = new AgentEventAdapter();
        $prompt = new AgentPrompt(
            new ConversationalAgent('conv-1'),
            'What is the weather?',
            [],
            $this->textProvider(),
            'gpt-test',
        );

        $started = $adapter->adapt(new PromptingAgent('trace-1', $prompt));

        $this->assertSame('conv-1', $started[0]->attributes['conversation_id']);
        $this->assertSame('conv-1', $started[1]->attributes['conversation_id']);
    }

    /**
     * Test that the finished event backfills the conversation from the response.
     *
     * New conversations have no id at prompt time, so the response is the
     * first reliable source.
     *
     * @return void
     */
    public function testBackfillsConversationIdFromResponse(): void
    {
        $adapter = new AgentEventAdapter();
        $prompt = $this->agentPrompt();

        $started = $adapter->adapt(new PromptingAgent('trace-1', $prompt));
        $this->assertArrayNotHasKey('conversation_id', $started[0]->attributes);

        $response = new AgentResponse(
            'trace-1',
            'It is sunny.',
            new TextUsage(10, 4, 0, 2, 1),
            new Meta('openai', 'gpt-test'),
        )->withSteps(collection([]));
        $response->withinConversation('conv-9');

        $finished = $adapter->adapt(new AgentPrompted('trace-1', $prompt, $response));

        $this->assertSame('conv-9', $finished[0]->attributes['conversation_id']);
        $this->assertSame('conv-9', $finished[1]->attributes['conversation_id']);
    }

    /**
     * Test that conversation-less runs carry no conversation attribute.
     *
     * @return void
     */
    public function testOmitsConversationIdWhenAbsent(): void
    {
        $adapter = new AgentEventAdapter();
        $prompt = $this->agentPrompt();
        $response = new AgentResponse(
            'trace-1',
            'It is sunny.',
            new TextUsage(10, 4, 0, 2, 1),
            new Meta('openai', 'gpt-test'),
        )->withSteps(collection([]));

        $finished = $adapter->adapt(new AgentPrompted('trace-1', $prompt, $response));

        $this->assertArrayNotHasKey('conversation_id', $finished[0]->attributes);
        $this->assertArrayNotHasKey('conversation_id', $finished[1]->attributes);
    }

    /**
     * Test that agent failures map to failed spans and traces.
     *
     * @return void
     */
    public function testMapsAgentFailure(): void
    {
        $adapter = new AgentEventAdapter();

        $adapted = $adapter->adapt(new AgentFailed(
            'trace-1',
            $this->agentPrompt(),
            new RuntimeException('Provider unavailable'),
        ));

        $this->assertCount(2, $adapted);
        $this->assertSame('failed', $adapted[0]->status->value);
        $this->assertSame('Provider unavailable', $adapted[0]->error?->message);
        $this->assertSame('failed', $adapted[1]->status->value);
    }

    /**
     * Test that failover maps without inventing an invocation id.
     *
     * @return void
     */
    public function testMapsFailoverWithoutInventingInvocationId(): void
    {
        $adapter = new AgentEventAdapter();
        $exception = new class ('Provider unavailable') extends Exception implements FailoverableException {
        };

        $adapted = $adapter->adapt(new AgentFailedOver(
            'trace-1',
            $this->createStub(Agent::class),
            $this->textProvider(),
            'gpt-test',
            $exception,
        ));

        $this->assertCount(1, $adapted);
        $this->assertInstanceOf(EventRecorded::class, $adapted[0]);
        $this->assertSame('trace-1', $adapted[0]->traceId);
        $this->assertSame('provider_failed_over', $adapted[0]->eventType);
    }

    /**
     * Test that non-agent provider failover maps without false correlation.
     *
     * @return void
     */
    public function testMapsProviderFailoverWithoutFalseCorrelation(): void
    {
        $adapted = new ProviderEventAdapter()->adapt(
            new ProviderFailedOver('openai', 'anthropic', new RuntimeException('Unavailable')),
        );

        $this->assertCount(1, $adapted);
        $this->assertInstanceOf(EventRecorded::class, $adapted[0]);
        $this->assertNull($adapted[0]->traceId);
        $this->assertSame('openai', $adapted[0]->payload['from']);
        $this->assertSame('anthropic', $adapted[0]->payload['to']);
    }

    /**
     * Test that model spans reconstruct from verified response steps.
     *
     * @return void
     */
    public function testReconstructsModelSpansFromSteps(): void
    {
        $prompt = $this->agentPrompt();
        $step = new Step(
            'It is sunny.',
            [],
            [],
            FinishReason::Stop,
            new TextUsage(10, 4, 2, null, 1),
            new Meta('openai', 'gpt-test'),
            '',
            [],
        );
        $response = new AgentResponse(
            'trace-1',
            'It is sunny.',
            new TextUsage(10, 4, 2, null, 1),
            new Meta('openai', 'gpt-test'),
        )->withSteps(collection([$step]));

        $adapted = new ModelEventAdapter()->adapt(new AgentPrompted('trace-1', $prompt, $response));

        $this->assertCount(2, $adapted);
        $this->assertInstanceOf(SpanStarted::class, $adapted[0]);
        $this->assertSame(SpanType::Model, $adapted[0]->type);
        $this->assertSame('trace-1', $adapted[0]->parentSpanId);
        $this->assertInstanceOf(SpanFinished::class, $adapted[1]);
        $this->assertSame(8, $adapted[1]->usage?->input);
        $this->assertSame(4, $adapted[1]->usage?->output);
        $this->assertSame(2, $adapted[1]->usage?->cachedInput);
        $this->assertSame(1, $adapted[1]->usage?->reasoning);
        $this->assertSame(14, $adapted[1]->usage?->total);
    }

    /**
     * Test that streaming model timing maps from completed stream events.
     *
     * @return void
     */
    public function testMapsStreamingModelTiming(): void
    {
        $events = new Collection([
            new StreamStart('start', 'openai', 'gpt-test', 1_700_000_000)->withInvocationId('trace-1'),
            new TextDelta('delta', 'message', 'Hello', 1_700_000_001)->withInvocationId('trace-1'),
            new StreamEnd('end', 'stop', new TextUsage(8, 3), 1_700_000_002)->withInvocationId('trace-1'),
        ]);
        $response = new StreamedAgentResponse('trace-1', $events, new Meta('openai', 'gpt-test'));

        $adapted = new ModelEventAdapter()->adapt(
            new AgentStreamed('trace-1', $this->agentPrompt(), $response),
        );

        $this->assertCount(5, $adapted);
        $this->assertSame(1_700_000_000, $adapted[0]->startedAt->getTimestamp());
        $this->assertNotNull($adapted[0]->attributes['first_token_at']);
        $this->assertSame(1_000, $adapted[0]->attributes['time_to_first_token_ms']);
        $this->assertInstanceOf(EventRecorded::class, $adapted[1]);
        $this->assertSame('stream_started', $adapted[1]->eventType);
        $this->assertSame('first_token_received', $adapted[2]->eventType);
        $this->assertSame(1_700_000_002, $adapted[3]->endedAt->getTimestamp());
        $this->assertSame(11, $adapted[3]->usage?->total);
        $this->assertSame('response_completed', $adapted[4]->eventType);
    }

    /**
     * Test that a failed stream maps without a terminal stream-end event.
     *
     * @return void
     */
    public function testMapsFailedStreamWithoutEnd(): void
    {
        $events = new Collection([
            new StreamStart('start', 'openai', 'gpt-test', 1_700_000_000)->withInvocationId('trace-1'),
            new StreamError('error', 'provider_error', 'Provider failed', false, 1_700_000_002)
                ->withInvocationId('trace-1'),
        ]);
        $response = new StreamedAgentResponse('trace-1', $events, new Meta('openai', 'gpt-test'));

        $adapted = new ModelEventAdapter()->adapt(
            new AgentStreamed('trace-1', $this->agentPrompt(), $response),
        );

        $this->assertCount(4, $adapted);
        $this->assertInstanceOf(SpanStarted::class, $adapted[0]);
        $this->assertInstanceOf(SpanFinished::class, $adapted[2]);
        $this->assertSame('failed', $adapted[2]->status->value);
        $this->assertSame(1_700_000_002, $adapted[2]->endedAt->getTimestamp());
        $this->assertNull($adapted[2]->usage);
        $this->assertSame('Provider failed', $adapted[2]->error?->message);
        $this->assertFalse($adapted[3]->payload['successful']);
    }

    /**
     * Test that tool start and completion map via the tool name resolver.
     *
     * @return void
     */
    public function testMapsToolStartAndCompletion(): void
    {
        $adapter = new ToolEventAdapter();
        $agent = $this->createStub(Agent::class);
        $tool = new WeatherTool();

        $started = $adapter->adapt(new InvokingTool('trace-1', 'tool-1', $agent, $tool, ['city' => 'Amman']));
        $finished = $adapter->adapt(new ToolInvoked('trace-1', 'tool-1', $agent, $tool, ['city' => 'Amman'], 'Sunny', 2.5));

        $this->assertInstanceOf(SpanStarted::class, $started[0]);
        $this->assertSame('WeatherTool', $started[0]->name);
        $this->assertSame(SpanType::Tool, $started[0]->type);
        $this->assertSame(['arguments' => ['city' => 'Amman']], $started[0]->request);
        $this->assertInstanceOf(SpanFinished::class, $finished[0]);
        $this->assertSame(['result' => 'Sunny'], $finished[0]->response);
    }

    /**
     * Test that tool failures map to failed spans.
     *
     * @return void
     */
    public function testMapsToolFailure(): void
    {
        $adapter = new ToolEventAdapter();

        $adapted = $adapter->adapt(new ToolFailed(
            'trace-1',
            'tool-1',
            $this->createStub(Agent::class),
            new WeatherTool(),
            ['city' => 'Amman'],
            new RuntimeException('Intentional workbench tool failure.'),
            2.5,
        ));

        $this->assertCount(1, $adapted);
        $this->assertSame('failed', $adapted[0]->status->value);
        $this->assertSame('Intentional workbench tool failure.', $adapted[0]->error?->message);
    }

    /**
     * Test that embedding events map without recording vectors.
     *
     * @return void
     */
    public function testMapsEmbeddingsWithoutVectors(): void
    {
        $provider = $this->provider();
        $prompt = new EmbeddingsPrompt(
            ['secret document'],
            1536,
            $this->createStub(EmbeddingProvider::class),
            'embed-test',
        );
        $adapter = new EmbeddingEventAdapter();

        $started = $adapter->adapt(new GeneratingEmbeddings('trace-1', $provider, 'embed-test', $prompt));
        $finished = $adapter->adapt(new EmbeddingsGenerated(
            'trace-1',
            $provider,
            'embed-test',
            $prompt,
            new EmbeddingsResponse([[0.1, 0.2]], new Usage(7, 0), new Meta('openai', 'embed-test')),
        ));

        $this->assertSame(SpanType::Embedding, $started[1]->type);
        $this->assertSame([
            'embedding_count' => 1,
            'vectors_recorded' => false,
        ], $finished[0]->response);
        $this->assertSame(7, $finished[0]->usage?->input);
        $this->assertFalse($finished[0]->usage?->outputApplicable);
    }

    /**
     * Test that concept operation failures map to failed spans and traces.
     *
     * @return void
     */
    public function testMapsConceptOperationFailures(): void
    {
        $provider = $this->provider();
        $exception = new RuntimeException('Provider unavailable.');

        $embeddingsPrompt = new EmbeddingsPrompt(
            ['secret document'],
            1536,
            $this->createStub(EmbeddingProvider::class),
            'embed-test',
        );
        $imagePrompt = new ImagePrompt(
            'A canary',
            [],
            '1:1',
            'high',
            $this->createStub(ImageProvider::class),
            'image-test',
        );
        $audioPrompt = new AudioPrompt(
            'Hello',
            'alloy',
            null,
            $this->createStub(AudioProvider::class),
            'audio-test',
        );
        $transcriptionPrompt = new TranscriptionPrompt(
            $this->createStub(TranscribableAudio::class),
            'en',
            false,
            $this->createStub(TranscriptionProvider::class),
            'transcribe-test',
        );
        $cohereProvider = $this->createStub(Provider::class);
        $cohereProvider->method('name')->willReturn('cohere');
        $rerankingPrompt = new RerankingPrompt(
            ['A', 'B'],
            'Query',
            1,
            $this->createStub(RerankingProvider::class),
            'rerank-test',
        );
        $classificationPrompt = new ClassificationPrompt(
            ['password' => 'private'],
            ['sensitive'],
            $this->createStub(ClassificationProvider::class),
            'classifier',
        );

        $cases = [
            [new EmbeddingEventAdapter()->adapt(new EmbeddingsFailed('t1', $provider, 'embed-test', $embeddingsPrompt, $exception))],
            [new ImageEventAdapter()->adapt(new ImageFailed('t2', $provider, 'image-test', $imagePrompt, $exception))],
            [new AudioEventAdapter()->adapt(new AudioFailed('t3', $provider, 'audio-test', $audioPrompt, $exception))],
            [new TranscriptionEventAdapter()->adapt(new TranscriptionFailed('t4', $provider, 'transcribe-test', $transcriptionPrompt, $exception))],
            [new RerankEventAdapter()->adapt(new RerankingFailed('t5', $cohereProvider, 'rerank-test', $rerankingPrompt, $exception))],
            [new ClassificationEventAdapter()->adapt(new ClassificationFailed('t6', $provider, 'classifier', $classificationPrompt, $exception))],
        ];

        foreach ($cases as [$adapted]) {
            $this->assertCount(2, $adapted);
            $this->assertInstanceOf(SpanFinished::class, $adapted[0]);
            $this->assertInstanceOf(TraceFinished::class, $adapted[1]);
            $this->assertSame('failed', $adapted[0]->status->value);
            $this->assertSame('failed', $adapted[1]->status->value);
            $this->assertSame('Provider unavailable.', $adapted[0]->error?->message);
            $this->assertSame('Provider unavailable.', $adapted[1]->error?->message);
        }

        $vectorAdapter = new VectorStoreEventAdapter();
        $vectorCases = [
            new StoringFileFailed('trace-1', $provider, Document::fromString('x', 'text/plain'), $exception),
            new CreatingStoreFailed('trace-1', $provider, 'Orders', null, new Collection([]), null, $exception),
            new AddingFileToStoreFailed('trace-1', $provider, 'store-1', 'file-1', $exception),
            new RemovingFileFromStoreFailed('trace-1', $provider, 'store-1', 'document-1', $exception),
        ];

        foreach ($vectorCases as $event) {
            $this->assertTrue($vectorAdapter->supports($event));

            $adapted = $vectorAdapter->adapt($event);

            $this->assertCount(2, $adapted);
            $this->assertSame('failed', $adapted[0]->status->value);
            $this->assertSame('failed', $adapted[1]->status->value);
            $this->assertSame('Provider unavailable.', $adapted[0]->error?->message);
        }
    }

    /**
     * Test that image events map without recording binary data.
     *
     * @return void
     */
    public function testMapsImagesWithoutBinary(): void
    {
        $provider = $this->provider();
        $prompt = new ImagePrompt(
            'A canary',
            [],
            '1:1',
            'high',
            $this->createStub(ImageProvider::class),
            'image-test',
        );
        $adapter = new ImageEventAdapter();

        $started = $adapter->adapt(new GeneratingImage('trace-1', $provider, 'image-test', $prompt));
        $finished = $adapter->adapt(new ImageGenerated(
            'trace-1',
            $provider,
            'image-test',
            $prompt,
            new ImageResponse(
                [new GeneratedImage(base64_encode('image'))],
                new ImageUsage(3, 2, imageInputTokens: 1, imageOutputTokens: 2),
                new Meta('openai', 'image-test'),
            ),
        ));

        $this->assertSame(SpanType::Image, $started[1]->type);
        $this->assertSame(['image_count' => 1], $finished[0]->response);
        $this->assertSame(5, $finished[0]->usage?->total);
        $this->assertSame(1, $finished[0]->attributes['image_input_tokens']);
        $this->assertSame(2, $finished[0]->attributes['image_output_tokens']);
    }

    /**
     * Test that audio events map without recording binary data.
     *
     * @return void
     */
    public function testMapsAudioWithoutBinary(): void
    {
        $provider = $this->provider();
        $prompt = new AudioPrompt('Hello', 'alloy', null, $this->createStub(AudioProvider::class), 'audio-test');
        $adapter = new AudioEventAdapter();

        $started = $adapter->adapt(new GeneratingAudio('trace-1', $provider, 'audio-test', $prompt));
        $finished = $adapter->adapt(new AudioGenerated(
            'trace-1',
            $provider,
            'audio-test',
            $prompt,
            new AudioResponse(base64_encode('audio'), new Usage(4, 2), new Meta('openai', 'audio-test'), 'audio/mp3'),
        ));

        $this->assertSame(SpanType::Audio, $started[1]->type);
        $this->assertSame('audio/mp3', $finished[0]->response['mime_type']);
        $this->assertFalse($finished[0]->response['audio_recorded']);
        $this->assertSame(6, $finished[0]->usage?->total);
    }

    /**
     * Test that transcription events map from verified response properties.
     *
     * @return void
     */
    public function testMapsTranscription(): void
    {
        $provider = $this->provider();
        $prompt = new TranscriptionPrompt(
            $this->createStub(TranscribableAudio::class),
            'en',
            false,
            $this->createStub(TranscriptionProvider::class),
            'transcribe-test',
        );
        $adapter = new TranscriptionEventAdapter();

        $started = $adapter->adapt(new GeneratingTranscription('trace-1', $provider, 'transcribe-test', $prompt));
        $finished = $adapter->adapt(new TranscriptionGenerated(
            'trace-1',
            $provider,
            'transcribe-test',
            $prompt,
            new TranscriptionResponse(
                'Hello',
                new Collection([]),
                new TranscriptionUsage(4, 2, audioSeconds: 1.5),
                new Meta('openai', 'transcribe-test'),
            ),
        ));

        $this->assertSame(SpanType::Transcription, $started[1]->type);
        $this->assertSame(['text' => 'Hello', 'segments_count' => 0], $finished[0]->response);
        $this->assertSame(6, $finished[0]->usage?->total);
        $this->assertSame(1.5, $finished[0]->attributes['audio_seconds']);
    }

    /**
     * Test that reranking events map to normalized arrays.
     *
     * @return void
     */
    public function testMapsReranking(): void
    {
        $provider = $this->createStub(Provider::class);
        $provider->method('name')->willReturn('cohere');
        $prompt = new RerankingPrompt(
            ['A', 'B'],
            'Query',
            1,
            $this->createStub(RerankingProvider::class),
            'rerank-test',
        );
        $adapter = new RerankEventAdapter();

        $started = $adapter->adapt(new Reranking('trace-1', $provider, 'rerank-test', $prompt));
        $finished = $adapter->adapt(new Reranked(
            'trace-1',
            $provider,
            'rerank-test',
            $prompt,
            new RerankingResponse(
                [new RankedDocument(1, 'B', 0.9)],
                new RerankingUsage(12, 1.0),
                new Meta('cohere', 'rerank-test'),
            ),
        ));

        $this->assertSame(SpanType::Rerank, $started[1]->type);
        $this->assertSame([
            ['index' => 1, 'document' => 'B', 'score' => 0.9],
        ], $finished[0]->response['results']);
        $this->assertSame(12, $finished[0]->usage?->total);
        $this->assertFalse($finished[0]->usage?->outputApplicable);
        $this->assertSame(1.0, $finished[0]->attributes['search_units']);
    }

    /**
     * Test that classification events map to model spans.
     *
     * @return void
     */
    public function testMapsClassification(): void
    {
        $provider = $this->provider();
        $prompt = new ClassificationPrompt(
            ['password' => 'private'],
            ['sensitive'],
            $this->createStub(ClassificationProvider::class),
            'classifier',
        );
        $adapter = new ClassificationEventAdapter();

        $started = $adapter->adapt(new Classifying('trace-1', $provider, 'classifier', $prompt));
        $finished = $adapter->adapt(new Classified(
            'trace-1',
            $provider,
            'classifier',
            $prompt,
            new ClassificationResponse(
                ['sensitive' => new BooleanAnswer(0.8)],
                new TextUsage(10, 2),
                new Meta('openai', 'classifier'),
            ),
        ));

        $this->assertSame(SpanType::Model, $started[1]->type);
        $this->assertArrayHasKey('answers', $finished[0]->response);
        $this->assertSame(12, $finished[0]->usage?->total);
    }

    /**
     * Test that vector store events map without file content.
     *
     * @return void
     */
    public function testMapsVectorStoreWithoutContent(): void
    {
        $provider = $this->provider();
        $file = Document::fromString('private document', 'text/plain')->as('orders.txt');
        $storeReflection = new ReflectionClass(Store::class);
        $store = $storeReflection->newInstanceWithoutConstructor();

        foreach (
            [
            'id' => 'store-1',
            'name' => 'Orders',
            'fileCounts' => new StoreFileCounts(1, 0, 0),
            'ready' => true,
            ] as $property => $value
        ) {
            $storeReflection->getProperty($property)->setValue($store, $value);
        }

        $adapter = new VectorStoreEventAdapter();
        $events = [
            new StoringFile('trace-1', $provider, $file),
            new FileStored('trace-1', $provider, $file, new StoredFileResponse('file-1')),
            new CreatingStore('trace-1', $provider, 'Orders', 'Order documents', new Collection(['file-1']), new DateInterval('P1D')),
            new StoreCreated('trace-1', $provider, 'Orders', 'Order documents', new Collection(['file-1']), new DateInterval('P1D'), $store),
            new AddingFileToStore('trace-1', $provider, 'store-1', 'file-1'),
            new FileAddedToStore('trace-1', $provider, 'store-1', 'file-1', 'document-1'),
            new RemovingFileFromStore('trace-1', $provider, 'store-1', 'document-1'),
            new FileRemovedFromStore('trace-1', $provider, 'store-1', 'document-1'),
            new FileDeleted('trace-1', $provider, 'file-1'),
            new StoreDeleted('trace-1', $provider, 'store-1'),
        ];

        foreach ($events as $event) {
            $this->assertTrue($adapter->supports($event));
            $this->assertNotEmpty($adapter->adapt($event));
        }

        $started = $adapter->adapt($events[0]);
        $deleted = $adapter->adapt($events[8]);

        $this->assertInstanceOf(SpanStarted::class, $started[1]);
        $this->assertSame(SpanType::VectorStore, $started[1]->type);
        $this->assertSame([
            'type' => $file::class,
            'name' => 'orders.txt',
            'mime_type' => 'text/plain',
        ], $started[1]->request['file']);
        $this->assertStringNotContainsString('private document', (string)json_encode($started));
        $this->assertCount(4, $deleted);
        $this->assertInstanceOf(TraceFinished::class, $deleted[3]);
    }

    /**
     * Test that step spans correlate across retries and reset on completion.
     *
     * @return void
     */
    public function testKeepsStepSpansSeparateAcrossRetries(): void
    {
        $adapter = new StepEventAdapter();
        $prompt = $this->agentPrompt();
        $start = fn(string $id): StartingStep => new StartingStep(
            $id,
            1,
            $prompt->agent,
            $prompt->provider,
            'gpt-test',
            false,
            [],
            null,
        );
        $fail = fn(string $id): StepFailed => new StepFailed(
            $id,
            1,
            $prompt->agent,
            $prompt->provider,
            'gpt-test',
            false,
            new RuntimeException('retry'),
            2,
        );

        $first = $adapter->adapt($start('trace-1'))[0];
        $other = $adapter->adapt($start('trace-2'))[0];
        $this->assertSame($first->spanId, $adapter->adapt($fail('trace-1'))[0]->spanId);

        $retry = $adapter->adapt($start('trace-1'))[0];
        $this->assertNotSame($first->spanId, $retry->spanId);
        $this->assertSame($other->spanId, $adapter->adapt($fail('trace-2'))[0]->spanId);
        $this->assertSame($retry->spanId, $adapter->adapt($fail('trace-1'))[0]->spanId);

        $adapter->adapt($start('trace-1'));
        $adapter->reset();
        $this->assertSame([], $adapter->adapt($fail('trace-1')));
    }

    /**
     * Test that the registry holds concept adapters and ignores unknown events.
     *
     * @return void
     */
    public function testRegistryHoldsConceptAdapters(): void
    {
        $registry = AiSdkEventAdapterRegistry::default();

        $this->assertContains(AgentEventAdapter::class, $registry->adapters());
        $this->assertContains(ProviderEventAdapter::class, $registry->adapters());
        $this->assertContains(ModelEventAdapter::class, $registry->adapters());
        $this->assertContains(ToolEventAdapter::class, $registry->adapters());
        $this->assertContains(EmbeddingEventAdapter::class, $registry->adapters());
        $this->assertContains(ImageEventAdapter::class, $registry->adapters());
        $this->assertContains(AudioEventAdapter::class, $registry->adapters());
        $this->assertContains(TranscriptionEventAdapter::class, $registry->adapters());
        $this->assertContains(RerankEventAdapter::class, $registry->adapters());
        $this->assertContains(ClassificationEventAdapter::class, $registry->adapters());
        $this->assertContains(VectorStoreEventAdapter::class, $registry->adapters());
        $this->assertContains(StepEventAdapter::class, $registry->adapters());
        $this->assertSame([], $registry->adapt(new stdClass()));
    }

    /**
     * Test that custom adapters register once.
     *
     * @return void
     */
    public function testRegistryRegistersCustomAdaptersOnce(): void
    {
        $adapter = new class implements AiSdkEventAdapter {
            /**
             * Check support.
             *
             * @param object $event Event.
             * @return bool Support flag.
             */
            public function supports(object $event): bool
            {
                return true;
            }

            /**
             * Adapt the event.
             *
             * @param object $event Event.
             * @return list<object> Adapted events.
             */
            public function adapt(object $event): array
            {
                return [];
            }
        };

        $registry = new AiSdkEventAdapterRegistry();
        $registry->register($adapter);
        $registry->register($adapter);

        $this->assertSame([$adapter::class], $registry->adapters());
    }

    /**
     * Build an agent prompt with mocked dependencies.
     *
     * @return \Crustum\Ai\Prompts\AgentPrompt Agent prompt.
     */
    private function agentPrompt(): AgentPrompt
    {
        return new AgentPrompt(
            $this->createStub(Agent::class),
            'What is the weather?',
            [],
            $this->textProvider(),
            'gpt-test',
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

    /**
     * Build a provider mock.
     *
     * @return \Crustum\Ai\Providers\Provider Provider.
     */
    private function provider(): Provider
    {
        $provider = $this->createStub(Provider::class);
        $provider->method('name')->willReturn('openai');

        return $provider;
    }
}
