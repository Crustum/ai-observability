<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Command;

use Cake\Chronos\Chronos;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;
use Override;

/**
 * Recover stale running AI observability traces and spans.
 *
 * Usage:
 * ```
 * bin/cake ai observability recover-stale
 * bin/cake ai observability recover-stale --minutes 15 --chunk 500
 * ```
 */
class RecoverStaleCommand extends AiObservabilityCommand
{
    /**
     * The command name.
     *
     * @inheritDoc
     */
    #[Override]
    public static function defaultName(): string
    {
        return 'ai observability recover-stale';
    }

    /**
     * The command description.
     *
     * @inheritDoc
     */
    #[Override]
    public static function getDescription(): string
    {
        return 'Recover stale running AI observability traces and spans';
    }

    /**
     * The command options.
     *
     * @inheritDoc
     */
    #[Override]
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        $parser
            ->addOption('minutes', [
                'help' => 'Mark running operations older than this many minutes as cancelled.',
                'default' => null,
            ])
            ->addOption('chunk', [
                'help' => 'Number of records recovered per transaction.',
                'default' => 500,
            ]);

        return $parser;
    }

    /**
     * Recover running operations older than the stale cutoff.
     *
     * @inheritDoc
     */
    #[Override]
    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $minutes = $this->positiveInteger(
            $args->getOption('minutes') ?? Configure::read('AiObservability.recovery.stale_after_minutes', 15),
        );
        $chunkSize = $this->positiveInteger($args->getOption('chunk'));

        if ($minutes === null || $chunkSize === null) {
            $io->error('Minutes and chunk must be greater than zero.');

            return static::CODE_ERROR;
        }

        $recovered = $this->repository()->recoverStaleBefore(
            Chronos::now()->subMinutes($minutes),
            $chunkSize,
        );

        $io->out("Recovered {$recovered['traces']} trace(s) and {$recovered['spans']} span(s).");

        return static::CODE_SUCCESS;
    }

    /**
     * Validate a greater-than-zero integer option.
     *
     * @param mixed $value Option value.
     * @return int|null Validated value, or null when invalid.
     */
    protected function positiveInteger(mixed $value): ?int
    {
        return filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]) === false
            ? null
            : (int)$value;
    }
}
