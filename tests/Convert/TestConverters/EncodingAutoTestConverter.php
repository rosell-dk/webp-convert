<?php

namespace WebPConvert\Tests\Convert\TestConverters;

use WebPConvert\Convert\Converters\AbstractConverter;
use WebPConvert\Convert\Converters\ConverterTraits\EncodingAutoTrait;
use WebPConvert\Convert\Exceptions\ConversionFailedException;

class EncodingAutoTestConverter extends AbstractConverter
{
    use EncodingAutoTrait;

    /** @var callable|null */
    public $behaviour;

    protected function doActualConvert()
    {
        if (is_callable($this->behaviour)) {
            call_user_func($this->behaviour, $this);
            return;
        }

        // Default: create a valid-ish file. Make lossless slightly smaller than lossy.
        $destination = $this->getDestination();
        if (substr($destination, -strlen('.webp')) !== '.webp') {
            throw new ConversionFailedException('Unexpected destination: ' . $destination);
        }
        if (strpos($destination, '.lossless.') !== false) {
            file_put_contents($destination, str_repeat('L', 100));
        } elseif (strpos($destination, '.lossy.') !== false) {
            file_put_contents($destination, str_repeat('Y', 200));
        } else {
            file_put_contents($destination, 'single');
        }
    }
}
