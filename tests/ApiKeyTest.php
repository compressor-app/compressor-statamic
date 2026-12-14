<?php

declare(strict_types=1);

namespace Compressor\Statamic\Tests;

use Compressor\Exception\AuthenticationException;
use Compressor\Exception\InternalServerException;
use Compressor\Statamic\Account;
use Compressor\Statamic\Settings;
use Compressor\Statamic\SettingsBlueprint;
use Compressor\Statamic\Tests\Fixtures\AccountFake;
use Statamic\Facades\Addon;

class ApiKeyTest extends TestCase
{
    private const QUOTA = ['limit' => 10_000_000_000, 'used' => 1_000_000_000, 'remaining' => 9_000_000_000, 'period' => 'once'];

    public function test_a_key_the_api_accepts_is_saved_and_takes_the_place_of_the_environment(): void
    {
        // The key being saved is the configured one here, so that the fake answers for it.
        AccountFake::install(self::QUOTA);

        $this->actingAs($this->superUser())
            ->patchJson($this->settingsUrl(), ['api_key' => 'test-key'])
            ->assertOk();

        $this->assertSame('test-key', Addon::get(Settings::ADDON)->settings()->get('api_key'));

        config(['compressor.key' => 'the-key-of-the-environment']);
        app(Settings::class)->applyApiKey();

        $this->assertSame('test-key', config('compressor.key'));
        $this->assertTrue(app(Settings::class)->keyIsFromSettings());
    }

    public function test_a_key_the_api_refuses_is_not_saved(): void
    {
        AccountFake::install(new AuthenticationException('Invalid API key.', 401));

        $this->actingAs($this->superUser())
            ->patchJson($this->settingsUrl(), ['api_key' => 'test-key'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['api_key' => 'does not accept this key']);

        $this->assertNull(Addon::get(Settings::ADDON)->settings()->get('api_key'));
    }

    public function test_a_key_that_cannot_be_checked_is_saved(): void
    {
        AccountFake::install(new InternalServerException('Down.', 500));

        $this->actingAs($this->superUser())
            ->patchJson($this->settingsUrl(), ['api_key' => 'test-key'])
            ->assertOk();

        $this->assertSame(Account::UNREACHABLE, app(Account::class)->status()['state']);
    }

    public function test_an_empty_field_leaves_the_key_of_the_environment(): void
    {
        AccountFake::install(self::QUOTA);

        $this->actingAs($this->superUser())->patchJson($this->settingsUrl(), ['api_key' => null])->assertOk();

        app(Settings::class)->applyApiKey();

        $this->assertSame('test-key', config('compressor.key'));
        $this->assertFalse(app(Settings::class)->keyIsFromSettings());
    }

    public function test_the_settings_page_says_what_the_key_belongs_to(): void
    {
        AccountFake::install(self::QUOTA);

        $html = $this->statusHtml();

        $this->assertStringContainsString('Connected with the key &quot;Production&quot;', $html);
        $this->assertStringContainsString('COMPRESSOR_API_KEY in the environment is in use', $html);
        $this->assertStringContainsString('1 GB of 10 GB', $html);
        $this->assertStringContainsString('9 GB', $html);
    }

    public function test_the_settings_page_says_when_there_is_no_key_or_it_is_refused(): void
    {
        config(['compressor.key' => null]);
        $this->assertStringContainsString('No API key yet', $this->statusHtml());

        config(['compressor.key' => 'test-key']);
        AccountFake::install(new AuthenticationException('Invalid API key.', 401));
        $this->assertStringContainsString('does not accept this key', $this->statusHtml());
    }

    private function statusHtml(): string
    {
        $fields = app(SettingsBlueprint::class)->contents()['tabs']['main']['sections'][0]['fields'];

        return collect($fields)->firstWhere('handle', 'api_key_status')['field']['html'];
    }

    private function settingsUrl(): string
    {
        return cp_route('addons.settings.update', 'compressor-statamic');
    }
}
