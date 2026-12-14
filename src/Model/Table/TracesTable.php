<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Model\Table;

use Cake\Chronos\Chronos;
use Cake\Database\Driver\Mysql;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Query\SelectQuery;
use Crustum\AiObservability\Model\Entity\Trace;

/**
 * TracesTable
 *
 * Persists AI operation traces.
 *
 * @property \Crustum\AiObservability\Model\Table\SpansTable $Spans
 */
class TracesTable extends ObservabilityTable
{
    /**
     * Initialize the table.
     *
     * @param array<string, mixed> $config Table configuration.
     * @return void
     */
    public function initialize(array $config): void
    {
        parent::initialize($config);

        $this->setTable('ai_observatory_traces');
        $this->setPrimaryKey('id');
        $this->setEntityClass(Trace::class);
        $this->addBehavior('Timestamp', [
            'events' => [
                'Model.beforeSave' => [
                    'created_at' => 'new',
                    'updated_at' => 'always',
                ],
            ],
        ]);
        $this->hasMany('Spans', [
            'className' => 'Crustum/AiObservability.Spans',
            'foreignKey' => 'trace_id',
            'bindingKey' => 'trace_id',
        ]);

        $schema = $this->getSchema();
        $schema->setColumnType('metadata', 'json');
        $schema->setColumnType('tags', 'json');
    }

    /**
     * Get a trace by its business identifier.
     *
     * @param string $traceId Trace identifier.
     * @return \Crustum\AiObservability\Model\Entity\Trace|null Trace entity, or null when missing.
     */
    public function getByTraceId(string $traceId): ?Trace
    {
        if (!$this->isUuid($traceId)) {
            return null;
        }

        $trace = $this->find()->where(['trace_id' => $traceId])->first();

        return $trace instanceof Trace ? $trace : null;
    }

    /**
     * Filter traces by dashboard filters.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query Traces query.
     * @param array<string, mixed> $filters Search filters.
     * @return \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> Filtered query.
     */
    public function findFiltered(SelectQuery $query, array $filters): SelectQuery
    {
        $spans = $this->Spans;

        foreach (['status', 'provider', 'model', 'agent_class', 'feature', 'conversation_id'] as $column) {
            if (isset($filters[$column]) && $filters[$column] !== '') {
                $query->where([$column => $filters[$column]]);
            }
        }

        if (isset($filters['user']) && $filters['user'] !== '') {
            $query->where(['user_id' => $filters['user']]);
        }

        if (isset($filters['span_type']) && $filters['span_type'] !== '') {
            $query->where(['trace_id IN' => $spans->find()
                ->select(['trace_id'])
                ->where(['type' => $filters['span_type']]),
            ]);
        }

        if (($filters['has_error'] ?? null) === true) {
            $query->where(['trace_id IN' => $spans->find()
                ->select(['trace_id'])
                ->whereNotNull('error_message'),
            ]);
        }

        if (($filters['has_error'] ?? null) === false) {
            $query->where(['trace_id NOT IN' => $spans->find()
                ->select(['trace_id'])
                ->whereNotNull('error_message'),
            ]);
        }

        if (($filters['has_tool_calls'] ?? null) === true) {
            $query->where(['trace_id IN' => $spans->find()
                ->select(['trace_id'])
                ->whereInList('type', ['tool', 'mcp']),
            ]);
        }

        if (($filters['has_tool_calls'] ?? null) === false) {
            $query->where(['trace_id NOT IN' => $spans->find()
                ->select(['trace_id'])
                ->whereInList('type', ['tool', 'mcp']),
            ]);
        }

        if (isset($filters['min_duration'])) {
            $query->where(['duration_ms >=' => $filters['min_duration']]);
        }

        if (isset($filters['started_after'])) {
            $query->where([
                'started_at >=' => Chronos::parse((string)$filters['started_after'])->startOfDay(),
            ]);
        }

        if (isset($filters['started_before'])) {
            $query->where([
                'started_at <=' => Chronos::parse((string)$filters['started_before'])->endOfDay(),
            ]);
        }

        if (isset($filters['search']) && trim((string)$filters['search']) !== '') {
            $this->applySearch($query, trim((string)$filters['search']));
        }

        return $query;
    }

    /**
     * Get distinct trace values for the given column.
     *
     * @param string $column Column name.
     * @param int $limit Maximum values.
     * @return list<string> Distinct values.
     */
    public function distinctValues(string $column, int $limit): array
    {
        return array_values(array_map(
            fn(EntityInterface $row): string => (string)$row->get($column),
            $this->find()
                ->select([$column])
                ->whereNotNull($column)
                ->where([$column . ' !=' => ''])
                ->distinct()
                ->orderByAsc($column)
                ->limit($limit)
                ->all()
                ->toList(),
        ));
    }

    /**
     * Get distinct trace values for the given column across conversation turns.
     *
     * @param string $column Column name.
     * @param int $limit Maximum values.
     * @return list<string> Distinct values.
     */
    public function distinctConversationValues(string $column, int $limit): array
    {
        return array_values(array_map(
            fn(EntityInterface $row): string => (string)$row->get($column),
            $this->find()
                ->select([$column])
                ->whereNotNull('conversation_id')
                ->whereNotNull($column)
                ->where([$column . ' !=' => ''])
                ->distinct()
                ->orderByAsc($column)
                ->limit($limit)
                ->all()
                ->toList(),
        ));
    }

    /**
     * Apply the given free-text search to the traces query.
     *
     * @param \Cake\ORM\Query\SelectQuery<\Cake\Datasource\EntityInterface> $query Traces query.
     * @param string $search Search text.
     * @return void
     */
    private function applySearch(SelectQuery $query, string $search): void
    {
        $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)) . '%';
        $cast = $this->usesMysql() ? 'CHAR' : 'TEXT';

        $traceParts = [];

        foreach (['trace_id', 'name', 'agent_class', 'provider', 'model', 'feature', 'user_id', 'conversation_id'] as $index => $field) {
            $param = ':trace_search_' . $index;
            $traceParts[] = "LOWER(CAST({$field} AS {$cast})) LIKE {$param} ESCAPE '!'";
            $query->bind($param, $like, 'string');
        }

        $spanQuery = $this->Spans->find()->select(['trace_id']);
        $spanParts = [];

        foreach (['name', 'error_message', 'request_payload', 'response_payload'] as $index => $field) {
            $param = ':span_search_' . $index;
            $spanParts[] = "LOWER(CAST({$field} AS {$cast})) LIKE {$param} ESCAPE '!'";
            $spanQuery->bind($param, $like, 'string');
        }

        $spanQuery->where('(' . implode(' OR ', $spanParts) . ')');

        $query->where([
            'OR' => [
                '(' . implode(' OR ', $traceParts) . ')',
                ['trace_id IN' => $spanQuery],
            ],
        ]);
    }

    /**
     * Check whether the given value has UUID format.
     *
     * Trace identifiers are stored as UUIDs, so a non-UUID lookup can never
     * match and must not reach the database, where strict drivers such as
     * Postgres reject the value instead of returning no rows.
     *
     * @param string $value Value to check.
     * @return bool True when the value looks like a UUID.
     */
    private function isUuid(string $value): bool
    {
        return preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            $value,
        ) === 1;
    }

    /**
     * Check whether the traces connection uses MySQL.
     *
     * @return bool True when the driver is MySQL or MariaDB.
     */
    private function usesMysql(): bool
    {
        return $this->getConnection()->getDriver() instanceof Mysql;
    }
}
