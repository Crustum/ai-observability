<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Command;

use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Core\Configure;
use Crustum\AiObservability\Service\AiObservabilityService;
use Crustum\AiObservability\Support\AiSdkCompatibility;
use Override;
use Throwable;

/**
 * Display the AI observability installation status.
 *
 * Usage:
 * ```
 * bin/cake ai observability status
 * ```
 */
class StatusCommand extends AiObservabilityCommand
{
    /**
     * @var list<string>
     */
    private const array TABLES = [
        'ai_observatory_traces',
        'ai_observatory_spans',
        'ai_observatory_events',
    ];

    /**
     * The command name.
     *
     * @inheritDoc
     */
    #[Override]
    public static function defaultName(): string
    {
        return 'ai observability status';
    }

    /**
     * The command description.
     *
     * @inheritDoc
     */
    #[Override]
    public static function getDescription(): string
    {
        return 'Display the AI observability installation status';
    }

    /**
     * Print configuration, storage, and compatibility.
     *
     * @inheritDoc
     */
    #[Override]
    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $connection = (string)(Configure::read('AiObservability.connection') ?? 'default');
        $compatibility = AiSdkCompatibility::current();
        $service = AiObservabilityService::fromConfigure();

        try {
            $present = array_intersect(
                self::TABLES,
                $this->getTableLocator()->get('Crustum/AiObservability.Traces')->getConnection()->getSchemaCollection()->listTables(),
            );
            $databaseStatus = 'available';
            $migrations = count($present) === count(self::TABLES)
                ? 'applied (' . implode(', ', self::TABLES) . ')'
                : 'missing (' . implode(', ', array_diff(self::TABLES, $present)) . ')';
        } catch (Throwable) {
            $databaseStatus = 'unavailable';
            $migrations = 'unknown (database unavailable)';
        }

        $io->helper('Table')->output([
            ['Setting', 'Value'],
            ['Enabled', $this->yesNo((bool)Configure::read('AiObservability.enabled', false))],
            ['Cake AI SDK', $compatibility->version ?? 'not installed'],
            ['Compatibility', $compatibility->status()],
            ['Adapter', $compatibility->adapter() ?? 'none'],
            ['Database connection', $connection],
            ['Database status', $databaseStatus],
            ['Migrations', $migrations],
            ['Recording mode', (string)Configure::read('AiObservability.recording_mode', 'sync')],
            ['Queue connection', (string)(Configure::read('AiObservability.queue.connection') ?? 'default')],
            ['Queue name', (string)Configure::read('AiObservability.queue.name', 'default')],
            ['Retention', Configure::read('AiObservability.retention.days', 14) . ' day(s)'],
            [
                'Stale recovery',
                Configure::read('AiObservability.recovery.stale_after_minutes', 15) . ' minute(s)',
            ],
            ['Dashboard path', '/' . trim((string)Configure::read('AiObservability.ui.path', 'ai-observability'), '/')],
            ['Authorization', $service->authorizationDescription()],
        ]);

        return static::CODE_SUCCESS;
    }

    /**
     * Flag word for console output.
     *
     * @param bool $value Flag value.
     * @return string
     */
    protected function yesNo(bool $value): string
    {
        return $value ? 'yes' : 'no';
    }
}
