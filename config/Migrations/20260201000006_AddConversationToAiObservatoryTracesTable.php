<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Add the conversation link to the AI observability traces table.
 *
 * Conversational agents group turns by conversation id; storing it on the
 * trace lets the dashboard list user chats independently of trace ids.
 */
class AddConversationToAiObservatoryTracesTable extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $table = $this->table('ai_observatory_traces');

        if (!$table->hasColumn('conversation_id')) {
            $table->addColumn('conversation_id', 'string', ['limit' => 36, 'null' => true, 'default' => null]);
        }

        if (!$table->hasIndex(['conversation_id'])) {
            $table->addIndex(['conversation_id']);
        }

        $table->update();
    }
}
