<?php

namespace WebPConvert\Tests\Convert\TestConverters;

use WebPConvert\Convert\Converters\AbstractConverter;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperational\SystemRequirementsNotMetException;

/**
 * Fake static-only converter for APNG: like Gd, it can only write the first
 * frame of an animated PNG. It fails when a static result is not acceptable
 * (see AbstractConverter::getAnimationLossAcceptance()).
 */
class StaticOnlyAnimatedPngConverter extends AbstractConverter
{

    public static $attempts = 0;

    public function checkConvertability()
    {
        if ($this->isAnimatedPngSource() && $this->getAnimationLossAcceptance() === null) {
            throw new SystemRequirementsNotMetException(
                'StaticOnlyAnimatedPngConverter cannot preserve animation'
            );
        }
    }

    public function doActualConvert()
    {
        self::$attempts++;
        file_put_contents($this->destination, 'STATIC-WEBP');
    }
}
