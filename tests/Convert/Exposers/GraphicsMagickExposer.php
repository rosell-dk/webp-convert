<?php

namespace WebPConvert\Tests\Convert\Exposers;

class GraphicsMagickExposer extends AbstractConverterExposer
{
    public function selectGraphicsMagickBinary($candidates, $verifier = null)
    {
        return $this->callPrivateFunction('selectGraphicsMagickBinary', null, $candidates, $verifier);
    }

    public function isGraphicsMagickVersionOutput($output, $returnCode)
    {
        return $this->callPrivateFunction('isGraphicsMagickVersionOutput', null, $output, $returnCode);
    }

    public function getPath()
    {
        return $this->callPrivateFunction('getPath');
    }

    public function getBinaryPath()
    {
        return $this->getPrivateProperty('binaryPath');
    }
}
