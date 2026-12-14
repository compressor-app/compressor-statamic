<?php

declare(strict_types=1);

namespace Compressor\Statamic;

use Compressor\Statamic\Rules\ValidApiKey;

/**
 * The form of the settings page of the addon in the control panel.
 */
class SettingsBlueprint
{
    public function __construct(protected Settings $settings) {}

    /**
     * The blueprint, with the values of the configuration file as defaults.
     *
     * @return array<string, mixed>
     */
    public function contents(): array
    {
        $defaults = $this->settings->defaults();

        $levels = [];

        foreach (Settings::KINDS as $kind) {
            $levels[] = $this->field($kind.'_compression', [
                'type' => 'select',
                'display' => $this->text($kind),
                'options' => [
                    'medium' => $this->text('level_medium'),
                    'high' => $this->text('level_high'),
                    'ultra' => $this->text('level_ultra'),
                ],
                'placeholder' => $this->text('level_default'),
                'clearable' => true,
                'width' => 25,
            ], $defaults);
        }

        return ['tabs' => ['main' => ['sections' => [
            [
                'display' => $this->text('account'),
                'fields' => [
                    ['handle' => 'api_key', 'field' => [
                        'type' => 'text',
                        'input_type' => 'password',
                        'display' => $this->text('api_key'),
                        'instructions' => $this->text('api_key_instructions'),
                        'validate' => ['nullable', 'string', 'new \\'.ValidApiKey::class],
                    ]],
                    ['handle' => 'api_key_status', 'field' => [
                        'type' => 'html',
                        'display' => $this->text('api_key_status'),
                        'html' => view('compressor-statamic::key-status', $this->keyStatus())->render(), // @phpstan-ignore argument.type
                    ]],
                ],
            ],
            [
                'display' => $this->text('uploads'),
                'fields' => [
                    $this->field('on_upload', ['type' => 'toggle', 'instructions' => $this->text('on_upload_instructions')], $defaults),
                    $this->field('containers_only', ['type' => 'asset_container', 'mode' => 'select', 'instructions' => $this->text('containers_only_instructions'), 'width' => 50], $defaults),
                    $this->field('containers_except', ['type' => 'asset_container', 'mode' => 'select', 'instructions' => $this->text('containers_except_instructions'), 'width' => 50], $defaults),
                ],
            ],
            [
                'display' => $this->text('safety'),
                'fields' => [
                    $this->field('keep_originals', ['type' => 'toggle', 'instructions' => $this->text('keep_originals_instructions')], $defaults),
                    $this->field('glide', ['type' => 'toggle', 'instructions' => $this->text('glide_instructions')], $defaults),
                ],
            ],
            [
                'display' => $this->text('compression'),
                'instructions' => $this->text('compression_instructions'),
                'fields' => $levels,
            ],
            [
                'display' => $this->text('files'),
                'fields' => [
                    $this->field('skip_extensions', ['type' => 'taggable', 'instructions' => $this->text('skip_extensions_instructions'), 'width' => 50], $defaults),
                    $this->field('skip_mime_types', ['type' => 'taggable', 'instructions' => $this->text('skip_mime_types_instructions'), 'width' => 50], $defaults),
                    $this->field('min_size', ['type' => 'integer', 'append' => 'KB', 'validate' => ['nullable', 'integer', 'min:0'], 'instructions' => $this->text('min_size_instructions'), 'width' => 50], $defaults),
                    $this->field('max_size', ['type' => 'integer', 'append' => 'MB', 'validate' => ['nullable', 'integer', 'min:1'], 'instructions' => $this->text('max_size_instructions'), 'width' => 50], $defaults),
                ],
            ],
        ]]]];
    }

    /**
     * What the settings page says about the key in use.
     *
     * @return array<string, mixed>
     */
    protected function keyStatus(): array
    {
        $status = app(Account::class)->status();

        return [
            'state' => $status['state'],
            'key' => $status['key'],
            'fromSettings' => $this->settings->keyIsFromSettings(),
            'figures' => $status['state'] === Account::OK ? array_slice(app(Presenter::class)->figures(), 1) : [],
        ];
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  array<string, mixed>  $defaults
     * @return array{handle: string, field: array<string, mixed>}
     */
    protected function field(string $handle, array $config, array $defaults): array
    {
        return ['handle' => $handle, 'field' => [
            'display' => $this->text($handle),
            ...$config,
            'default' => $defaults[$handle] ?? null,
        ]];
    }

    protected function text(string $key): string
    {
        return (string) __('compressor-statamic::messages.settings.'.$key);
    }
}
