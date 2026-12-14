<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Model\Table;

use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\Table;

/**
 * ObservabilityTable
 *
 * Applies the configured observability connection. All connection resolution
 * lives here; the rest of the plugin uses tables without naming connections.
 */
abstract class ObservabilityTable extends Table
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

        $name = Configure::read('AiObservability.connection');
        $target = is_string($name) && $name !== '' ? ConnectionManager::get($name) : null;

        if (
            $target instanceof Connection
            && $this->getConnection() === ConnectionManager::get('default')
        ) {
            $this->setConnection($target);
        }
    }
}
