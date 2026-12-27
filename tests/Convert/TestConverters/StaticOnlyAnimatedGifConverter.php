<?php

namespace WebPConvert\Tests\Convert\TestConverters;

use WebPConvert\Convert\Converters\AbstractConverter;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperational\SystemRequirementsNotMetException;

/**
 * Fake static-only converter: like Gd, it can only write the first frame of
 * an animated GIF. It honours allow-animation-loss the same way: fail when
 * animation loss is not allowed, otherwise write a static result.
 */
class StaticOnlyAnimatedGifConverter extends AbstractConverter
{

    public static $attempts = 0;

    public function checkConvertability()
    {
        if ($this->isAnimatedGifSource() && empty($this->options['allow-animation-loss'])) {
            throw new SystemRequirementsNotMetException(
                'StaticOnlyAnimatedGifConverter cannot preserve animation'
            );
        }
    }

    public function doActualConvert()
    {
        self::$attempts++;
        file_put_contents($this->destination, 'STATIC-WEBP');
    }
}
