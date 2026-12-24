<?php

namespace WebPConvert\Convert\Converters;

use WebPConvert\Convert\Converters\AbstractConverter;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use WebPConvert\Convert\Exceptions\ConversionFailed\FileSystemProblems\CreateDestinationFileException;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperational\SystemRequirementsNotMetException;
use WebPConvert\Convert\Converters\ConverterTraits\EncodingAutoTrait;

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
        if ($numberOfImages > 1) {
            // Multi-frame source (ie an animated GIF). getImageBlob() would only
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

            if (!$this->webpFileIsAnimated($this->destination)) {
                // Older ImageMagick builds may not write animated WebP. Never lose
                // animation silently - fail this converter so the Stack can fall back
                if (empty($options['allow-animation-loss'])) {
                    @unlink($this->destination);
                    throw new ConversionFailedException(
                        'Imagick did not preserve animation when converting this image to WebP ' .
                        '(the resulting WebP is static). ' .
                        'If you would prefer converting only the first frame, ' .
                        'set the allow-animation-loss option to true, or use another converter'
                    );
                }
                $this->logLn(
                    'Warning: Imagick did not preserve animation when converting this image to WebP. ' .
                    'The resulting WebP is static (first frame only). ' .
                    'Continuing because allow-animation-loss is true'
                );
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
     * Check if a WebP file is animated, by looking for the ANIM chunk.
     *
     * Only the first chunks are inspected (an animated WebP starts with VP8X
     * followed by ANIM, a static one with VP8 or VP8L), so this is cheap
     * even for large files.
     *
     * @param  string  $filePath  Path to the WebP file
     * @return boolean  True if the file is an animated WebP
     */
    private function webpFileIsAnimated($filePath)
    {
        $handle = @fopen($filePath, 'rb');
        if ($handle === false) {
            return false;
        }

        try {
            $riffHeader = fread($handle, 12);
            if (($riffHeader === false) || (strlen($riffHeader) < 12) ||
                (substr($riffHeader, 0, 4) !== 'RIFF') || (substr($riffHeader, 8, 4) !== 'WEBP')) {
                return false;
            }

            // Walk the first chunks: ANIM means animated, VP8/VP8L means static
            for ($i = 0; $i < 10; $i++) {
                $chunkHeader = fread($handle, 8);
                if (($chunkHeader === false) || (strlen($chunkHeader) < 8)) {
                    return false;
                }
                $chunkType = substr($chunkHeader, 0, 4);
                if ($chunkType === 'ANIM') {
                    return true;
                }
                if (($chunkType === 'VP8 ') || ($chunkType === 'VP8L')) {
                    return false;
                }
                $chunkSize = unpack('V', substr($chunkHeader, 4, 4));
                fseek($handle, $chunkSize[1] + ($chunkSize[1] % 2), SEEK_CUR);
            }
            return false;
        } finally {
            fclose($handle);
        }
    }
}
