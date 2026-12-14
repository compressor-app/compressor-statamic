<?php

declare(strict_types=1);

namespace Compressor\Statamic\Console;

use Compressor\Laravel\Compressor;
use Compressor\Statamic\Presenter;
use Compressor\Statamic\Settings;
use Illuminate\Console\Command;
use Statamic\Console\RunsInPlease;

/**
 * Shows whether the addon is set up, what is left of the quota, and the
 * settings in use.
 */
class StatusCommand extends Command
{
    use RunsInPlease;

    protected $signature = 'compressor:status';

    protected $description = 'Show the Compressor setup, quota and settings';

    public function handle(Settings $settings, Compressor $compressor): int
    {
        if (! $settings->configured()) {
            $this->components->error('The Compressor API key is not set. Add COMPRESSOR_API_KEY to your environment.');

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('API key', 'set');

        try {
            $quota = $compressor->account()->raw['quota'] ?? null;
        } catch (\Throwable $e) {
            $this->components->error('The account could not be read from the Compressor API: '.$e->getMessage());

            return self::FAILURE;
        }

        if (is_array($quota)) {
            $this->components->twoColumnDetail('Quota used', sprintf(
                '%s of %s',
                Presenter::size((int) ($quota['used'] ?? 0)),
                Presenter::size((int) ($quota['limit'] ?? 0)),
            ));
            $this->components->twoColumnDetail('Quota remaining', Presenter::size((int) ($quota['remaining'] ?? 0)));
            $this->components->twoColumnDetail('Quota period', ($quota['period'] ?? 'month') === 'once' ? 'one-time' : 'monthly');
        } else {
            $this->components->twoColumnDetail('Quota', 'billed by usage');
        }

        $only = $settings->onlyContainers();
        $except = $settings->exceptContainers();
        $max = $settings->maxSize();
        $options = $settings->options();

        $this->components->twoColumnDetail('Compress on upload', $settings->onUpload() ? 'yes' : 'no');
        $this->components->twoColumnDetail('Keep originals', $settings->keepsOriginals() ? sprintf('yes, on the disk "%s"', $settings->originalsDisk()) : 'no');
        $this->components->twoColumnDetail('Compress Glide images', $settings->compressesGlide() ? 'yes' : 'no');
        $this->components->twoColumnDetail('Containers', match (true) {
            $only !== [] => 'only '.implode(', ', $only),
            $except !== [] => 'all except '.implode(', ', $except),
            default => 'all',
        });
        $this->components->twoColumnDetail('Skipped extensions', implode(', ', $settings->skippedExtensions()) ?: 'none');
        $this->components->twoColumnDetail('Skipped MIME types', implode(', ', $settings->skippedMimeTypes()) ?: 'none');
        $this->components->twoColumnDetail('Smallest file', Presenter::size($settings->minSize()));
        $this->components->twoColumnDetail('Largest file', $max === null ? 'no limit' : Presenter::size($max));
        $this->components->twoColumnDetail('API options', $options === [] ? 'none' : (string) json_encode($options));

        return self::SUCCESS;
    }
}
