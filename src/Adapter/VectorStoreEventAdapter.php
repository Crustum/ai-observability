<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Adapter;

use Crustum\Ai\Contracts\Files\StorableFile;
use Crustum\Ai\Event\AddingFileToStore;
use Crustum\Ai\Event\AddingFileToStoreFailed;
use Crustum\Ai\Event\CreatingStore;
use Crustum\Ai\Event\CreatingStoreFailed;
use Crustum\Ai\Event\FileAddedToStore;
use Crustum\Ai\Event\FileDeleted;
use Crustum\Ai\Event\FileRemovedFromStore;
use Crustum\Ai\Event\FileStored;
use Crustum\Ai\Event\RemovingFileFromStore;
use Crustum\Ai\Event\RemovingFileFromStoreFailed;
use Crustum\Ai\Event\StoreCreated;
use Crustum\Ai\Event\StoreDeleted;
use Crustum\Ai\Event\StoringFile;
use Crustum\Ai\Event\StoringFileFailed;
use Crustum\AiObservability\Adapter\Trait\MapsAiDataTrait;
use Crustum\AiObservability\Data\SpanFinished;
use Crustum\AiObservability\Data\SpanStarted;
use Crustum\AiObservability\Data\ThrowableData;
use Crustum\AiObservability\Data\TraceFinished;
use Crustum\AiObservability\Data\TraceStarted;
use Crustum\AiObservability\Enum\SpanStatus;
use Crustum\AiObservability\Enum\SpanType;
use Crustum\AiObservability\Enum\TraceStatus;
use DateInterval;

/**
 * VectorStoreEventAdapter
 *
 * Maps file and vector store events without recording file content.
 */
class VectorStoreEventAdapter implements AiSdkEventAdapter
{
    use MapsAiDataTrait;

    /**
     * Check whether the given event is supported.
     *
     * @param object $event SDK event.
     * @return bool True when the event can be adapted.
     */
    public function supports(object $event): bool
    {
        return $event instanceof StoringFile
            || $event instanceof FileStored
            || $event instanceof StoringFileFailed
            || $event instanceof CreatingStore
            || $event instanceof StoreCreated
            || $event instanceof CreatingStoreFailed
            || $event instanceof AddingFileToStore
            || $event instanceof FileAddedToStore
            || $event instanceof AddingFileToStoreFailed
            || $event instanceof RemovingFileFromStore
            || $event instanceof FileRemovedFromStore
            || $event instanceof RemovingFileFromStoreFailed
            || $event instanceof FileDeleted
            || $event instanceof StoreDeleted;
    }

    /**
     * Adapt the given event to internal events.
     *
     * @param object $event SDK event.
     * @return list<object> Internal events.
     */
    public function adapt(object $event): array
    {
        return match (true) {
            $event instanceof StoringFile => $this->started(
                $event->invocationId,
                'Store file',
                'vector_store.file.store',
                $event->provider->name(),
                ['file' => $this->fileMetadata($event->file)],
            ),
            $event instanceof FileStored => $this->finished(
                $event->invocationId,
                $event->provider->name(),
                ['file_id' => $event->response->id()],
            ),
            $event instanceof CreatingStore => $this->started(
                $event->invocationId,
                'Create vector store',
                'vector_store.create',
                $event->provider->name(),
                [
                    'name' => $event->name,
                    'description' => $event->description,
                    'file_ids' => $event->fileIds->toList(),
                    'expires_when_idle_for' => $this->interval($event->expiresWhenIdleFor),
                ],
            ),
            $event instanceof StoreCreated => $this->finished(
                $event->invocationId,
                $event->provider->name(),
                [
                    'store_id' => $event->store->id,
                    'name' => $event->store->name,
                    'ready' => $event->store->ready,
                    'file_counts' => $event->store->fileCounts->toArray(),
                ],
            ),
            $event instanceof AddingFileToStore => $this->started(
                $event->invocationId,
                'Add file to vector store',
                'vector_store.file.add',
                $event->provider->name(),
                [
                    'store_id' => $event->storeId,
                    'file_id' => $event->fileId,
                ],
            ),
            $event instanceof FileAddedToStore => $this->finished(
                $event->invocationId,
                $event->provider->name(),
                [
                    'store_id' => $event->storeId,
                    'file_id' => $event->fileId,
                    'document_id' => $event->documentId,
                ],
            ),
            $event instanceof RemovingFileFromStore => $this->started(
                $event->invocationId,
                'Remove file from vector store',
                'vector_store.file.remove',
                $event->provider->name(),
                [
                    'store_id' => $event->storeId,
                    'document_id' => $event->documentId,
                ],
            ),
            $event instanceof FileRemovedFromStore => $this->finished(
                $event->invocationId,
                $event->provider->name(),
                [
                    'store_id' => $event->storeId,
                    'document_id' => $event->documentId,
                ],
            ),
            $event instanceof FileDeleted => $this->instant(
                $event->invocationId,
                'Delete stored file',
                'vector_store.file.delete',
                $event->provider->name(),
                ['file_id' => $event->fileId],
            ),
            $event instanceof StoreDeleted => $this->instant(
                $event->invocationId,
                'Delete vector store',
                'vector_store.delete',
                $event->provider->name(),
                ['store_id' => $event->storeId],
            ),
            $event instanceof StoringFileFailed => $this->failure(
                $event->invocationId,
                $event->provider->name(),
                'vector_store.file.store',
                ThrowableData::fromThrowable($event->exception),
            ),
            $event instanceof CreatingStoreFailed => $this->failure(
                $event->invocationId,
                $event->provider->name(),
                'vector_store.create',
                ThrowableData::fromThrowable($event->exception),
            ),
            $event instanceof AddingFileToStoreFailed => $this->failure(
                $event->invocationId,
                $event->provider->name(),
                'vector_store.file.add',
                ThrowableData::fromThrowable($event->exception),
            ),
            $event instanceof RemovingFileFromStoreFailed => $this->failure(
                $event->invocationId,
                $event->provider->name(),
                'vector_store.file.remove',
                ThrowableData::fromThrowable($event->exception),
            ),
            default => [],
        };
    }

    /**
     * Build the started trace and span for the given operation.
     *
     * @param string $invocationId Invocation identifier.
     * @param string $name Operation name.
     * @param string $operation Operation key.
     * @param string $provider Provider name.
     * @param array<string, mixed> $request Request payload.
     * @return list<object> Internal events.
     */
    private function started(
        string $invocationId,
        string $name,
        string $operation,
        string $provider,
        array $request,
    ): array {
        $now = $this->now();
        $attributes = ['provider' => $provider, 'operation' => $operation];

        return [
            new TraceStarted($invocationId, $invocationId, $name, $now, $attributes),
            new SpanStarted(
                $invocationId,
                $invocationId,
                null,
                SpanType::VectorStore,
                $name,
                $now,
                $request,
                $attributes,
            ),
        ];
    }

    /**
     * Build the finished span and trace for the given operation.
     *
     * @param string $invocationId Invocation identifier.
     * @param string $provider Provider name.
     * @param array<string, mixed> $response Response payload.
     * @return list<object> Internal events.
     */
    private function finished(
        string $invocationId,
        string $provider,
        array $response,
    ): array {
        $now = $this->now();

        return [
            new SpanFinished(
                $invocationId,
                $invocationId,
                $now,
                SpanStatus::Successful,
                $response,
                attributes: ['provider' => $provider],
            ),
            new TraceFinished($invocationId, $now, TraceStatus::Successful),
        ];
    }

    /**
     * Build the failed span and trace for the given operation.
     *
     * @param string $invocationId Invocation identifier.
     * @param string $provider Provider name.
     * @param string $operation Operation key.
     * @param \Crustum\AiObservability\Data\ThrowableData $error Failure data.
     * @return list<object> Internal events.
     */
    private function failure(
        string $invocationId,
        string $provider,
        string $operation,
        ThrowableData $error,
    ): array {
        $now = $this->now();
        $attributes = ['provider' => $provider, 'operation' => $operation];

        return [
            new SpanFinished(
                $invocationId,
                $invocationId,
                $now,
                SpanStatus::Failed,
                error: $error,
                attributes: $attributes,
            ),
            new TraceFinished($invocationId, $now, TraceStatus::Failed, $error, attributes: $attributes),
        ];
    }

    /**
     * Build the full instant trace for the given operation.
     *
     * @param string $invocationId Invocation identifier.
     * @param string $name Operation name.
     * @param string $operation Operation key.
     * @param string $provider Provider name.
     * @param array<string, mixed> $response Response payload.
     * @return list<object> Internal events.
     */
    private function instant(
        string $invocationId,
        string $name,
        string $operation,
        string $provider,
        array $response,
    ): array {
        return [
            ...$this->started(
                $invocationId,
                $name,
                $operation,
                $provider,
                [],
            ),
            ...$this->finished($invocationId, $provider, $response),
        ];
    }

    /**
     * Describe the given file without its content.
     *
     * @param \Crustum\Ai\Contracts\Files\StorableFile $file Stored file.
     * @return array<string, string|null> File metadata.
     */
    private function fileMetadata(StorableFile $file): array
    {
        return [
            'type' => $file::class,
            'name' => $file->name(),
            'mime_type' => $file->mimeType(),
        ];
    }

    /**
     * Format the given interval.
     *
     * @param \DateInterval|null $interval Idle expiry interval.
     * @return string|null Formatted interval, or null when missing.
     */
    private function interval(?DateInterval $interval): ?string
    {
        return $interval?->format('P%yY%mM%dDT%hH%iM%sS');
    }
}
