<?php

declare(strict_types=1);

namespace Compressor\Statamic\Console;

use Compressor\Statamic\Exceptions\FormatConversionNotSupported;
use Compressor\Statamic\Library;
use Compressor\Statamic\Settings;
use Illuminate\Console\Command;
use Statamic\Console\RunsInPlease;

/**
 * Queues the compression of the assets that are already there.
 */
class CompressAssetsCommand extends Command
{
    use RunsInPlease;

    protected $signature = 'compressor:assets
        {container? : The handle of an asset container. Without it, all containers}
        {--force : Also the assets that were compressed before}
        {--dry-run : Count the assets without queueing anything}';

    protected $description = 'Compress the assets that are already stored';

    public function handle(Settings $settings, Library $library): int
    {
        if (! $settings->configured()) {
            $this->components->error('The Compressor API key is not set. Add COMPRESSOR_API_KEY to your environment.');

            return self::FAILURE;
        }

        $container = $this->argument('container');
        $dryRun = (bool) $this->option('dry-run');

        try {
            $result = $library->queue(
                is_string($container) && $container !== '' ? $container : null,
                (bool) $this->option('force'),
                $dryRun,
            );
        } catch (FormatConversionNotSupported $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($result === null) {
            $this->components->error(sprintf('There is no asset container "%s".', $container));

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            '%s %d %s. %d compressed before, %d in the queue, %d left out by the settings.',
            $dryRun ? 'Would queue' : 'Queued',
            $result['queued'],
            $result['queued'] === 1 ? 'asset' : 'assets',
            $result['compressed'],
            $result['in_queue'],
            $result['skipped'],
        ));

        return self::SUCCESS;
    }
}
