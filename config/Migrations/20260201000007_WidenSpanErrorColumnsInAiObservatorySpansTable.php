<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Widen the span error columns to mediumtext.
 *
 * Provider error messages can exceed the 64 KB MySQL TEXT limit, while the
 * recording pipeline retains payloads up to the configured byte limit.
 */
class WidenSpanErrorColumnsInAiObservatorySpansTable extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        if (!$this->hasTable('ai_observatory_spans')) {
            return;
        }

        $table = $this->table('ai_observatory_spans');
        $changed = false;

        foreach ($table->getColumns() as $column) {
            if (
                in_array($column->getName(), ['error_message', 'error_stack'], true)
                && $column->getType() === 'text'
                && $column->getLimit() !== 16777215
            ) {
                $table->changeColumn($column->getName(), 'text', [
                    'limit' => 16777215,
                    'null' => true,
                    'default' => null,
                ]);
                $changed = true;
            }
        }

        if ($changed) {
            $table->update();
        }
    }
}
