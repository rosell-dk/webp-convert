<?php

//namespace WebPConvert\Convert\Converters\BaseTraits;
namespace WebPConvert\Convert\Converters\ConverterTraits;

use WebPConvert\Convert\Exceptions\ConversionFailedException;

/**
 * Trait for converters that supports lossless encoding and thus the "lossless:auto" option.
 *
 * @package    WebPConvert
 * @author     Bjørn Rosell <it@rosell.dk>
 * @since      Class available since Release 2.0.0
 */
trait EncodingAutoTrait
{

    abstract protected function doActualConvert();
    abstract public function getSource();
    abstract public function getDestination();
    abstract public function setDestination($destination);
    abstract public function getOptions();
    abstract protected function setOption($optionName, $optionValue);
    abstract protected function logLn($msg, $style = '');
    abstract protected function log($msg, $style = '');
    abstract protected function ln();
    abstract protected function logReduction($source, $destination);

    public function supportsLossless()
    {
        return true;
    }

    /** Default is to not pass "lossless:auto" on, but implement it.
     *
     *  The Stack converter passes it on (it does not even use this trait)
     *  WPC currently implements it, but this might be configurable in the future.
     *
     */
    public function passOnEncodingAuto()
    {
        return false;
    }

    /**
     * Get file size, or null if the file is missing/unreadable/empty.
     *
     * @param  string $path
     * @return int|null
     */
    private function getFileSizeOrNull($path)
    {
        $canControlWarnings = method_exists($this, 'disableWarningsTemporarily')
            && method_exists($this, 'reenableWarnings');
        if ($canControlWarnings) {
            $this->disableWarningsTemporarily();
        }

        $isFile = @is_file($path);
        $size = false;
        if ($isFile) {
            $size = @filesize($path);
        }

        if ($canControlWarnings) {
            $this->reenableWarnings();
        }

        if (!$isFile || $size === false || $size === 0) {
            return null;
        }
        return $size;
    }

    private function convertTwoAndSelectSmallest()
    {
        $destination = $this->getDestination();
        // getmypid() is not available on all hosts (Kinsta disables it, for example).
        // It is only used to make the temp file names more unique, so fall back to
        // the uniqueness that uniqid() already provides.
        $pid = function_exists('getmypid') ? @getmypid() : '';
        $unique = str_replace('.', '', uniqid('', true)) . ($pid ? '-' . $pid : '');
        $destinationLossless = $destination . '.lossless.' . $unique . '.webp';
        $destinationLossy = $destination . '.lossy.' . $unique . '.webp';

        $this->logLn(
            'Encoding is set to auto - converting to both lossless and lossy and selecting the smallest file'
        );

        try {
            $this->ln();
            $this->logLn('Converting to lossy');
            $this->setDestination($destinationLossy);
            $this->setOption('encoding', 'lossy');
            $this->doActualConvert();
            $this->log('Reduction: ');
            $this->logReduction($this->getSource(), $destinationLossy);
            $this->ln();

            $this->logLn('Converting to lossless');
            $this->setDestination($destinationLossless);
            $this->setOption('encoding', 'lossless');
            $this->doActualConvert();
            $this->log('Reduction: ');
            $this->logReduction($this->getSource(), $destinationLossless);
            $this->ln();

            $losslessSize = $this->getFileSizeOrNull($destinationLossless);
            $lossySize = $this->getFileSizeOrNull($destinationLossy);

            if (($losslessSize === null) && ($lossySize === null)) {
                throw new ConversionFailedException(
                    'Neither the lossless nor the lossy conversion produced a usable file'
                );
            }

            if ($lossySize === null) {
                $this->logLn('Lossy result is missing - picking lossless');
                $selected = $destinationLossless;
                $deselected = $destinationLossy;
            } elseif ($losslessSize === null) {
                $this->logLn('Lossless result is missing - picking lossy');
                $selected = $destinationLossy;
                $deselected = $destinationLossless;
            } elseif ($losslessSize > $lossySize) {
                $this->logLn('Picking lossy');
                $selected = $destinationLossy;
                $deselected = $destinationLossless;
            } else {
                $this->logLn('Picking lossless');
                $selected = $destinationLossless;
                $deselected = $destinationLossy;
            }

            $canControlWarnings = method_exists($this, 'disableWarningsTemporarily')
                && method_exists($this, 'reenableWarnings');
            if ($canControlWarnings) {
                $this->disableWarningsTemporarily();
            }

            $deselectedExists = @file_exists($deselected);
            $deselectedUnlinked = $deselectedExists ? @unlink($deselected) : true;
            $renamed = @rename($selected, $destination);
            $copied = false;
            $selectedUnlinked = true;
            if (!$renamed) {
                $copied = @copy($selected, $destination);
                if ($copied && @file_exists($selected)) {
                    $selectedUnlinked = @unlink($selected);
                }
            }
            $destinationExists = @file_exists($destination);

            if ($canControlWarnings) {
                $this->reenableWarnings();
            }

            if ($deselectedExists && !$deselectedUnlinked) {
                $this->logLn('Warning: could not remove temporary file: ' . $deselected);
            }

            if (!$renamed && !$copied) {
                throw new ConversionFailedException(
                    'Failed moving selected conversion result to destination: ' . $destination
                );
            }
            if ($copied && !$selectedUnlinked) {
                $this->logLn('Warning: could not remove temporary file: ' . $selected);
            }

            if (!$destinationExists) {
                throw new ConversionFailedException(
                    'Destination file is not there after selecting smallest encoding: ' . $destination
                );
            }
        } finally {
            $this->setDestination($destination);
            $this->setOption('encoding', 'auto');
            $this->cleanupTempFile($destinationLossless);
            $this->cleanupTempFile($destinationLossy);
        }
    }

    /**
     * @param string $path
     * @return void
     */
    private function cleanupTempFile($path)
    {
        $canControlWarnings = method_exists($this, 'disableWarningsTemporarily')
            && method_exists($this, 'reenableWarnings');
        if ($canControlWarnings) {
            $this->disableWarningsTemporarily();
        }

        $exists = @is_file($path);
        $unlinked = $exists ? @unlink($path) : true;

        if ($canControlWarnings) {
            $this->reenableWarnings();
        }

        if ($exists && !$unlinked) {
            $this->logLn('Warning: could not remove temporary file: ' . $path);
        }
    }

    protected function runActualConvert()
    {
        if (!$this->passOnEncodingAuto() && ($this->getOptions()['encoding'] == 'auto') && $this->supportsLossless()) {
            $this->convertTwoAndSelectSmallest();
        } else {
            $this->doActualConvert();
        }
    }
}
