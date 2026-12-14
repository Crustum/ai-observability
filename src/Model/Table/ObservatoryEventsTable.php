<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Model\Table;

use Crustum\AiObservability\Model\Entity\ObservatoryEvent;

/**
 * ObservatoryEventsTable
 *
 * Persists standalone observability events.
 */
class ObservatoryEventsTable extends ObservabilityTable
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

        $this->setTable('ai_observatory_events');
        $this->setPrimaryKey('id');
        $this->setEntityClass(ObservatoryEvent::class);
        $this->addBehavior('Timestamp', [
            'events' => [
                'Model.beforeSave' => [
                    'created_at' => 'new',
                    'updated_at' => 'never',
                ],
            ],
        ]);
        $this->belongsTo('Traces', [
            'className' => 'Crustum/AiObservability.Traces',
            'foreignKey' => 'trace_id',
            'bindingKey' => 'trace_id',
        ]);

        $schema = $this->getSchema();
        $schema->setColumnType('payload', 'json');
    }
}
