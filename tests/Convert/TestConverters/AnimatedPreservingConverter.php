<?php

namespace WebPConvert\Tests\Convert\TestConverters;

use WebPConvert\Convert\Converters\AbstractConverter;

/**
 * Fake converter that preserves animation (and produces a static result for
 * non-animated sources).
 */
class AnimatedPreservingConverter extends AbstractConverter
{

    public static $attempts = 0;

    public function doActualConvert()
    {
        self::$attempts++;
        file_put_contents($this->destination, 'ANIMATED-WEBP');
    }
}
