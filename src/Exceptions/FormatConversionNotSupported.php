<?php

declare(strict_types=1);

namespace Compressor\Statamic\Exceptions;

/**
 * The configured options convert assets to another format, which cannot be
 * done in place.
 */
final class FormatConversionNotSupported extends \InvalidArgumentException
{
    public static function for(string $kind): self
    {
        return new self(sprintf(
            'The option "%s.output.format" cannot be used for assets: an asset is compressed in place, and a new format '
            .'would change its path and break every reference to it. Remove it from "options" in config/statamic/compressor.php.',
            $kind,
        ));
    }
}
