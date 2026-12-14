<?php

declare(strict_types=1);

namespace Compressor\Statamic\Tests;

use Compressor\Laravel\Facades\Compressor;
use Compressor\Statamic\Fieldtypes\Savings as SavingsFieldtype;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Blink;

class SavingsFieldTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Compressor::fake([['contents' => str_repeat('s', 400)]]);

        $this->upload('a.jpg', str_repeat('a', 1000));

        config(['statamic.compressor.on_upload' => false]);
        $this->upload('later.jpg');

        Blink::flush();
    }

    public function test_the_asset_list_has_a_column_next_to_the_size(): void
    {
        $columns = AssetContainer::find('main')->blueprint()->columns();

        $this->assertSame('Compression', $columns->get(SavingsFieldtype::HANDLE)->label());
        $this->assertTrue($columns->get(SavingsFieldtype::HANDLE)->listable());

        // The list fills in the file and the size in the places kept for them.
        $this->assertSame(['basename', 'size', SavingsFieldtype::HANDLE], $columns->keys()->slice(-3)->values()->all());
    }

    public function test_the_asset_list_says_what_each_file_saved(): void
    {
        $this->actingAs($this->superUser());

        $rows = collect($this->getJson(cp_route('assets.browse.index').'/folders/main')
            ->assertOk()
            ->json('data'))->keyBy('basename');

        $this->assertSame('60% smaller, 600 B saved', $rows['a.jpg'][SavingsFieldtype::HANDLE]);
        $this->assertSame('Not compressed', $rows['later.jpg'][SavingsFieldtype::HANDLE]);
    }

    public function test_the_asset_editor_shows_the_sizes_before_and_after(): void
    {
        $config = $this->asset('a.jpg')->blueprint()->field(SavingsFieldtype::HANDLE)->toPublishArray();

        $this->assertSame('html', $config['component']);
        $this->assertStringContainsString('60% smaller', $config['html']);
        $this->assertStringContainsString('1 KB before, 400 B now: 600 B saved.', $config['html']);
        $this->assertStringContainsString('Revert to original', $config['html']);

        $this->assertStringContainsString('not compressed', $this->asset('later.jpg')->blueprint()->field(SavingsFieldtype::HANDLE)->toPublishArray()['html']);
    }

    public function test_the_field_stores_nothing_and_stays_out_of_the_blueprint_file(): void
    {
        $fields = $this->asset('a.jpg')->blueprint()->fields()->addValues([SavingsFieldtype::HANDLE => 'x'])->process()->values();

        $this->assertNull($fields->get(SavingsFieldtype::HANDLE));
        $this->assertArrayNotHasKey(SavingsFieldtype::HANDLE, AssetContainer::find('main')->blueprint()->fields()->all()->filter(fn ($f) => $f->fieldtype()->selectable())->all());
    }

    public function test_the_column_can_be_turned_off(): void
    {
        config(['statamic.compressor.savings_field' => false]);

        $this->assertFalse(AssetContainer::find('main')->blueprint()->hasField(SavingsFieldtype::HANDLE));
    }
}
