<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Create the AI observability traces table.
 */
class CreateAiObservatoryTracesTable extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('ai_observatory_traces', ['id' => false, 'primary_key' => ['id']])
            ->addColumn('id', 'uuid', ['null' => false])
            ->addColumn('trace_id', 'uuid', ['null' => false])
            ->addColumn('root_span_id', 'uuid', ['null' => false])
            ->addColumn('name', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('operation', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('status', 'string', ['limit' => 32, 'null' => false])
            ->addColumn('provider', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('model', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('agent_class', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('user_id', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('user_type', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('feature', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('input_tokens', 'biginteger', ['null' => true, 'default' => null])
            ->addColumn('output_tokens', 'biginteger', ['null' => true, 'default' => null])
            ->addColumn('cached_input_tokens', 'biginteger', ['null' => true, 'default' => null])
            ->addColumn('cache_write_input_tokens', 'biginteger', ['null' => true, 'default' => null])
            ->addColumn('reasoning_tokens', 'biginteger', ['null' => true, 'default' => null])
            ->addColumn('total_tokens', 'biginteger', ['null' => true, 'default' => null])
            ->addColumn('estimated_cost', 'decimal', ['precision' => 20, 'scale' => 8, 'null' => true, 'default' => null])
            ->addColumn('currency', 'string', ['limit' => 3, 'null' => true, 'default' => null])
            ->addColumn('duration_ms', 'biginteger', ['null' => true, 'default' => null])
            ->addColumn('started_at', 'datetime', ['null' => false])
            ->addColumn('ended_at', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('metadata', 'json', ['null' => true, 'default' => null])
            ->addColumn('tags', 'json', ['null' => true, 'default' => null])
            ->addColumn('created_at', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['trace_id'], ['unique' => true])
            ->addIndex(['status'])
            ->addIndex(['provider'])
            ->addIndex(['model'])
            ->addIndex(['agent_class'])
            ->addIndex(['feature'])
            ->addIndex(['started_at'])
            ->addIndex(['started_at', 'trace_id'], ['name' => 'ai_observatory_traces_started_trace_index'])
            ->addIndex(['created_at'])
            ->addIndex(['user_id'], ['name' => 'ai_observatory_traces_user_id_index'])
            ->addIndex(['user_type', 'user_id'])
            ->create();
    }
}
