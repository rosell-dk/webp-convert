<?php

namespace WebPConvert\Tests\Convert\Exposers;

class ImagickExposer extends AbstractConverterExposer
{
    public function isMultiFrameGifSource($numberOfImages)
    {
        return $this->callPrivateFunction('isMultiFrameGifSource', null, $numberOfImages);
    }
}
