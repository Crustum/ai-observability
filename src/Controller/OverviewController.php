<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Controller;

use Cake\Chronos\Chronos;
use Cake\Datasource\EntityInterface;
use Cake\Http\Response;
use Cake\ORM\Query\SelectQuery;

/**
 * Dashboard overview: today metrics, top lists, recent failures.
 */
class OverviewController extends AiObservabilityController
{
    /**
     * Show today's aggregate metrics.
     *
     * @return \Cake\Http\Response
     */
    public function index(): Response
    {
        $today = Chronos::now()->startOfDay();
        $traces = $this->getTableLocator()->get('Crustum/AiObservability.Traces');
        $daily = fn(): SelectQuery => $traces->find()->where(['started_at >=' => $today]);

        $traceCount = $daily()->count();
        $failureCount = $daily()->where(['status' => 'failed'])->count();
        $pricedTraceCount = $daily()->whereNotNull('estimated_cost')->count();
        $currency = $this->singleCurrency($daily, $pricedTraceCount);
        $durations = $this->durationMetrics($daily);

        return $this->json([
            'data' => [
                'metrics' => [
                    'trace_count' => $traceCount,
                    'failure_count' => $failureCount,
                    'failure_rate' => $traceCount > 0
                        ? round($failureCount / $traceCount * 100, 1)
                        : 0.0,
                    'total_tokens' => $this->nullableIntegerSum($daily, 'total_tokens'),
                    'estimated_cost' => $currency !== null
                        ? $this->decimalString($this->currencySum($daily, $currency))
                        : null,
                    'currency' => $currency,
                    'average_duration_ms' => $durations['average'],
                    'p95_duration_ms' => $durations['p95'],
                ],
                'top_agents' => $this->topAgents($today),
                'top_models' => $this->topModels($today),
                'top_tools' => $this->topTools($today),
                'recent_failures' => $this->recentFailures(),
            ],
        ]);
    }

    /**
     * Resolve the single priced currency, or null when mixed or missing data.
     *
     * @param callable(): \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $daily Daily traces query factory.
     * @param int $pricedTraceCount Priced trace count.
     * @return string|null Currency code, or null when ambiguous.
     */
    protected function singleCurrency(callable $daily, int $pricedTraceCount): ?string
    {
        if ($pricedTraceCount === 0) {
            return null;
        }

        $currencies = $daily()
            ->select(['currency'])
            ->whereNotNull('estimated_cost')
            ->whereNotNull('currency')
            ->distinct()
            ->all()
            ->extract('currency')
            ->toList();

        if (count($currencies) !== 1 || ! is_string($currencies[0])) {
            return null;
        }

        $withoutCurrency = $daily()
            ->whereNotNull('estimated_cost')
            ->whereNull('currency')
            ->count();

        return $withoutCurrency > 0 ? null : $currencies[0];
    }

    /**
     * Sum today's estimated cost for the given currency.
     *
     * @param callable(): \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $daily Daily traces query factory.
     * @param string $currency Currency code.
     * @return mixed Summed cost.
     */
    protected function currencySum(callable $daily, string $currency): mixed
    {
        $query = $daily()->where(['currency' => $currency]);
        $row = $query
            ->select(['cost' => $query->func()->sum('estimated_cost')])
            ->first();

        return $row instanceof EntityInterface ? $row->get('cost') : null;
    }

    /**
     * Sum the given column, or null when no row carries a value.
     *
     * @param callable(): \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $daily Daily traces query factory.
     * @param string $column Column name.
     * @return int|null Column sum, or null when unvalued.
     */
    protected function nullableIntegerSum(callable $daily, string $column): ?int
    {
        if ($daily()->whereNotNull($column)->count() === 0) {
            return null;
        }

        $query = $daily();
        $row = $query
            ->select(['total' => $query->func()->sum($column)])
            ->first();

        return $row instanceof EntityInterface && $row->get('total') !== null
            ? (int)$row->get('total')
            : null;
    }

    /**
     * Average and p95 durations for today's traces.
     *
     * @param callable(): \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $daily Daily traces query factory.
     * @return array{average: int|null, p95: int|null} Duration metrics.
     */
    protected function durationMetrics(callable $daily): array
    {
        $durations = $daily()->whereNotNull('duration_ms');
        $count = (clone $durations)->count();

        if ($count === 0) {
            return ['average' => null, 'p95' => null];
        }

        $averageQuery = clone $durations;
        $averageRow = $averageQuery
            ->select(['average' => $averageQuery->func()->avg('duration_ms')])
            ->first();
        $average = $averageRow instanceof EntityInterface ? $averageRow->get('average') : null;
        $row = (clone $durations)
            ->orderByAsc('duration_ms')
            ->offset(max(0, (int)ceil($count * 0.95) - 1))
            ->first();

        return [
            'average' => is_numeric($average) ? (int)round((float)$average) : null,
            'p95' => $row instanceof EntityInterface && is_numeric($row->get('duration_ms'))
                ? (int)$row->get('duration_ms')
                : null,
        ];
    }

    /**
     * Top agents by today's trace count.
     *
     * @param \Cake\Chronos\Chronos $today Start of today.
     * @return array<int, array<string, mixed>> Top agents.
     */
    protected function topAgents(Chronos $today): array
    {
        $traces = $this->getTableLocator()->get('Crustum/AiObservability.Traces');
        $query = $traces->find();
        $rows = $query
            ->select([
                'name' => 'agent_class',
                'trace_count' => $query->func()->count('*'),
                'total_tokens' => $query->func()->sum('total_tokens'),
            ])
            ->where(['started_at >=' => $today])
            ->whereNotNull('agent_class')
            ->groupBy('agent_class')
            ->orderByDesc('trace_count')
            ->limit(5)
            ->all()
            ->toList();

        return array_map(
            fn(EntityInterface $row): array => [
                'name' => $row->get('name'),
                'trace_count' => (int)$row->get('trace_count'),
                'total_tokens' => $row->get('total_tokens') === null
                    ? null
                    : (int)$row->get('total_tokens'),
            ],
            $rows,
        );
    }

    /**
     * Top models by today's trace count.
     *
     * @param \Cake\Chronos\Chronos $today Start of today.
     * @return array<int, array<string, mixed>> Top models.
     */
    protected function topModels(Chronos $today): array
    {
        $traces = $this->getTableLocator()->get('Crustum/AiObservability.Traces');
        $query = $traces->find();
        $rows = $query
            ->select([
                'name' => 'model',
                'provider' => 'provider',
                'trace_count' => $query->func()->count('*'),
                'total_tokens' => $query->func()->sum('total_tokens'),
            ])
            ->where(['started_at >=' => $today])
            ->whereNotNull('model')
            ->groupBy(['provider', 'model'])
            ->orderByDesc('trace_count')
            ->limit(5)
            ->all()
            ->toList();

        return array_map(
            fn(EntityInterface $row): array => [
                'name' => $row->get('name'),
                'provider' => $row->get('provider'),
                'trace_count' => (int)$row->get('trace_count'),
                'total_tokens' => $row->get('total_tokens') === null
                    ? null
                    : (int)$row->get('total_tokens'),
            ],
            $rows,
        );
    }

    /**
     * Top tools by today's span count.
     *
     * @param \Cake\Chronos\Chronos $today Start of today.
     * @return array<int, array<string, mixed>> Top tools.
     */
    protected function topTools(Chronos $today): array
    {
        $spans = $this->getTableLocator()->get('Crustum/AiObservability.Spans');
        $query = $spans->find();
        $rows = $query
            ->select([
                'name' => 'name',
                'call_count' => $query->func()->count('*'),
            ])
            ->where(['started_at >=' => $today])
            ->whereInList('type', ['tool', 'mcp'])
            ->groupBy('name')
            ->orderByDesc('call_count')
            ->limit(5)
            ->all()
            ->toList();

        return array_map(
            fn(EntityInterface $row): array => [
                'name' => $row->get('name'),
                'call_count' => (int)$row->get('call_count'),
            ],
            $rows,
        );
    }

    /**
     * Five most recent failed traces.
     *
     * @return array<int, array<string, mixed>> Recent failures.
     */
    protected function recentFailures(): array
    {
        $traces = $this->getTableLocator()->get('Crustum/AiObservability.Traces');
        $rows = $traces->find()
            ->select([
                'trace_id',
                'name',
                'agent_class',
                'provider',
                'model',
                'duration_ms',
                'started_at',
            ])
            ->where(['status' => 'failed'])
            ->orderByDesc('started_at')
            ->limit(5)
            ->all()
            ->toList();

        return array_map(
            fn(EntityInterface $trace): array => [
                'trace_id' => $trace->get('trace_id'),
                'name' => $trace->get('name'),
                'agent_class' => $trace->get('agent_class'),
                'provider' => $trace->get('provider'),
                'model' => $trace->get('model'),
                'duration_ms' => $trace->get('duration_ms'),
                'started_at' => $trace->get('started_at') instanceof Chronos
                    ? $trace->get('started_at')->toIso8601String()
                    : null,
            ],
            $rows,
        );
    }

    /**
     * Normalize a numeric sum to its shortest decimal string.
     *
     * @param mixed $value Summed value.
     * @return string|null Decimal string, or null when not numeric.
     */
    protected function decimalString(mixed $value): ?string
    {
        if (! is_numeric($value)) {
            return null;
        }

        $normalized = (string)$value;

        if (str_contains($normalized, '.')) {
            $normalized = rtrim(rtrim($normalized, '0'), '.');
        }

        return $normalized === '' || $normalized === '-0'
            ? '0'
            : $normalized;
    }
}
