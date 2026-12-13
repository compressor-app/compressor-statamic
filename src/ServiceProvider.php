<?php

declare(strict_types=1);

namespace Compressor\Statamic;

use Compressor\Statamic\Actions\Compress;
use Compressor\Statamic\Console\CompressAssetsCommand;
use Compressor\Statamic\Console\StatusCommand;
use Compressor\Statamic\Events\AssetCompressed;
use Compressor\Statamic\Listeners\CompressUploadedAsset;
use Statamic\Events\AssetReuploaded;
use Statamic\Events\AssetUploaded;
use Statamic\Facades\Git;
use Statamic\Facades\Permission;
use Statamic\Providers\AddonServiceProvider;

class ServiceProvider extends AddonServiceProvider
{
    /** The permission that lets a user compress assets in the control panel. */
    public const PERMISSION = 'compress assets';

    protected $listen = [
        AssetUploaded::class => [CompressUploadedAsset::class],
        AssetReuploaded::class => [CompressUploadedAsset::class],
    ];

    protected $actions = [
        Compress::class,
    ];

    protected $config = false;

    protected $commands = [
        CompressAssetsCommand::class,
        StatusCommand::class,
    ];

    public function register(): void
    {
        // Under "statamic", next to the configuration of Statamic itself:
        // "compressor" belongs to the Laravel package.
        $this->mergeConfigFrom(__DIR__.'/../config/compressor.php', 'statamic.compressor');
    }

    public function bootAddon(): void
    {
        $this->publishes([
            __DIR__.'/../config/compressor.php' => config_path('statamic/compressor.php'),
        ], 'compressor-statamic-config');

        // With the Git integration turned on, a compressed asset is committed like a reuploaded one.
        if (config('statamic.git.enabled')) {
            Git::listen(AssetCompressed::class);
        }

        Permission::extend(function (): void {
            Permission::group('compressor', 'Compressor', function (): void {
                Permission::register(self::PERMISSION)->label('Compress assets');
            });
        });
    }
}
