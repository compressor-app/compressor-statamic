<?php

declare(strict_types=1);

namespace Compressor\Statamic\Console;

use Compressor\Statamic\Library;
use Illuminate\Console\Command;
use Statamic\Console\RunsInPlease;

/**
 * Puts the compressed assets back to their kept originals.
 */
class RevertCommand extends Command
{
    use RunsInPlease;

    protected $signature = 'compressor:revert
        {container? : The handle of an asset container. Without it, all containers}
        {--dry-run : Count the assets without reverting anything}';

    protected $description = 'Revert the compressed assets to their kept originals';

    public function handle(Library $library): int
    {
        $container = $this->argument('container');
        $dryRun = (bool) $this->option('dry-run');

        $reverted = $library->revert(is_string($container) && $container !== '' ? $container : null, $dryRun);

        if ($reverted === null) {
            $this->components->error(sprintf('There is no asset container "%s".', $container));

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            $dryRun ? '%d %s can be reverted.' : '%d %s reverted.',
            $reverted,
            $reverted === 1 ? 'asset' : 'assets',
        ));

        return self::SUCCESS;
    }
}
