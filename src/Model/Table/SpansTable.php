<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Model\Table;

use Cake\Datasource\EntityInterface;
use Crustum\AiObservability\Model\Entity\Span;

/**
 * SpansTable
 *
 * Persists AI operation spans.
 */
class SpansTable extends ObservabilityTable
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

        $this->setTable('ai_observatory_spans');
        $this->setPrimaryKey('id');
        $this->setEntityClass(Span::class);
        $this->addBehavior('Timestamp', [
            'events' => [
                'Model.beforeSave' => [
                    'created_at' => 'new',
                    'updated_at' => 'always',
                ],
            ],
        ]);
        $this->belongsTo('Traces', [
            'className' => 'Crustum/AiObservability.Traces',
            'foreignKey' => 'trace_id',
            'bindingKey' => 'trace_id',
        ]);

        $schema = $this->getSchema();
        $schema->setColumnType('request_payload', 'json');
        $schema->setColumnType('response_payload', 'json');
        $schema->setColumnType('metadata', 'json');
    }

    /**
     * Count spans per trace with optional extra conditions.
     *
     * @param list<string> $traceIds Trace identifiers.
     * @param array<string, mixed> $conditions Extra span conditions.
     * @return array<string, int> Counts keyed by trace identifier.
     */
    public function countByTraceId(array $traceIds, array $conditions = []): array
    {
        if ($traceIds === []) {
            return [];
        }

        $query = $this->find();

        /** @var array<string, int> $map */
        $map = $query
            ->select(['trace_id', 'c' => $query->func()->count('*')])
            ->where(['trace_id IN' => $traceIds])
            ->where($conditions)
            ->groupBy('trace_id')
            ->all()
            ->combine('trace_id', 'c')
            ->map(fn(mixed $value): int => (int)$value)
            ->toArray();

        return $map;
    }

    /**
     * Get distinct span values for the given column.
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
                ->distinct()
                ->orderByAsc($column)
                ->limit($limit)
                ->all()
                ->toList(),
        ));
    }
}
