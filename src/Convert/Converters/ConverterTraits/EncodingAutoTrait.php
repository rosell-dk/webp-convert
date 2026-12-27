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
    abstract public function getMimeTypeOfSource();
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
     * Whether this converter (in the build/version actually available) can
     * encode an animated WebP with per-frame mixed lossy/lossless encoding
     * in a single pass - gif2webp's "-mixed" flag, libvips webpsave's
     * "mixed" option, ie libwebp's WebPAnimEncoderOptions.allow_mixed.
     *
     * Converters override this to opt in. It is only consulted for GIF
     * sources converted with encoding=auto (see ::isMixedEncodingActive());
     * explicit lossy/lossless encodings are never affected.
     *
     * @return boolean
     */
    public function supportsMixedEncoding()
    {
        return false;
    }

    /**
     * Effective kmin (minimum frames between keyframes in animated WebP).
     *
     * When the "kmin" option is not set (null), webp-convert provides its own
     * default rather than leaving the choice to each converter, so the
     * keyframe policy is consistent no matter which converter ends up
     * converting: 9 for lossless encoding, 3 otherwise (lossy and mixed).
     * These mirror libwebp's own defaults (gif2webp, ImageMagick's coder).
     *
     * @return integer
     */
    protected function getEffectiveKmin()
    {
        $options = $this->getOptions();
        if (!is_null($options['kmin'])) {
            return $options['kmin'];
        }
        return ($options['encoding'] == 'lossless') ? 9 : 3;
    }

    /**
     * Effective kmax (maximum frames between keyframes in animated WebP).
     * See ::getEffectiveKmin() - defaults to 17 for lossless, 5 otherwise.
     *
     * @return integer
     */
    protected function getEffectiveKmax()
    {
        $options = $this->getOptions();
        if (!is_null($options['kmax'])) {
            return $options['kmax'];
        }
        return ($options['encoding'] == 'lossless') ? 17 : 5;
    }

    /**
     * Whether the current conversion should use mixed encoding: encoding is
     * "auto", the encoding-auto-mixed option is enabled, the source is a GIF
     * and this converter supports mixed encoding. In that case the two-pass
     * lossy/lossless selection is bypassed and ::doActualConvert() runs once;
     * the converter's own encoding code adds its mixed flag/option when this
     * returns true (and must, for the bypass to have its intended effect).
     *
     * @return boolean
     */
    protected function isMixedEncodingActive()
    {
        if ($this->passOnEncodingAuto() || !$this->supportsLossless() || !$this->supportsMixedEncoding()) {
            return false;
        }
        $options = $this->getOptions();
        return ($options['encoding'] == 'auto')
            && !empty($options['encoding-auto-mixed'])
            && ($this->getMimeTypeOfSource() == 'image/gif');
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
        if ($this->isMixedEncodingActive()) {
            // Single mixed conversion instead of the two-pass selection.
            // The converter's doActualConvert() adds its mixed flag/option
            // (gif2webp -mixed, libvips webpsave "mixed", ...) in this case
            $this->logLn(
                'Encoding is set to auto and encoding-auto-mixed is enabled: converting in a single ' .
                'pass with mixed lossy/lossless encoding per frame'
            );
            $this->doActualConvert();
        } elseif (!$this->passOnEncodingAuto()
            && ($this->getOptions()['encoding'] == 'auto')
            && $this->supportsLossless()
        ) {
            $this->convertTwoAndSelectSmallest();
        } else {
            $this->doActualConvert();
        }
    }
}
