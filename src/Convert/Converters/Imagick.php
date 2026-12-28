<?php

namespace WebPConvert\Convert\Converters;

use WebPConvert\Convert\Converters\AbstractConverter;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use WebPConvert\Convert\Exceptions\ConversionFailed\FileSystemProblems\CreateDestinationFileException;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperational\SystemRequirementsNotMetException;
use WebPConvert\Convert\Converters\ConverterTraits\EncodingAutoTrait;
use WebPConvert\Helpers\WebpInfo;

//use WebPConvert\Convert\Exceptions\ConversionFailed\InvalidInput\TargetNotFoundException;

/**
 * Convert images to webp using Imagick extension.
 *
 * @package    WebPConvert
 * @author     Bjørn Rosell <it@rosell.dk>
 * @since      Class available since Release 2.0.0
 */
class Imagick extends AbstractConverter
{
    use EncodingAutoTrait;

    protected function getUnsupportedDefaultOptions()
    {
        return [
            'size-in-percentage',
        ];
    }

    /**
     * Check operationality of Imagick converter.
     *
     * Note:
     * It may be that Gd has been compiled without jpeg support or png support.
     * We do not check for this here, as the converter could still be used for the other.
     *
     * @throws SystemRequirementsNotMetException  if system requirements are not met
     * @return void
     */
    public function checkOperationality()
    {
        if (!extension_loaded('imagick')) {
            throw new SystemRequirementsNotMetException('Required iMagick extension is not available.');
        }

        if (!class_exists('\\Imagick')) {
            throw new SystemRequirementsNotMetException(
                'iMagick is installed, but not correctly. The class Imagick is not available'
            );
        }

        $im = new \Imagick();
        if (!in_array('WEBP', $im->queryFormats('WEBP'))) {
            throw new SystemRequirementsNotMetException('iMagick was compiled without WebP support.');
        }
    }

    /**
     * Check if specific file is convertable with current converter / converter settings.
     *
     * @throws SystemRequirementsNotMetException  if Imagick does not support image type
     */
    public function checkConvertability()
    {
        $im = new \Imagick();
        $mimeType = $this->getMimeTypeOfSource();
        switch ($mimeType) {
            case 'image/png':
                if (!in_array('PNG', $im->queryFormats('PNG'))) {
                    throw new SystemRequirementsNotMetException(
                        'Imagick has been compiled without PNG support and can therefore not convert this PNG image.'
                    );
                }
                break;
            case 'image/jpeg':
                if (!in_array('JPEG', $im->queryFormats('JPEG'))) {
                    throw new SystemRequirementsNotMetException(
                        'Imagick has been compiled without Jpeg support and can therefore not convert this Jpeg image.'
                    );
                }
                break;
            case 'image/gif':
                if (!in_array('GIF', $im->queryFormats('GIF'))) {
                    throw new SystemRequirementsNotMetException(
                        'Imagick has been compiled without GIF support and can therefore not convert this GIF image.'
                    );
                }
                break;
        }

        // ImageMagick's PNG coder exposes only the default image of an APNG
        // (getNumberImages() === 1), so an APNG would silently become a
        // static WebP unless a static result is acceptable. Animated GIFs
        // are unaffected: they use the multi-frame path in doActualConvert().
        if ($this->isAnimatedPngSource()) {
            $this->checkAnimationLossIsAllowed(
                'Imagick cannot preserve animation when converting APNG images ' .
                '(ImageMagick\'s PNG coder only exposes the first frame)'
            );
        }
    }

    /**
     * Whether the loaded source should take the animated-GIF preservation path.
     * Other multi-frame sources (for example APNG PNGs) must keep the previous
     * single-image behaviour.
     *
     * @param  int  $numberOfImages  Value of Imagick::getNumberImages()
     * @return boolean
     */
    private function isMultiFrameGifSource($numberOfImages)
    {
        return ($numberOfImages > 1) && ($this->getMimeTypeOfSource() === 'image/gif');
    }

    /**
     * Apply the WebP options to a single image (or frame) of the Imagick object.
     *
     * @param  \Imagick  $image         The image/frame to apply options to
     * @param  array     $options       Merged converter options
     * @param  string    $versionNumber ImageMagick version number (ie "7.1.1-43")
     */
    private function setWebpOptionsOnImage($image, $options, $versionNumber)
    {
        $image->setImageFormat('WEBP');

        if (!is_null($options['preset'])) {
            if ($options['preset'] != 'none') {
                $imageHint = $options['preset'];
                switch ($imageHint) {
                    case 'drawing':
                    case 'icon':
                    case 'text':
                        $imageHint = 'graph';
                        $this->logLn(
                            'The "preset" value was mapped to "graph" because imagick does not support "drawing",' .
                            ' "icon" and "text", but grouped these into one option: "graph".'
                        );
                }
                $image->setOption('webp:image-hint', $imageHint);
            }
        }

        $image->setOption('webp:method', $options['method']);
        $image->setOption('webp:lossless', $options['encoding'] == 'lossless' ? 'true' : 'false');
        $image->setOption('webp:low-memory', $options['low-memory'] ? 'true' : 'false');
        $image->setOption('webp:alpha-quality', $options['alpha-quality']);

        if ($options['near-lossless'] != 100) {
            if (version_compare($versionNumber, '7.0.10-54', '>=')) {
                $image->setOption('webp:near-lossless', $options['near-lossless']);
            } else {
                $this->logLn(
                    'Note: near-lossless is not supported in your version of ImageMagick. ' .
                        'ImageMagic >= 7.0.10-54 is required',
                    'italic'
                );
            }
        }

        if ($options['auto-filter'] === true) {
            $image->setOption('webp:auto-filter', 'true');
        }

        if ($options['sharp-yuv'] === true) {
            if (version_compare($versionNumber, '7.0.8-26', '>=')) {
                $image->setOption('webp:use-sharp-yuv', 'true');
            } else {
                $this->logLn(
                    'Note: "sharp-yuv" option is not supported in your version of ImageMagick. ' .
                      'ImageMagic >= 7.0.8-26 is required',
                    'italic'
                );
            }
        }

        if ($options['metadata'] == 'none') {
            // To strip metadata, we need to use the stripImage() method. However, that method does not only remove
            // metadata, but color profiles as well. We want to keep the color profiles, so we grab it now to be able
            // to restore it. (Thanks, Max Eremin: https://www.php.net/manual/en/imagick.stripimage.php#120380)

            // Grab color profile (to be able to restore them)
            $profiles = $image->getImageProfiles("icc", true);

            // Strip metadata (and color profiles)
            $image->stripImage();

            // Restore color profiles
            if (!empty($profiles)) {
                $image->profileImage("icc", $profiles['icc']);
            }
        }

        if ($this->isQualityDetectionRequiredButFailing()) {
            // Luckily imagick is a big boy, and automatically converts with same quality as
            // source, when the quality isn't set.
            // So we simply do not set quality.
            // This actually kills the max-quality functionality. But I deem that this is more important
            // because setting image quality to something higher than source generates bigger files,
            // but gets you no extra quality. When failing to limit quality, you at least get something
            // out of it
            $this->logLn('Converting without setting quality in order to achieve auto quality');
        } else {
            $image->setImageCompressionQuality($this->getCalculatedQuality());
        }
    }

    /**
     *
     * It may also throw an ImagickException if imagick throws an exception
     * @throws CreateDestinationFileException if imageblob could not be saved to file
     */
    protected function doActualConvert()
    {
        /*
         * More about iMagick's WebP options:
         * - Inspect source code: https://github.com/ImageMagick/ImageMagick/blob/master/coders/webp.c#L559
         *      (search for "webp:")
         * - http://www.imagemagick.org/script/webp.php
         * - https://developers.google.com/speed/webp/docs/cwebp
         * - https://stackoverflow.com/questions/37711492/imagemagick-specific-webp-calls-in-php
         *
         * Animation options: the "webp:*" setOption() calls above go to the
         * same ImageMagick WebP coder as the CLI converter, so the situation
         * is identical there (see the comment in ImageMagick.php): no define
         * exists for mixed per-frame encoding ("allow_mixed" in libwebp) or
         * for kmin/kmax (hardcoded in the coder), so those general options
         * cannot be honored here at present.
         */

        $options = $this->options;

        // This might throw - we let it!
        $im = new \Imagick($this->source);
        //$im = new \Imagick();
        //$im->pingImage($this->source);
        //$im->readImage($this->source);

        $version = \Imagick::getVersion();
        $this->logLn('ImageMagic API version (full): ' . $version['versionString']);

        preg_match('#\d+\.\d+\.\d+[\d\.\-]+#', $version['versionString'], $matches);
        $versionNumber = (isset($matches[0]) ? $matches[0] : 'unknown');
        $this->logLn('ImageMagic API version (just the number): ' . $versionNumber);

        // Note: good enough for info, but not entirely reliable - see #304
        $extVersion = (defined('\Imagick::IMAGICK_EXTVER') ? \Imagick::IMAGICK_EXTVER : phpversion('imagick'));
        $this->logLn('Imagic extension version: ' . $extVersion);

        $numberOfImages = $im->getNumberImages();
        if ($this->isMultiFrameGifSource($numberOfImages)) {
            // Multi-frame GIF source (animated GIF). getImageBlob() would only
            // output the first frame, silently losing the animation - so coalesce
            // the frames and write them all out as an animated WebP instead
            $this->logLn('Source contains ' . $numberOfImages . ' frames - converting with animation preserved');
            $im = $im->coalesceImages();
            foreach ($im as $frame) {
                $this->setWebpOptionsOnImage($frame, $options, $versionNumber);
            }

            $success = $im->writeImages($this->destination, true);
            if (!$success) {
                throw new CreateDestinationFileException('Failed writing file');
            }

            if (!file_exists($this->destination) || !WebpInfo::isAnimated($this->destination)) {
                // Some ImageMagick builds cannot write animated WebP and produce a
                // static result instead - or, in old versions (< 7.0.8-68 /
                // < 6.9.10-85), no destination file at all, writing one file per
                // frame. Never lose animation silently - fail this converter so
                // the Stack can fall back
                $destinationExists = file_exists($this->destination);
                $prerequisite = $this->getAnimatedWebPSupportRequirement($versionNumber);

                if ($destinationExists && $this->allGifFramesIdentical()) {
                    $this->logLn(
                        'Note: All frames of the GIF are identical, so the static WebP is visually ' .
                        'equivalent to the animation - accepting the static result'
                    );
                } elseif ($destinationExists && !empty($options['allow-animation-loss'])) {
                    $this->logLn(
                        'Warning: Imagick did not preserve animation when converting this image to WebP. ' .
                        'The resulting WebP is static. ' .
                        $prerequisite . '. ' .
                        'Continuing because allow-animation-loss is true'
                    );
                } else {
                    if ($destinationExists) {
                        @unlink($this->destination);
                        $reason = 'the resulting WebP is static';
                        $hint = 'If you would prefer converting only the first frame, ' .
                            'set the allow-animation-loss option to true, or use another converter';
                    } else {
                        $this->unlinkSceneFiles();
                        $reason = 'no destination file was created (older ImageMagick versions write ' .
                            'one file per frame instead of an animated WebP)';
                        $hint = 'Use another converter, or upgrade ImageMagick';
                    }
                    throw new ConversionFailedException(
                        'Imagick did not preserve animation when converting this image to WebP (' .
                        $reason . '). ' . $prerequisite . '. ' . $hint
                    );
                }
            }
            return;
        }

        $this->setWebpOptionsOnImage($im, $options, $versionNumber);

        // https://stackoverflow.com/questions/29171248/php-imagick-jpeg-optimization
        // setImageFormat

        // TODO: Read up on
        // https://www.smashingmagazine.com/2015/06/efficient-image-resizing-with-imagemagick/
        // https://github.com/nwtn/php-respimg

        // TODO:
        // Should we set alpha channel for PNG's like suggested here:
        // https://gauntface.com/blog/2014/09/02/webp-support-with-imagemagick-and-php ??
        // It seems that alpha channel works without... (at least I see completely transparerent pixels)

        // We used to use writeImageFile() method. But we now use getImageBlob(). See issue #43

        // This might throw - we let it!
        $imageBlob = $im->getImageBlob();

        $success = file_put_contents($this->destination, $imageBlob);

        if (!$success) {
            throw new CreateDestinationFileException('Failed writing file');
        }

        // Btw: check out processWebp() method here:
        // https://github.com/Intervention/image/blob/master/src/Intervention/Image/Imagick/Encoder.php
    }

    /**
     * Describe the animated WebP prerequisite that this Imagick version or
     * build apparently misses (used in the animation-loss messages).
     * Depending on the detected library version, the likely cause is either
     * an old ImageMagick library (animated WebP writing arrived in
     * 7.0.8-68 / 6.9.10-85), or a new-enough build compiled without
     * libwebpmux (which only supports single-frame WebP). With an unknown
     * version, both are mentioned. Reliable static detection of libwebpmux
     * through the extension is not available (the DELEGATES configure
     * option does not distinguish it, and LIBS is not recorded by all
     * builds), so the post-check in doActualConvert() remains the authority.
     *
     * @param  string  $versionNumber  Extracted version number, or 'unknown'
     * @return string
     */
    private function getAnimatedWebPSupportRequirement($versionNumber)
    {
        if ($versionNumber === 'unknown') {
            return 'Preserving animation requires Imagick >= 7.0.8-68 (or >= 6.9.10-85) ' .
                'built against libwebp with libwebpmux support (without libwebpmux, ' .
                'only single-frame WebP is supported). ' .
                'Note that if all frames of the GIF are identical, the encoder may write a static ' .
                'WebP even when animated support is present';
        }

        $versionSupportsAnimatedWebP = version_compare($versionNumber, '7.0.8-68', '>=')
            || (version_compare($versionNumber, '6.9.10-85', '>=') &&
                version_compare($versionNumber, '7.0.0', '<'));

        if (!$versionSupportsAnimatedWebP) {
            return 'This Imagick version (' . $versionNumber . ') cannot write animated WebP - ' .
                'support was added in ImageMagick 7.0.8-68 (or 6.9.10-85+)';
        }

        return 'This Imagick build (' . $versionNumber . ') apparently lacks animated WebP support, ' .
            'which requires the libwebpmux delegate library (>= 0.5.0) alongside libwebp at build time ' .
            '(without libwebpmux, only single-frame WebP is supported). ' .
            'Note that if all frames of the GIF are identical, the encoder may write a static ' .
            'WebP even when animated support is present';
    }
}
