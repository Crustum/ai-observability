<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Contracts;

/**
 * Queries stored traces for the dashboard.
 */
interface TraceQueryRepository
{
    /**
     * Paginate stored traces by the given filters.
     *
     * @param array<string, mixed> $filters Search filters.
     * @return array{
     *     data: list<array<string, mixed>>,
     *     meta: array<string, mixed>
     * } Paginated traces and metadata.
     */
    public function paginate(array $filters): array;

    /**
     * Find a stored trace with its spans and events.
     *
     * @param string $traceId Trace identifier.
     * @return array<string, mixed>|null Trace payload, or null when missing.
     */
    public function find(string $traceId): ?array;

    /**
     * Paginate stored conversations (traces grouped by conversation id).
     *
     * @param array<string, mixed> $filters Search filters.
     * @return array{
     *     data: list<array<string, mixed>>,
     *     meta: array<string, mixed>
     * } Paginated conversations and metadata.
     */
    public function paginateConversations(array $filters): array;

    /**
     * Find a stored conversation with its turns in chronological order.
     *
     * @param string $conversationId Conversation identifier.
     * @param array<string, mixed> $filters Search filters narrowing the turns.
     * @return array<string, mixed>|null Conversation payload, or null when missing.
     */
    public function findConversation(string $conversationId, array $filters = []): ?array;
}
