<?php

namespace WebPConvert\Tests\Convert\Exposers;

class ImageMagickExposer extends AbstractConverterExposer
{
    public function selectImageMagickBinary($candidates, $verifier = null)
    {
        return $this->callPrivateFunction('selectImageMagickBinary', null, $candidates, $verifier);
    }

    public function isVerifiableAsImageMagick($candidate)
    {
        return $this->callPrivateFunction('isImageMagickBinary', null, $candidate);
    }

    public function isUnrelatedWindowsConvert($candidate, $isWindows = null)
    {
        return $this->callPrivateFunction('isUnrelatedWindowsConvert', null, $candidate, $isWindows);
    }

    public function getConvertSubCommand($binaryPath)
    {
        return $this->callPrivateFunction('getConvertSubCommand', null, $binaryPath);
    }
}
