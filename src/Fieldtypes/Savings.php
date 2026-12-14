<?php

declare(strict_types=1);

namespace Compressor\Statamic\Fieldtypes;

use Compressor\Statamic\Savings as SavingsText;
use Statamic\Assets\Asset;
use Statamic\Fields\Fieldtype;

/**
 * Shows what compression saved on an asset: a column in the asset list, and
 * a panel in the asset editor. It stores nothing. The addon adds it to the
 * blueprint of every asset container; it cannot be picked in the blueprint
 * editor.
 */
class Savings extends Fieldtype
{
    public const HANDLE = 'compressor_savings';

    /** @var string */
    protected static $handle = self::HANDLE;

    // The control panel's own HTML field draws the panel: no script to build or publish.
    /** @var string */
    protected $component = 'html';

    /** @var bool */
    protected $selectable = false;

    /** @var array<int, string> */
    protected $categories = ['special'];

    public function preProcessIndex(mixed $data): ?string
    {
        $asset = $this->field()?->parent();

        return $asset instanceof Asset ? app(SavingsText::class)->short($asset) : null;
    }

    public function preProcess(mixed $data): mixed
    {
        return null;
    }

    public function process(mixed $data): mixed
    {
        return null;
    }
}
