<?php

namespace WebPConvert\Convert\Converters;

use WebPConvert\Convert\Converters\AbstractConverter;
use WebPConvert\Convert\Converters\ConverterTraits\ExecTrait;
use WebPConvert\Convert\Converters\ConverterTraits\EncodingAutoTrait;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperational\SystemRequirementsNotMetException;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use WebPConvert\Helpers\GifInfo;
use WebPConvert\Helpers\PngInfo;
use WebPConvert\Helpers\WebpInfo;
use WebPConvert\Options\OptionFactory;
use ExecWithFallback\ExecWithFallback;

//use WebPConvert\Convert\Exceptions\ConversionFailed\InvalidInput\TargetNotFoundException;

/**
 * Convert images to webp by calling imagemagick binary.
 *
 * @package    WebPConvert
 * @author     Bjørn Rosell <it@rosell.dk>
 * @since      Class available since Release 2.0.0
 */
class FFMpeg extends AbstractConverter
{
    use ExecTrait;
    use EncodingAutoTrait;

    protected function getUnsupportedDefaultOptions()
    {
        return [
            'alpha-quality',
            'auto-filter',
            'low-memory',
            'metadata',
            'near-lossless',
            'sharp-yuv',
            'size-in-percentage',
        ];
    }

    /**
     * Get the options unique for this converter
     *
     * @return  array  Array of options
     */
    public function getUniqueOptions($imageType)
    {
        return OptionFactory::createOptions([
            self::niceOption()
        ]);
    }

    private function getPath()
    {
        if (defined('WEBPCONVERT_FFMPEG_PATH')) {
            return constant('WEBPCONVERT_FFMPEG_PATH');
        }
        if (!empty(getenv('WEBPCONVERT_FFMPEG_PATH'))) {
            return getenv('WEBPCONVERT_FFMPEG_PATH');
        }
        return 'ffmpeg';
    }

    public function isInstalled()
    {
        ExecWithFallback::exec($this->getPath() . ' -version 2>&1', $output, $returnCode);
        return ($returnCode == 0);
    }

    // Check if webp delegate is installed
    public function isWebPDelegateInstalled()
    {
        ExecWithFallback::exec($this->getPath() . ' -version 2>&1', $output, $returnCode);
        foreach ($output as $line) {
            if (preg_match('# --enable-libwebp#i', $line)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if this ffmpeg build has the libwebp_anim encoder.
     *
     * --enable-libwebp alone does not guarantee it: at build time ffmpeg also
     * needs libwebpmux (libwebp >= 0.5), otherwise configure warns "using
     * libwebp without libwebpmux" and only enables the still encoder.
     * The anim encoder has been in ffmpeg since 2.7 (2015).
     *
     * @return boolean
     */
    public function isLibwebpAnimEncoderAvailable()
    {
        $output = [];
        ExecWithFallback::exec($this->getPath() . ' -encoders 2>&1', $output, $returnCode);
        if (is_array($output)) {
            foreach ($output as $line) {
                if (preg_match('#libwebp_anim#', $line)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Check (general) operationality of imagack converter executable
     *
     * @throws SystemRequirementsNotMetException  if system requirements are not met
     */
    public function checkOperationality()
    {
        $this->checkOperationalityExecTrait();

        if (!$this->isInstalled()) {
            throw new SystemRequirementsNotMetException(
                'ffmpeg is not installed (cannot execute: "' . $this->getPath() . '")'
            );
        }
        if (!$this->isWebPDelegateInstalled()) {
            throw new SystemRequirementsNotMetException('ffmpeg was compiled without libwebp');
        }
    }

    /**
     * Build command line options
     *
     * @return string
     */
    private function createCommandLineOptions()
    {
        // PS: Available webp options for ffmpeg are documented here:
        // https://www.ffmpeg.org/ffmpeg-codecs.html#libwebp

        $commandArguments = [];

        $commandArguments[] = '-i';
        $commandArguments[] = escapeshellarg($this->source);

        // preset. Appears first in the list as recommended in the cwebp docs
        if (!is_null($this->options['preset'])) {
            if ($this->options['preset'] != 'none') {
                $commandArguments[] = '-preset ' . $this->options['preset'];
            }
        }

        // Overwrite existing files?, yes!
        $commandArguments[] = '-y';

        if ($this->isQualityDetectionRequiredButFailing()) {
            // quality:auto was specified, but could not be determined.
            // we cannot apply the max-quality logic, but we can provide auto quality
            // simply by not specifying the quality option.
        } else {
            $commandArguments[] = '-qscale ' . escapeshellarg($this->getCalculatedQuality());
        }
        if ($this->options['encoding'] == 'lossless') {
            $commandArguments[] = '-lossless 1';
        } else {
            $commandArguments[] = '-lossless 0';
        }

        if ($this->options['metadata'] == 'none') {
            // Unfortunately there seems to be no easy solution available for removing all metadata.
        }

        // compression_level maps to method, according to https://www.ffmpeg.org/ffmpeg-codecs.html#libwebp
        $commandArguments[] = '-compression_level ' . $this->options['method'];

        if ($this->isAnimatedSource()) {
            if ($this->getEffectivePreserveAnimation()) {
                // Preserve the animation (and its looping) in the animated WebP.
                // ffmpeg's default encoder selection for .webp output is not
                // guaranteed to animate on all builds, so request the animated
                // encoder explicitly - when this build has it. Builds without it
                // (compiled without libwebpmux, or ffmpeg < 2.7) fall back to
                // default selection, and the ANIM post-check in doActualConvert()
                // catches animation loss on those
                if ($this->isLibwebpAnimEncoderAvailable()) {
                    $commandArguments[] = '-c:v libwebp_anim';
                } else {
                    $this->logLn(
                        'Note: This ffmpeg build does not have the libwebp_anim encoder, so animation ' .
                        'may not be preserved. Building ffmpeg with --enable-libwebp against libwebp ' .
                        'with libwebpmux support provides the encoder',
                        'italic'
                    );
                }
                // The webp muxer's default loop count is 1 (play once) and it does
                // not inherit the source loop count, so pass it explicitly (from
                // the GIF NETSCAPE2.0 extension or the APNG acTL chunk)
                $commandArguments[] = '-loop ' . $this->getLoopCountOfSource();
            } else {
                // Deliberate static result (preserve-animation resolved to
                // false): encode the first frame only. ffmpeg would otherwise
                // happily animate an APNG/GIF source with default settings.
                $commandArguments[] = '-frames:v 1';
                $this->logLn(
                    'Note: Producing a static WebP (first frame only) because preserve-animation ' .
                    'is false for this source',
                    'italic'
                );
            }
        }

        $commandArguments[] = escapeshellarg($this->destination);


        return implode(' ', $commandArguments);
    }

    protected function doActualConvert()
    {
        //$this->logLn($this->getVersion());

        $command = $this->getPath() . ' ' . $this->createCommandLineOptions() . ' 2>&1';

        $useNice = ($this->options['use-nice'] && $this->checkNiceSupport());
        if ($useNice) {
            $command = 'nice ' . $command;
        }
        $this->logLn('Executing command: ' . $command);
        ExecWithFallback::exec($command, $output, $returnCode);

        $this->logExecOutput($output);
        if ($returnCode == 0) {
            $this->logLn('success');
        } else {
            $this->logLn('return code: ' . $returnCode);
        }

        if ($returnCode == 127) {
            throw new SystemRequirementsNotMetException('ffmpeg is not installed');
        }
        if ($returnCode != 0) {
            throw new SystemRequirementsNotMetException('The exec() call failed');
        }

        if (($returnCode == 0) && file_exists($this->destination) && $this->isAnimatedSource() &&
            $this->getEffectivePreserveAnimation() && !WebpInfo::isAnimated($this->destination)) {
            // Some ffmpeg builds cannot write animated WebP and produce a
            // static result instead. Never lose animation silently - fail this
            // converter so the Stack can fall back. (With preserve-animation
            // resolved to false we deliberately asked for a static result, so
            // there is nothing to check here.)
            $acceptance = $this->getAnimationLossAcceptance();
            if ($acceptance === 'identical-frames') {
                $this->logLn(
                    'Note: All frames are identical, so the static WebP is visually ' .
                    'equivalent to the animation - accepting the static result'
                );
            } elseif ($acceptance === null) {
                @unlink($this->destination);
                throw new ConversionFailedException(
                    'FFMpeg did not preserve animation when converting this image to WebP ' .
                    '(the resulting WebP is static). ' .
                    'Preserving animation requires an ffmpeg build with the libwebp_anim encoder ' .
                    '(ffmpeg 2.7 or later, built with --enable-libwebp against libwebp with ' .
                    'libwebpmux support; check with "ffmpeg -encoders | grep libwebp_anim"). ' .
                    'Note that if all frames are identical, the encoder may write a static ' .
                    'WebP even when animated support is present. ' .
                    'If you would prefer converting only the first frame, ' .
                    'set the preserve-animation option to false, ' .
                    'set the allow-animation-loss option to true, or use another converter'
                );
            } else {
                $this->logLn(
                    'Warning: FFMpeg did not preserve animation when converting this image to WebP. ' .
                    'The resulting WebP is static (first frame only). ' .
                    'This ffmpeg build may lack the libwebp_anim encoder, which is required to ' .
                    'preserve animation (check with "ffmpeg -encoders | grep libwebp_anim"). ' .
                    'Note that if all frames are identical, the encoder may write a static ' .
                    'WebP even when animated support is present. ' .
                    'Continuing because allow-animation-loss is true'
                );
            }
        }
    }

    /**
     * Get the loop count of the animated source for the webp muxer -loop option.
     * 0 means loop indefinitely. A GIF without a NETSCAPE2.0 looping
     * extension plays once, hence the default of 1; an APNG carries its loop
     * count (num_plays) in the acTL chunk.
     *
     * @return integer
     */
    private function getLoopCountOfSource()
    {
        $isPng = ($this->getMimeTypeOfSource() == 'image/png');
        try {
            $loopCount = $isPng ? PngInfo::getLoopCount($this->source) : GifInfo::getLoopCount($this->source);
        } catch (\WebPConvert\Exceptions\InvalidInputException $e) {
            $this->logLn(
                'Note: The ' . ($isPng ? 'PNG' : 'GIF') . ' source could not be inspected for loop count: ' .
                $e->getMessage(),
                'italic'
            );
            return 1;
        }
        return ($loopCount === null) ? 1 : $loopCount;
    }
}
