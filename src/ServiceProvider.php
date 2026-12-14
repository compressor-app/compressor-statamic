<?php

declare(strict_types=1);

namespace Compressor\Statamic;

use Compressor\Statamic\Actions\Compress;
use Compressor\Statamic\Actions\CompressAgain;
use Compressor\Statamic\Actions\Revert;
use Compressor\Statamic\Console\CompressAssetsCommand;
use Compressor\Statamic\Console\RevertCommand;
use Compressor\Statamic\Console\StatusCommand;
use Compressor\Statamic\Events\AssetCompressed;
use Compressor\Statamic\Events\AssetReverted;
use Compressor\Statamic\Fieldtypes\Savings as SavingsFieldtype;
use Compressor\Statamic\Http\UtilityController;
use Compressor\Statamic\Listeners\AddSavingsField;
use Compressor\Statamic\Listeners\CompressGlideImage;
use Compressor\Statamic\Listeners\CompressUploadedAsset;
use Compressor\Statamic\Listeners\FollowAsset;
use Compressor\Statamic\Widgets\Compressor as CompressorWidget;
use Illuminate\Support\Facades\Gate;
use Statamic\Events\AssetContainerBlueprintFound;
use Statamic\Events\AssetDeleted;
use Statamic\Events\AssetReuploaded;
use Statamic\Events\AssetSaving;
use Statamic\Events\AssetUploaded;
use Statamic\Events\GlideImageGenerated;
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
        AssetSaving::class => [FollowAsset::class],
        AssetDeleted::class => [FollowAsset::class],
        GlideImageGenerated::class => [CompressGlideImage::class],
        AssetContainerBlueprintFound::class => [AddSavingsField::class],
    ];

    protected $fieldtypes = [
        SavingsFieldtype::class,
    ];

    protected $actions = [
        Compress::class,
        CompressAgain::class,
        Revert::class,
    ];

    protected $widgets = [
        CompressorWidget::class,
    ];

    // The configuration is merged in register(), under "statamic.compressor".
    protected $config = false;

    protected $commands = [
        CompressAssetsCommand::class,
        RevertCommand::class,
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

        // A key saved on the settings page takes the place of the one in the environment.
        app(Settings::class)->applyApiKey();

        $this->registerSettingsBlueprint(fn (): array => app(SettingsBlueprint::class)->contents());

        // With the Git integration turned on, a compressed asset is committed like a reuploaded one.
        if (config('statamic.git.enabled')) {
            Git::listen(AssetCompressed::class);
            Git::listen(AssetReverted::class);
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
                    $router->post('compress', [UtilityController::class, 'compress'])->name('compress');
                    $router->post('originals/discard', [UtilityController::class, 'discardOriginals'])->name('originals.discard');
                    $router->get('report', [UtilityController::class, 'report'])->name('report');
                    $router->get('report.csv', [UtilityController::class, 'csv'])->name('csv');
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
        $report = app(Report::class);
        $containers = $report->containers();
        $addon = Addon::get(Settings::ADDON);
        $compressed = array_sum(array_column($containers, 'compressed'));
        $eligible = array_sum(array_column($containers, 'assets')) - array_sum(array_column($containers, 'skipped'));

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
            'figures' => app(Presenter::class)->figures(['compressed' => $compressed, 'eligible' => $eligible]),
            'notices' => $notices,
            'containers' => $containers,
            'kinds' => $report->kinds(),
            'recent' => $report->recent(),
            'extras' => $report->extras(),
            'waiting' => array_sum(array_column($containers, 'waiting')),
            'hasReport' => $compressed > 0,
            'confirmDiscard' => request()->boolean('discard'),
            'size' => Presenter::size(...),
            'pageUrl' => cp_route('utilities.index').'/compressor',
            'compressUrl' => cp_route('utilities.compressor.compress'),
            'discardUrl' => cp_route('utilities.compressor.originals.discard'),
            'reportUrl' => cp_route('utilities.compressor.report'),
            'csvUrl' => cp_route('utilities.compressor.csv'),
            'settingsUrl' => $addon !== null && Gate::allows('editSettings', $addon) ? $addon->settingsUrl() : null,
        ];
    }
}
