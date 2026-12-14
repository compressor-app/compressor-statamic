<?php

declare(strict_types=1);

namespace Compressor\Statamic;

use Compressor\Statamic\Actions\Compress;
use Compressor\Statamic\Console\CompressAssetsCommand;
use Compressor\Statamic\Console\StatusCommand;
use Compressor\Statamic\Events\AssetCompressed;
use Compressor\Statamic\Http\UtilityController;
use Compressor\Statamic\Listeners\CompressUploadedAsset;
use Compressor\Statamic\Widgets\Compressor as CompressorWidget;
use Illuminate\Support\Facades\Gate;
use Statamic\Events\AssetReuploaded;
use Statamic\Events\AssetUploaded;
use Statamic\Facades\Addon;
use Statamic\Facades\Git;
use Statamic\Facades\Permission;
use Statamic\Facades\Utility;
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

    protected $widgets = [
        CompressorWidget::class,
    ];

    // The configuration is merged in register(), under "statamic.compressor".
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

        $this->registerSettingsBlueprint(fn (): array => app(SettingsBlueprint::class)->contents());

        // With the Git integration turned on, a compressed asset is committed like a reuploaded one.
        if (config('statamic.git.enabled')) {
            Git::listen(AssetCompressed::class);
        }

        Permission::extend(function (): void {
            Permission::group('compressor', 'Compressor', function (): void {
                Permission::register(self::PERMISSION)->label(__('compressor-statamic::messages.permission'));
            });
        });

        Utility::extend(function (): void {
            Utility::register('compressor')
                ->title('Compressor')
                ->icon('shrink')
                ->description(__('compressor-statamic::messages.utility.description'))
                ->view('compressor-statamic::utility', fn (): array => $this->utilityData())
                ->routes(function ($router): void {
                    $router->post('compress', UtilityController::class)->name('compress');
                });
        });
    }

    /**
     * What the utility page shows.
     *
     * @return array<string, mixed>
     */
    protected function utilityData(): array
    {
        $settings = app(Settings::class);
        $containers = app(Library::class)->overview();
        $addon = Addon::get(Settings::ADDON);

        $notices = [];

        if ($settings->configured()) {
            $notices[] = $settings->onUpload()
                ? ['variant' => 'default', 'text' => __('compressor-statamic::messages.utility.on_upload')]
                : ['variant' => 'warning', 'text' => __('compressor-statamic::messages.utility.on_upload_off')];

            if ((config('compressor.queue.connection') ?: config('queue.default')) === 'sync') {
                $notices[] = ['variant' => 'warning', 'text' => __('compressor-statamic::messages.utility.queue_sync')];
            }
        }

        return [
            'configured' => $settings->configured(),
            'figures' => app(Presenter::class)->figures(),
            'notices' => $notices,
            'containers' => $containers,
            'waiting' => array_sum(array_column($containers, 'waiting')),
            'compressUrl' => cp_route('utilities.compressor.compress'),
            'settingsUrl' => $addon !== null && Gate::allows('editSettings', $addon) ? $addon->settingsUrl() : null,
        ];
    }
}
