<?php
declare(strict_types=1);

namespace Crustum\AiObservability\Command;

use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Override;

/**
 * Delete all AI observability traces.
 *
 * Usage:
 * ```
 * bin/cake ai observability clear --force
 * ```
 */
class ClearCommand extends AiObservabilityCommand
{
    /**
     * The command name.
     *
     * @inheritDoc
     */
    #[Override]
    public static function defaultName(): string
    {
        return 'ai observability clear';
    }

    /**
     * The command description.
     *
     * @inheritDoc
     */
    #[Override]
    public static function getDescription(): string
    {
        return 'Delete all AI observability traces';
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
            ->addOption('force', [
                'help' => 'Delete all traces without confirmation.',
                'boolean' => true,
                'default' => false,
            ])
            ->addOption('chunk', [
                'help' => 'Number of traces deleted per transaction.',
                'default' => 500,
            ]);

        return $parser;
    }

    /**
     * Delete every trace with its spans and events.
     *
     * @inheritDoc
     */
    #[Override]
    public function execute(Arguments $args, ConsoleIo $io): ?int
    {
        if (
            !(bool)$args->getOption('force')
            && $io->askChoice('Delete every AI observability trace?', ['y', 'n'], 'n') !== 'y'
        ) {
            $io->warning('No traces were deleted.');

            return static::CODE_SUCCESS;
        }

        $chunkSize = filter_var($args->getOption('chunk'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);

        if ($chunkSize === false) {
            $io->error('Chunk must be greater than zero.');

            return static::CODE_ERROR;
        }

        $deleted = $this->repository()->clear((int)$chunkSize);

        $io->out("Cleared {$deleted} trace(s).");

        return static::CODE_SUCCESS;
    }
}
