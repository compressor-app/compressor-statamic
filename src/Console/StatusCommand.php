<?php

declare(strict_types=1);

namespace Compressor\Statamic\Console;

use Compressor\Laravel\Compressor;
use Compressor\Statamic\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Number;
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
                Number::fileSize((int) ($quota['used'] ?? 0), 1),
                Number::fileSize((int) ($quota['limit'] ?? 0), 1),
            ));
            $this->components->twoColumnDetail('Quota remaining', Number::fileSize((int) ($quota['remaining'] ?? 0), 1));
            $this->components->twoColumnDetail('Quota period', ($quota['period'] ?? 'month') === 'once' ? 'one-time' : 'monthly');
        } else {
            $this->components->twoColumnDetail('Quota', 'billed by usage');
        }

        $all = $settings->all();

        $this->components->twoColumnDetail('Compress on upload', $settings->compressesOnUpload() ? 'yes' : 'no');
        $this->components->twoColumnDetail('Containers', $this->containers($all));
        $this->components->twoColumnDetail('Skipped extensions', implode(', ', (array) ($all['skip']['extensions'] ?? [])) ?: 'none');
        $this->components->twoColumnDetail('Skipped MIME types', implode(', ', (array) ($all['skip']['mime_types'] ?? [])) ?: 'none');
        $this->components->twoColumnDetail('Smallest file', Number::fileSize((int) ($all['min_size'] ?? 0), 1));
        $this->components->twoColumnDetail('Largest file', is_numeric($all['max_size'] ?? null) ? Number::fileSize((int) $all['max_size'], 1) : 'no limit');
        $this->components->twoColumnDetail('API options', ($all['options'] ?? []) === [] ? 'none' : (string) json_encode($all['options']));

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    protected function containers(array $settings): string
    {
        $only = (array) ($settings['containers']['only'] ?? []);
        $except = (array) ($settings['containers']['except'] ?? []);

        return match (true) {
            $only !== [] => 'only '.implode(', ', $only),
            $except !== [] => 'all except '.implode(', ', $except),
            default => 'all',
        };
    }
}
