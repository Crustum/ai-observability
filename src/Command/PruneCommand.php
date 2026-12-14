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
 * Delete expired AI observability traces.
 *
 * Usage:
 * ```
 * bin/cake ai observability prune
 * bin/cake ai observability prune --days 30 --chunk 500
 * ```
 */
class PruneCommand extends AiObservabilityCommand
{
    /**
     * The command name.
     *
     * @inheritDoc
     */
    #[Override]
    public static function defaultName(): string
    {
        return 'ai observability prune';
    }

    /**
     * The command description.
     *
     * @inheritDoc
     */
    #[Override]
    public static function getDescription(): string
    {
        return 'Delete expired AI observability traces';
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
            ->addOption('days', [
                'help' => 'Delete traces older than this many days.',
                'default' => null,
            ])
            ->addOption('chunk', [
                'help' => 'Number of traces deleted per transaction.',
                'default' => 500,
            ]);

        return $parser;
    }

    /**
     * Delete traces older than the retention cutoff.
     *
     * @inheritDoc
     */
    #[Override]
    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        $days = $this->nonNegativeInteger(
            $args->getOption('days') ?? Configure::read('AiObservability.retention.days', 14),
        );
        $chunkSize = $this->positiveInteger($args->getOption('chunk'));

        if ($days === null || $chunkSize === null) {
            $io->error('Days must be zero or greater and chunk must be greater than zero.');

            return static::CODE_ERROR;
        }

        $deleted = $this->repository()->pruneBefore(Chronos::now()->subDays($days), $chunkSize);

        $io->out("Pruned {$deleted} trace(s).");

        return static::CODE_SUCCESS;
    }

    /**
     * Validate a zero-or-greater integer option.
     *
     * @param mixed $value Option value.
     * @return int|null Validated value, or null when invalid.
     */
    protected function nonNegativeInteger(mixed $value): ?int
    {
        return filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0],
        ]) === false
            ? null
            : (int)$value;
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
