<?php

declare(strict_types=1);

namespace Compressor\Statamic\Console;

use Compressor\Statamic\AssetCompressor;
use Compressor\Statamic\Exceptions\FormatConversionNotSupported;
use Compressor\Statamic\Settings;
use Illuminate\Console\Command;
use Statamic\Assets\Asset;
use Statamic\Console\RunsInPlease;
use Statamic\Contracts\Assets\AssetContainer as Container;
use Statamic\Facades\AssetContainer;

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

    public function handle(Settings $settings, AssetCompressor $compressor): int
    {
        if (! $settings->configured()) {
            $this->components->error('The Compressor API key is not set. Add COMPRESSOR_API_KEY to your environment.');

            return self::FAILURE;
        }

        try {
            $settings->options();
        } catch (FormatConversionNotSupported $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $containers = $this->containers();

        if ($containers === null) {
            $this->components->error(sprintf('There is no asset container "%s".', $this->argument('container')));

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $queued = $done = $skipped = 0;

        foreach ($containers as $container) {
            foreach ($container->assets('/', true) as $asset) {
                /** @var Asset $asset */
                if (! $settings->allows($asset)) {
                    $skipped++;
                } elseif (! $this->option('force') && $compressor->isCompressed($asset)) {
                    $done++;
                } else {
                    $queued++;

                    if (! $dryRun) {
                        $compressor->queue($asset);
                    }
                }
            }
        }

        $this->components->info(sprintf(
            '%s %d %s. %d compressed before, %d left out by the settings.',
            $dryRun ? 'Would queue' : 'Queued',
            $queued,
            $queued === 1 ? 'asset' : 'assets',
            $done,
            $skipped,
        ));

        return self::SUCCESS;
    }

    /**
     * The containers to go through, or null when the one asked for does not exist.
     *
     * @return iterable<int, Container>|null
     */
    protected function containers(): ?iterable
    {
        $handle = $this->argument('container');

        if (! is_string($handle) || $handle === '') {
            return AssetContainer::all();
        }

        $container = AssetContainer::find($handle);

        return $container === null ? null : [$container];
    }
}
