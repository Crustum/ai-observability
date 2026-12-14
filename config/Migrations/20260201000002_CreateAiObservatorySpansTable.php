<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Create the AI observability spans table.
 */
class CreateAiObservatorySpansTable extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $this->table('ai_observatory_spans', ['id' => false, 'primary_key' => ['id']])
            ->addColumn('id', 'uuid', ['null' => false])
            ->addColumn('trace_id', 'uuid', ['null' => false])
            ->addColumn('span_id', 'uuid', ['null' => false])
            ->addColumn('parent_span_id', 'uuid', ['null' => true, 'default' => null])
            ->addColumn('type', 'string', ['limit' => 32, 'null' => false])
            ->addColumn('name', 'string', ['limit' => 255, 'null' => false])
            ->addColumn('status', 'string', ['limit' => 32, 'null' => false])
            ->addColumn('provider', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('model', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('sequence', 'integer', ['null' => false])
            ->addColumn('started_at', 'datetime', ['null' => false])
            ->addColumn('ended_at', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('duration_ms', 'biginteger', ['null' => true, 'default' => null])
            ->addColumn('input_tokens', 'biginteger', ['null' => true, 'default' => null])
            ->addColumn('output_tokens', 'biginteger', ['null' => true, 'default' => null])
            ->addColumn('cached_input_tokens', 'biginteger', ['null' => true, 'default' => null])
            ->addColumn('cache_write_input_tokens', 'biginteger', ['null' => true, 'default' => null])
            ->addColumn('reasoning_tokens', 'biginteger', ['null' => true, 'default' => null])
            ->addColumn('total_tokens', 'biginteger', ['null' => true, 'default' => null])
            ->addColumn('estimated_cost', 'decimal', ['precision' => 20, 'scale' => 8, 'null' => true, 'default' => null])
            ->addColumn('request_payload', 'json', ['null' => true, 'default' => null])
            ->addColumn('response_payload', 'json', ['null' => true, 'default' => null])
            ->addColumn('metadata', 'json', ['null' => true, 'default' => null])
            ->addColumn('error_type', 'string', ['limit' => 255, 'null' => true, 'default' => null])
            ->addColumn('error_message', 'text', ['limit' => 16777215, 'null' => true, 'default' => null])
            ->addColumn('error_stack', 'text', ['limit' => 16777215, 'null' => true, 'default' => null])
            ->addColumn('created_at', 'datetime', ['null' => true, 'default' => null])
            ->addColumn('updated_at', 'datetime', ['null' => true, 'default' => null])
            ->addIndex(['trace_id', 'span_id'], ['unique' => true])
            ->addIndex(['parent_span_id'])
            ->addIndex(['type'])
            ->addIndex(['status'])
            ->addIndex(['provider'])
            ->addIndex(['model'])
            ->addIndex(['started_at'])
            ->addIndex(['trace_id', 'sequence'])
            ->create();

        $this->table('ai_observatory_spans')
            ->addForeignKey('trace_id', 'ai_observatory_traces', 'trace_id', [
                'delete' => 'RESTRICT',
                'update' => 'NO_ACTION',
            ])
            ->update();
    }
}
