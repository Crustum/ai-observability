<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Create the AI observability events table.
 */
class CreateAiObservatoryEventsTable extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('ai_observatory_events', ['id' => false, 'primary_key' => ['id']])
            ->addColumn('id', 'uuid', ['null' => false])
            ->addColumn('trace_id', 'uuid', ['null' => false])
            ->addColumn('span_id', 'uuid', ['null' => true, 'default' => null])
            ->addColumn('event_type', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('occurred_at', 'datetime', ['null' => false])
            ->addColumn('payload', 'json', ['null' => true, 'default' => null])
            ->addColumn('created_at', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['trace_id', 'occurred_at'])
            ->addIndex(['span_id'])
            ->addIndex(['event_type'])
            ->create();

        $this->table('ai_observatory_events')
            ->addForeignKey('trace_id', 'ai_observatory_traces', 'trace_id', [
                'delete' => 'RESTRICT',
                'update' => 'NO_ACTION',
            ])
            ->update();
    }
}
