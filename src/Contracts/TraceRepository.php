<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Contracts;

use Cake\Chronos\Chronos;

/**
 * Maintains stored traces, spans, and events.
 */
interface TraceRepository
{
    /**
     * Delete records older than the given cutoff in bounded chunks.
     *
     * @param \Cake\Chronos\Chronos $cutoff Records older than this are pruned.
     * @param int $chunkSize Rows per chunk.
     * @return int Number of pruned traces.
     */
    public function pruneBefore(Chronos $cutoff, int $chunkSize = 500): int;

    /**
     * Delete all stored records in bounded chunks.
     *
     * @param int $chunkSize Rows per chunk.
     * @return int Number of cleared traces.
     */
    public function clear(int $chunkSize = 500): int;

    /**
     * Recover stale running traces older than the given cutoff.
     *
     * @param \Cake\Chronos\Chronos $cutoff Traces running longer than this are recovered.
     * @param int $chunkSize Rows per chunk.
     * @return array{traces: int, spans: int} Recovered record counts.
     */
    public function recoverStaleBefore(
        Chronos $cutoff,
        int $chunkSize = 500,
    ): array;
}
