<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Remove the tenant columns from the AI observability traces table.
 *
 * CakePHP applications have no tenant convention; user identity alone
 * identifies the acting user.
 */
class RemoveTenantFromAiObservatoryTracesTable extends BaseMigration
{
    /**
     * @return void
     */
    public function change(): void
    {
        $table = $this->table('ai_observatory_traces');
        $changed = false;

        foreach (['tenant_id', 'tenant_type'] as $column) {
            if ($table->hasColumn($column)) {
                $table->removeColumn($column);
                $changed = true;
            }
        }

        if ($changed) {
            $table->update();
        }
    }
}
