<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Repositories;

use Cake\Chronos\Chronos;
use Cake\ORM\Query\SelectQuery;
use Crustum\AiObservability\Contracts\TraceRepository;
use Crustum\AiObservability\Model\Table\ObservatoryEventsTable;
use Crustum\AiObservability\Model\Table\SpansTable;
use Crustum\AiObservability\Model\Table\TracesTable;

/**
 * DatabaseTraceRepository
 *
 * Prunes, clears, and recovers stored traces in bounded chunks.
 */
final readonly class DatabaseTraceRepository implements TraceRepository
{
    /**
     * Constructor
     *
     * @param \Crustum\AiObservability\Model\Table\TracesTable $traces Traces table.
     * @param \Crustum\AiObservability\Model\Table\SpansTable $spans Spans table.
     * @param \Crustum\AiObservability\Model\Table\ObservatoryEventsTable $events Events table.
     */
    public function __construct(
        private TracesTable $traces,
        private SpansTable $spans,
        private ObservatoryEventsTable $events,
    ) {
    }

    /**
     * Delete traces started before the given cutoff in bounded chunks.
     *
     * @param \Cake\Chronos\Chronos $cutoff Records older than this are pruned.
     * @param int $chunkSize Rows per chunk.
     * @return int Number of pruned traces.
     */
    public function pruneBefore(Chronos $cutoff, int $chunkSize = 500): int
    {
        return $this->deleteInChunks(
            fn(): SelectQuery => $this->traces->find()
                ->where(['started_at <' => $cutoff])
                ->orderByAsc('started_at')
                ->orderByAsc('trace_id'),
            $chunkSize,
        );
    }

    /**
     * Delete all stored traces in bounded chunks.
     *
     * @param int $chunkSize Rows per chunk.
     * @return int Number of cleared traces.
     */
    public function clear(int $chunkSize = 500): int
    {
        return $this->deleteInChunks(
            fn(): SelectQuery => $this->traces->find()->orderByAsc('trace_id'),
            $chunkSize,
        );
    }

    /**
     * Recover stale running traces and spans older than the given cutoff.
     *
     * @param \Cake\Chronos\Chronos $cutoff Traces running longer than this are recovered.
     * @param int $chunkSize Rows per chunk.
     * @return array{traces: int, spans: int} Recovered record counts.
     */
    public function recoverStaleBefore(
        Chronos $cutoff,
        int $chunkSize = 500,
    ): array {
        $chunkSize = max(1, $chunkSize);
        $now = Chronos::now();
        $recoveredSpans = 0;
        $recoveredTraces = 0;

        do {
            $spanIds = $this->spans->find()
                ->select(['id'])
                ->where(['status' => 'running', 'started_at <' => $cutoff])
                ->orderByAsc('started_at')
                ->orderByAsc('id')
                ->limit($chunkSize)
                ->all()
                ->extract('id')
                ->toList();

            if ($spanIds === []) {
                break;
            }

            $recoveredSpans += $this->traces->getConnection()->transactional(function () use ($spanIds, $now): int {
                $spans = $this->spans->find()
                    ->where(['id IN' => $spanIds, 'status' => 'running'])
                    ->all()
                    ->toList();

                foreach ($spans as $span) {
                    $span = $this->spans->patchEntity($span, [
                        'status' => 'cancelled',
                        'ended_at' => $now,
                        'duration_ms' => $span->get('started_at') === null
                            ? null
                            : (int)round($this->elapsedMilliseconds($span->get('started_at'), $now)),
                        'metadata' => [
                            ...($span->get('metadata') ?? []),
                            'stale_recovery' => [
                                'recovered_at' => $now->format('Y-m-d\TH:i:sP'),
                                'reason' => 'incomplete_operation',
                            ],
                        ],
                    ]);
                    $this->spans->save($span);
                }

                return count($spans);
            });
        } while (true);

        do {
            $traceIds = $this->traces->find()
                ->select(['trace_id'])
                ->where(['status' => 'running', 'started_at <' => $cutoff])
                ->orderByAsc('started_at')
                ->orderByAsc('trace_id')
                ->limit($chunkSize)
                ->all()
                ->extract('trace_id')
                ->toList();

            if ($traceIds === []) {
                break;
            }

            $recoveredTraces += $this->traces->getConnection()->transactional(function () use ($traceIds, $now): int {
                $traces = $this->traces->find()
                    ->where(['trace_id IN' => $traceIds, 'status' => 'running'])
                    ->all()
                    ->toList();

                foreach ($traces as $trace) {
                    $trace = $this->traces->patchEntity($trace, [
                        'status' => 'cancelled',
                        'ended_at' => $now,
                        'duration_ms' => $trace->get('started_at') === null
                            ? null
                            : (int)round($this->elapsedMilliseconds($trace->get('started_at'), $now)),
                        'metadata' => [
                            ...($trace->get('metadata') ?? []),
                            'stale_recovery' => [
                                'recovered_at' => $now->format('Y-m-d\TH:i:sP'),
                                'reason' => 'incomplete_trace',
                            ],
                        ],
                    ]);
                    $this->traces->save($trace);
                }

                return count($traces);
            });
        } while (true);

        return [
            'traces' => $recoveredTraces,
            'spans' => $recoveredSpans,
        ];
    }

    /**
     * Delete traces selected by the given query in bounded chunks.
     *
     * @param callable(): \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query Trace selection query factory.
     * @param int $chunkSize Rows per chunk.
     * @return int Number of deleted traces.
     */
    private function deleteInChunks(callable $query, int $chunkSize): int
    {
        $chunkSize = max(1, $chunkSize);
        $deleted = 0;

        do {
            $traceIds = $query()
                ->select(['trace_id'])
                ->limit($chunkSize)
                ->all()
                ->extract('trace_id')
                ->map(fn(mixed $traceId): string => (string)$traceId)
                ->toList();

            if ($traceIds === []) {
                break;
            }

            $deleted += $this->traces->getConnection()->transactional(function () use ($traceIds): int {
                $this->events->deleteQuery()->where(['trace_id IN' => $traceIds])->execute();
                $this->spans->deleteQuery()->where(['trace_id IN' => $traceIds])->execute();

                return $this->traces->deleteQuery()->where(['trace_id IN' => $traceIds])->execute()->rowCount();
            });
        } while (true);

        return $deleted;
    }

    /**
     * Measure the absolute elapsed milliseconds between two timestamps.
     *
     * @param \Cake\Chronos\Chronos $start Start timestamp.
     * @param \Cake\Chronos\Chronos $end End timestamp.
     * @return float Elapsed milliseconds.
     */
    private function elapsedMilliseconds(Chronos $start, Chronos $end): float
    {
        return abs(
            ((float)$end->format('U.u') - (float)$start->format('U.u')) * 1000,
        );
    }
}
