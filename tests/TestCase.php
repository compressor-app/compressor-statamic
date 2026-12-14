<?php

declare(strict_types=1);

namespace Compressor\Statamic\Tests;

use Compressor\Laravel\CompressorServiceProvider;
use Compressor\Statamic\ServiceProvider;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Statamic\Assets\Asset;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\User;
use Statamic\Testing\AddonTestCase;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

abstract class TestCase extends AddonTestCase
{
    use PreventsSavingStacheItemsToDisk;

    private const SETTINGS_FILE = __DIR__.'/../vendor/orchestra/testbench-core/laravel/resources/addons/compressor-statamic.yaml';

    protected string $addonServiceProvider = ServiceProvider::class;

    protected function setUp(): void
    {
        // Settings saved by an earlier test must not be read when the addon boots.
        @unlink(self::SETTINGS_FILE);

        parent::setUp();

        $this->beforeApplicationDestroyed(fn () => @unlink(self::SETTINGS_FILE));

        Storage::fake('assets');
        Storage::fake('documents');
        Storage::fake('originals');

        AssetContainer::make('main')->disk('assets')->save();
        AssetContainer::make('documents')->disk('documents')->save();
    }

    protected function getPackageProviders($app)
    {
        return [...parent::getPackageProviders($app), CompressorServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app)
    {
        parent::getEnvironmentSetUp($app);

        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('compressor.key', 'test-key');
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('filesystems.disks.assets', ['driver' => 'local', 'root' => storage_path('framework/testing/disks/assets')]);
        $app['config']->set('filesystems.disks.documents', ['driver' => 'local', 'root' => storage_path('framework/testing/disks/documents')]);
        $app['config']->set('statamic.assets.image_manipulation.generate_presets_on_upload', false);
        $app['config']->set('statamic.compressor.min_size', 0);
        $app['config']->set('statamic.compressor.originals.disk', 'originals');
        $app['config']->set('filesystems.disks.originals', ['driver' => 'local', 'root' => storage_path('framework/testing/disks/originals')]);
    }

    /**
     * Uploads a file to a container the way the control panel does.
     */
    protected function upload(string $path, string $contents = 'the original bytes of the file', string $container = 'main'): Asset
    {
        $file = UploadedFile::fake()->createWithContent(basename($path), $contents);

        return AssetContainer::find($container)->makeAsset($path)->upload($file);
    }

    /**
     * The asset as it is stored now.
     */
    protected function asset(string $path, string $container = 'main'): Asset
    {
        return AssetContainer::find($container)->asset($path);
    }

    protected function superUser(): \Statamic\Contracts\Auth\User
    {
        $user = User::make()->id('super')->email('super@example.com')->makeSuper();
        $user->save();

        return $user;
    }
}
