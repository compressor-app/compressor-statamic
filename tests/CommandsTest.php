<?php

declare(strict_types=1);

namespace Compressor\Statamic\Tests;

use Compressor\Exception\ConnectionException;
use Compressor\Laravel\Facades\Compressor;
use Compressor\Statamic\Jobs\CompressAsset;
use Compressor\Statamic\Tests\Fixtures\AccountFake;
use Illuminate\Support\Facades\Queue;

class CommandsTest extends TestCase
{
    public function test_it_queues_the_assets_that_were_not_compressed_before(): void
    {
        Compressor::fake([['contents' => 'small']]);
        $this->upload('done.jpg');

        config(['statamic.compressor.on_upload' => false]);
        $this->upload('new.jpg');
        $this->upload('report.pdf', container: 'documents');

        Queue::fake();

        $this->artisan('compressor:assets')
            ->expectsOutputToContain('Queued 2 assets. 1 compressed before, 0 in the queue, 0 left out by the settings.')
            ->assertSuccessful();

        $this->assertEqualsCanonicalizing(
            ['main::new.jpg', 'documents::report.pdf'],
            Queue::pushed(CompressAsset::class)->map(fn (CompressAsset $job): string => $job->container.'::'.$job->path)->all(),
        );
    }

    public function test_it_can_be_limited_to_a_container_and_forced(): void
    {
        Compressor::fake([['contents' => 'small']]);
        $this->upload('done.jpg');
        $this->upload('report.pdf', container: 'documents');

        Queue::fake();

        $this->artisan('compressor:assets', ['container' => 'main', '--force' => true])
            ->expectsOutputToContain('Queued 1 asset. 0 compressed before')
            ->assertSuccessful();

        $this->assertSame(['done.jpg'], Queue::pushed(CompressAsset::class)->map->path->all());
    }

    public function test_a_dry_run_queues_nothing(): void
    {
        config(['statamic.compressor.on_upload' => false, 'statamic.compressor.skip.extensions' => ['gif']]);
        $this->upload('a.jpg');
        $this->upload('b.gif');

        Queue::fake();

        $this->artisan('compressor:assets', ['--dry-run' => true])
            ->expectsOutputToContain('Would queue 1 asset. 0 compressed before, 0 in the queue, 1 left out by the settings.')
            ->assertSuccessful();

        Queue::assertNothingPushed();
    }

    public function test_it_works_when_compression_on_upload_is_off(): void
    {
        config(['statamic.compressor.on_upload' => false]);
        $this->upload('a.jpg');

        Compressor::fake([['contents' => 'small']]);

        $this->artisan('compressor:assets')->assertSuccessful();

        Compressor::assertCompressed('a.jpg', 'assets');
    }

    public function test_it_fails_for_an_unknown_container_a_missing_key_and_converting_options(): void
    {
        $this->artisan('compressor:assets', ['container' => 'nope'])
            ->expectsOutputToContain('There is no asset container "nope".')
            ->assertFailed();

        config(['statamic.compressor.options' => ['image' => ['output' => ['format' => 'webp']]]]);

        $this->artisan('compressor:assets')->expectsOutputToContain('image.output.format')->assertFailed();

        config(['compressor.key' => null]);

        $this->artisan('compressor:assets')->expectsOutputToContain('COMPRESSOR_API_KEY')->assertFailed();
    }

    public function test_the_status_shows_the_quota_and_the_settings(): void
    {
        AccountFake::install(['limit' => 200_000_000, 'used' => 50_000_000, 'remaining' => 150_000_000, 'period' => 'once', 'resets_at' => null]);

        config(['statamic.compressor.containers.only' => ['main']]);

        $this->artisan('compressor:status')
            ->expectsOutputToContain('one-time')
            ->expectsOutputToContain('only main')
            ->assertSuccessful();
    }

    public function test_the_status_of_an_account_without_quota(): void
    {
        AccountFake::install(null);

        $this->artisan('compressor:status')->expectsOutputToContain('billed by usage')->assertSuccessful();
    }

    public function test_the_status_fails_without_a_key_or_when_the_api_cannot_be_reached(): void
    {
        AccountFake::install(new ConnectionException('Could not connect.'));

        $this->artisan('compressor:status')->expectsOutputToContain('could not be read')->assertFailed();

        config(['compressor.key' => null]);

        $this->artisan('compressor:status')->expectsOutputToContain('COMPRESSOR_API_KEY')->assertFailed();
    }
}
