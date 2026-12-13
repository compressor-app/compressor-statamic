<?php

declare(strict_types=1);

namespace Compressor\Statamic\Tests;

use Compressor\Statamic\Actions\Compress;
use Compressor\Statamic\Exceptions\FormatConversionNotSupported;
use Compressor\Statamic\Jobs\CompressAsset;
use Compressor\Statamic\ServiceProvider;
use Illuminate\Support\Facades\Queue;
use Statamic\Facades\Permission;
use Statamic\Facades\Role;
use Statamic\Facades\User;

class ActionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['statamic.compressor.on_upload' => false]);
    }

    public function test_it_queues_the_selected_assets(): void
    {
        $assets = collect([$this->upload('a.jpg'), $this->upload('b.jpg')]);

        Queue::fake();

        $message = (new Compress)->run($assets, []);

        $this->assertSame('2 assets queued for compression.', $message);
        $this->assertSame(['a.jpg', 'b.jpg'], Queue::pushed(CompressAsset::class)->map->path->all());
    }

    public function test_it_leaves_out_what_the_settings_leave_out(): void
    {
        config(['statamic.compressor.skip.extensions' => ['gif']]);

        $assets = collect([$this->upload('a.jpg'), $this->upload('b.gif')]);

        Queue::fake();

        $message = (new Compress)->run($assets, []);

        $this->assertSame('1 asset queued for compression. 1 left out by the settings.', $message);
        $this->assertSame(['a.jpg'], Queue::pushed(CompressAsset::class)->map->path->all());
    }

    public function test_it_refuses_options_that_convert_the_format(): void
    {
        config(['statamic.compressor.options' => ['video' => ['output' => ['format' => 'webm']]]]);

        $assets = collect([$this->upload('a.mp4')]);

        $this->expectException(FormatConversionNotSupported::class);

        (new Compress)->run($assets, []);
    }

    public function test_it_is_shown_for_assets_once_an_api_key_is_set(): void
    {
        $asset = $this->upload('a.jpg');

        $this->assertTrue((new Compress)->visibleTo($asset));
        $this->assertFalse((new Compress)->visibleTo('not an asset'));

        config(['compressor.key' => null]);

        $this->assertFalse((new Compress)->visibleTo($asset));
    }

    public function test_it_needs_the_permission_and_the_right_to_edit_the_asset(): void
    {
        $asset = $this->upload('a.jpg');

        $this->assertTrue(Permission::boot()->contains(ServiceProvider::PERMISSION));

        Role::make('editor')->permissions(['view main assets', 'edit main assets'])->save();
        Role::make('compressor')->permissions(['view main assets', 'edit main assets', ServiceProvider::PERMISSION])->save();
        Role::make('other')->permissions([ServiceProvider::PERMISSION])->save();

        $user = fn (string $role) => User::make()->id($role)->email($role.'@example.com')->assignRole($role);

        $this->assertFalse((new Compress)->authorize($user('editor'), $asset));
        $this->assertTrue((new Compress)->authorize($user('compressor'), $asset));
        $this->assertFalse((new Compress)->authorize($user('other'), $asset));
        $this->assertTrue((new Compress)->authorize(User::make()->id('super')->email('super@example.com')->makeSuper(), $asset));
    }

    public function test_it_is_offered_in_the_asset_browser(): void
    {
        $this->assertContains(Compress::class, app('statamic.actions')->all());
    }
}
