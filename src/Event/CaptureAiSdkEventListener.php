<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Event;

use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Event\EventListenerInterface;
use Cake\Log\Log;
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
use Crustum\Ai\Event\StepCompleted;
use Crustum\Ai\Event\StepFailed;
use Crustum\Ai\Event\StoreCreated;
use Crustum\Ai\Event\StoreDeleted;
use Crustum\Ai\Event\StoringFile;
use Crustum\Ai\Event\StoringFileFailed;
use Crustum\Ai\Event\StreamingAgent;
use Crustum\Ai\Event\ToolApprovalRequested;
use Crustum\Ai\Event\ToolApprovalResolved;
use Crustum\Ai\Event\ToolFailed;
use Crustum\Ai\Event\ToolInvoked;
use Crustum\Ai\Event\TranscriptionFailed;
use Crustum\Ai\Event\TranscriptionGenerated;
use Crustum\AiObservability\Adapter\AiSdkEventAdapterRegistry;
use Crustum\AiObservability\Contracts\Recorder;
use Throwable;

/**
 * CaptureAiSdkEventListener
 *
 * Forwards Cake AI SDK events to the recording pipeline.
 */
class CaptureAiSdkEventListener implements EventListenerInterface
{
    /**
     * @var list<class-string>
     */
    private const array SUBSCRIBED_EVENTS = [
        PromptingAgent::class,
        StreamingAgent::class,
        AgentPrompted::class,
        AgentStreamed::class,
        AgentFailed::class,
        AgentFailedOver::class,
        ToolApprovalRequested::class,
        ToolApprovalResolved::class,
        StartingStep::class,
        StepCompleted::class,
        StepFailed::class,
        InvokingTool::class,
        ToolInvoked::class,
        ToolFailed::class,
        GeneratingEmbeddings::class,
        EmbeddingsGenerated::class,
        EmbeddingsFailed::class,
        GeneratingImage::class,
        ImageGenerated::class,
        ImageFailed::class,
        GeneratingAudio::class,
        AudioGenerated::class,
        AudioFailed::class,
        GeneratingTranscription::class,
        TranscriptionGenerated::class,
        TranscriptionFailed::class,
        Reranking::class,
        Reranked::class,
        RerankingFailed::class,
        Classifying::class,
        Classified::class,
        ClassificationFailed::class,
        StoringFile::class,
        FileStored::class,
        StoringFileFailed::class,
        CreatingStore::class,
        StoreCreated::class,
        CreatingStoreFailed::class,
        AddingFileToStore::class,
        FileAddedToStore::class,
        AddingFileToStoreFailed::class,
        RemovingFileFromStore::class,
        FileRemovedFromStore::class,
        RemovingFileFromStoreFailed::class,
        FileDeleted::class,
        StoreDeleted::class,
        ProviderFailedOver::class,
    ];

    /**
     * Constructor
     *
     * @param \Crustum\AiObservability\Adapter\AiSdkEventAdapterRegistry $adapters Adapter registry.
     * @param \Crustum\AiObservability\Contracts\Recorder $recorder Recording pipeline.
     */
    public function __construct(
        private readonly AiSdkEventAdapterRegistry $adapters,
        private readonly Recorder $recorder,
    ) {
    }

    /**
     * Handle the given SDK event.
     *
     * @param object $event SDK event.
     * @return void
     */
    public function handle(object $event): void
    {
        try {
            $adapted = $this->adapters->adapt($event);
        } catch (Throwable $throwable) {
            $this->debug($throwable, $event);

            return;
        }

        foreach ($adapted as $internalEvent) {
            try {
                $this->recorder->record($internalEvent);
            } catch (Throwable $throwable) {
                $this->debug($throwable, $event);
            }
        }
    }

    /**
     * Map subscribed SDK event names to the Cake event handler.
     *
     * @return array<string, string> Event names keyed to handler methods.
     */
    public function implementedEvents(): array
    {
        $events = [];

        foreach (self::SUBSCRIBED_EVENTS as $class) {
            if (!class_exists($class)) {
                continue;
            }

            $events[$class::eventName()] = 'handleCakeEvent';
        }

        return $events;
    }

    /**
     * Handle the given Cake event, which itself is the SDK event.
     *
     * @param \Cake\Event\EventInterface<object> $event Cake event.
     * @return void
     */
    public function handleCakeEvent(EventInterface $event): void
    {
        $this->handle($event);
    }

    /**
     * Log the given capture failure when debug is enabled.
     *
     * @param \Throwable $throwable Capture failure.
     * @param object $event SDK event.
     * @return void
     */
    private function debug(Throwable $throwable, object $event): void
    {
        if (! Configure::read('AiObservability.debug')) {
            return;
        }

        Log::debug('AI Observability failed to capture an SDK event.', [
            'sdk_event' => $event::class,
            'exception' => $throwable,
        ]);
    }
}
