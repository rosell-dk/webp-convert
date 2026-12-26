<?php

namespace WebPConvert\Convert\Converters;

use WebPConvert\Convert\Converters\AbstractConverter;
use WebPConvert\Convert\Converters\ConverterTraits\EncodingAutoTrait;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperational\SystemRequirementsNotMetException;
use WebPConvert\Convert\Exceptions\ConversionFailed\InvalidInputException;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use WebPConvert\Convert\Helpers\ItxtWarning;
use WebPConvert\Helpers\GifInfo;

/**
 * Convert images to webp using gd extension.
 *
 * @package    WebPConvert
 * @author     Bjørn Rosell <it@rosell.dk>
 * @since      Class available since Release 2.0.0
 */
class Gd extends AbstractConverter
{
    use EncodingAutoTrait;

    /**
     * The maximum width and height (in pixels) supported by the WebP format.
     *
     * The dimensions are stored in 14 bits in the webp bitstreams, which sets this
     * limit. libwebp refuses to encode images that exceeds it - no converter can
     * convert such an image to webp without resizing it.
     */
    const WEBP_MAX_DIMENSION = 16383;

    public function supportsLossless()
    {
        return function_exists('imagewebp') && defined('IMG_WEBP_LOSSLESS');
    }

    protected function getUnsupportedDefaultOptions()
    {
        return [
            'alpha-quality',
            'auto-filter',
            'low-memory',
            'metadata',
            'method',
            'near-lossless',
            'preset',
            'sharp-yuv',
            'size-in-percentage',
        ];
    }

    private $errorMessageWhileCreating = '';
    private $errorNumberWhileCreating;

    // Separate state for the load step, so that a warning captured while loading
    // is not misattributed to the encoding step (#343)
    private $errorMessageWhileLoading = '';

    /**
     * Check (general) operationality of Gd converter.
     *
     * @throws SystemRequirementsNotMetException  if system requirements are not met
     */
    public function checkOperationality()
    {
        if (!extension_loaded('gd')) {
            throw new SystemRequirementsNotMetException('Required Gd extension is not available.');
        }

        if (!function_exists('imagewebp')) {
            throw new SystemRequirementsNotMetException(
                'Gd has been compiled without webp support.'
            );
        }

        if (!function_exists('imagepalettetotruecolor')) {
            if (!self::functionsExist([
                'imagecreatetruecolor', 'imagealphablending', 'imagecolorallocatealpha',
                'imagefilledrectangle', 'imagecopy', 'imagedestroy', 'imagesx', 'imagesy'
            ])) {
                throw new SystemRequirementsNotMetException(
                    'Gd cannot convert palette color images to RGB. ' .
                    'Even though it would be possible to convert RGB images to webp with Gd, ' .
                    'we refuse to do it. A partial working converter causes more trouble than ' .
                    'a non-working. To make this converter work, you need the imagepalettetotruecolor() ' .
                    'function to be enabled on your system.'
                );
            }
        }
    }

    /**
     * Check if specific file is convertable with current converter / converter settings.
     *
     * @throws SystemRequirementsNotMetException  if Gd has been compiled without support for image type
     */
    public function checkConvertability()
    {
        $mimeType = $this->getMimeTypeOfSource();
        switch ($mimeType) {
            case 'image/png':
                if (!function_exists('imagecreatefrompng')) {
                    throw new SystemRequirementsNotMetException(
                        'Gd has been compiled without PNG support and can therefore not convert this PNG image.'
                    );
                }
                break;

            case 'image/gif':
                if (!function_exists('imagecreatefromgif')) {
                    throw new SystemRequirementsNotMetException(
                        'Gd has been compiled without GIF support and can therefore not convert this GIF image.'
                    );
                }
                $this->checkGifAnimationLossIsAllowed();
                break;

            case 'image/jpeg':
                if (!function_exists('imagecreatefromjpeg')) {
                    throw new SystemRequirementsNotMetException(
                        'Gd has been compiled without Jpeg support and can therefore not convert this jpeg image.'
                    );
                }
        }
    }

    /**
     * Check that converting the GIF source will not silently lose animation.
     *
     * Gd only loads the first frame of a GIF, so an animated GIF would become a
     * static WebP. That is only allowed when the allow-animation-loss option is
     * true (in which case we log a warning). Otherwise we fail this converter,
     * so that the Stack can try another converter.
     *
     * @throws SystemRequirementsNotMetException  if the GIF is animated and animation loss is not allowed
     * @throws InvalidInputException  if the GIF could not be inspected for animation
     */
    private function checkGifAnimationLossIsAllowed()
    {
        try {
            $isAnimated = GifInfo::isAnimated($this->source);
        } catch (\WebPConvert\Exceptions\InvalidInputException $e) {
            // GifInfo throws the helpers InvalidInputException, which the Stack does not
            // catch as a conversion failure - translate it, so the Stack can fall back
            throw new InvalidInputException(
                'Failed to inspect the GIF source',
                'The GIF source could not be inspected for animation: ' . $e->getMessage()
            );
        }

        if (!$isAnimated) {
            return;
        }

        if ($this->allGifFramesIdentical()) {
            $this->logLn(
                'Note: All frames of the GIF are identical, so a static WebP is visually ' .
                'equivalent to the animation'
            );
            return;
        }

        $msg = 'Gd cannot preserve animation when converting GIFs (it only loads the first frame)';
        if (!empty($this->options['allow-animation-loss'])) {
            $this->logLn(
                'Warning: ' . $msg . '. The resulting WebP will be static (first frame only). ' .
                'Continuing because allow-animation-loss is true'
            );
        } else {
            throw new SystemRequirementsNotMetException(
                $msg . '. If you would prefer converting only the first frame, ' .
                'set the allow-animation-loss option to true, or use another converter'
            );
        }
    }

    /**
     * Find out if all functions exists.
     *
     * @return boolean
     */
    private static function functionsExist($functionNamesArr)
    {
        foreach ($functionNamesArr as $functionName) {
            if (!function_exists($functionName)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Try to convert image pallette to true color on older systems that does not have imagepalettetotruecolor().
     *
     * The aim is to function as imagepalettetotruecolor, but for older systems.
     * So, if the image is already rgb, nothing will be done, and true will be returned
     * PS: Got the workaround here: https://secure.php.net/manual/en/function.imagepalettetotruecolor.php
     *
     * @param  resource|\GdImage  $image
     * @return boolean  TRUE if the convertion was complete, or if the source image already is a true color image,
     *          otherwise FALSE is returned.
     */
    private function makeTrueColorUsingWorkaround(&$image)
    {
        //return $this->makeTrueColor($image);
        /*
        if (function_exists('imageistruecolor') && imageistruecolor($image)) {
            return true;
        }*/
        if (self::functionsExist(['imagecreatetruecolor', 'imagealphablending', 'imagecolorallocatealpha',
                'imagefilledrectangle', 'imagecopy', 'imagedestroy', 'imagesx', 'imagesy'])) {
            $dst = imagecreatetruecolor(imagesx($image), imagesy($image));

            if ($dst === false) {
                return false;
            }

            $success = false;

            //prevent blending with default black
            if (imagealphablending($dst, false) !== false) {
                //change the RGB values if you need, but leave alpha at 127
                $transparent = imagecolorallocatealpha($dst, 255, 255, 255, 127);

                if ($transparent !== false) {
                    //simpler than flood fill
                    if (imagefilledrectangle($dst, 0, 0, imagesx($image), imagesy($image), $transparent) !== false) {
                        //restore default blending
                        if (imagealphablending($dst, true) !== false) {
                            if (imagecopy($dst, $image, 0, 0, 0, 0, imagesx($image), imagesy($image)) !== false) {
                                $success = true;
                            }
                        };
                    }
                }
            }
            if ($success) {
                $this->destroyImage($image);
                $image = $dst;
            } else {
                $this->destroyImage($dst);
            }
            return $success;
        } else {
            // The necessary methods for converting color palette are not avalaible
            return false;
        }
    }

    /**
     * Try to convert image pallette to true color.
     *
     * Try to convert image pallette to true color. If imagepalettetotruecolor() exists, that is used (available from
     * PHP >= 5.5.0). Otherwise using workaround found on the net.
     *
     * @param  resource|\GdImage  $image
     * @return boolean  TRUE if the convertion was complete, or if the source image already is a true color image,
     *          otherwise FALSE is returned.
     */
    private function makeTrueColor(&$image)
    {
        if (function_exists('imagepalettetotruecolor')) {
            return imagepalettetotruecolor($image);
        } else {
            $this->logLn(
                'imagepalettetotruecolor() is not available on this system - using custom implementation instead'
            );
            return $this->makeTrueColorUsingWorkaround($image);
        }
    }

    public function errorHandlerWhileLoading($errno, $errstr, $errfile, $errline)
    {
        // PS: More than one warning may be emitted during a load (an empty jpeg ie
        // produces two), so we append rather than overwrite
        if ($this->errorMessageWhileLoading != '') {
            $this->errorMessageWhileLoading .= "\n";
        }
        $this->errorMessageWhileLoading .= $errstr . ' in ' . $errfile . ', line ' . $errline .
            ', PHP ' . PHP_VERSION . ' (' . PHP_OS . ')';
    }

    /**
     * Create Gd image resource from source
     *
     * @throws  InvalidInputException  if mime type is unsupported or could not be detected
     * @throws  ConversionFailedException  if imagecreatefrompng, imagecreatefromjpeg or imagecreatefromgif fails
     * @return  resource|\GdImage  $image  The created image
     */
    private function createImageResource()
    {
        $mimeType = $this->getMimeTypeOfSource();

        // The imagecreatefrom* functions emit warnings when the file cannot be read or decoded
        // (the exact wording varies between GD/libjpeg builds). We install a temporary error
        // handler in order to catch these.
        // It serves two purposes:
        // - It provides the reason for a failed load, which we include in the exception message
        // - It prevents the warnings from escaping unhandled. Beware that some frameworks
        //   (ie Magento) turns PHP warnings into exceptions, which would result in a raw and
        //   puzzling error message (#343)
        set_error_handler(array($this, 'errorHandlerWhileLoading'));

        try {
            switch ($mimeType) {
                case 'image/png':
                    $image = imagecreatefrompng($this->source);
                    $loadFunctionName = 'imagecreatefrompng()';
                    break;

                case 'image/jpeg':
                    $image = imagecreatefromjpeg($this->source);
                    $loadFunctionName = 'imagecreatefromjpeg()';
                    break;

                case 'image/gif':
                    $image = imagecreatefromgif($this->source);
                    $loadFunctionName = 'imagecreatefromgif()';
                    break;

                default:
                    throw new InvalidInputException('Unsupported mime type');
            }
        } finally {
            restore_error_handler();
        }

        if ($image === false) {
            $gdReportedSuffix = '';
            if ($this->errorMessageWhileLoading != '') {
                $gdReportedSuffix = ' Gd reported: "' . $this->errorMessageWhileLoading . '"';
            }
            throw new ConversionFailedException(
                'Gd failed when trying to load/create image (' . $loadFunctionName . ' failed)',
                'Gd failed when trying to load/create image (' . $loadFunctionName . ' failed). ' .
                'The source file could not be loaded as an image - it is probably empty, corrupt ' .
                'or not an image after all.' . $gdReportedSuffix
            );
        }

        if ($this->errorMessageWhileLoading != '') {
            // The load was successful, but a warning was produced along the way.
            // We do not discard the warning, but tell about it.
            $this->logLn('A warning was produced while loading the image: ' . $this->errorMessageWhileLoading);

            // The iTXt warning is however known to be harmless, so we tell that too (#344).
            if (ItxtWarning::isHarmless($this->errorMessageWhileLoading)) {
                $this->logLn(ItxtWarning::getHarmlessExplanation());
            }
        }

        return $image;
    }

    /**
     * Try to make image resource true color if it is not already.
     *
     * @param  resource|\GdImage  $image  The image to work on
     * @return boolean|null   True if it is now true color. False if it is NOT true color. null, if we cannot tell
     */
    protected function tryToMakeTrueColorIfNot(&$image)
    {
        $whatIsItNow = null;
        $mustMakeTrueColor = false;
        if (function_exists('imageistruecolor')) {
            if (imageistruecolor($image)) {
                $this->logLn('image is true color');
                $whatIsItNow = true;
            } else {
                $this->logLn('image is not true color');
                $mustMakeTrueColor = true;
                $whatIsItNow = false;
            }
        } else {
            $this->logLn('It can not be determined if image is true color');
            $mustMakeTrueColor = true;
        }

        if ($mustMakeTrueColor) {
            $this->logLn('converting color palette to true color');
            $success = $this->makeTrueColor($image);
            if ($success) {
                return true;
            } else {
                $this->logLn(
                    'FAILED converting color palette to true color. '
                );
            }
        }
        return $whatIsItNow;
    }

    /**
     *
     * @param  resource|\GdImage  $image
     * @return boolean  true if alpha blending was set successfully, false otherwise
     */
    protected function trySettingAlphaBlending($image)
    {
        if (function_exists('imagealphablending')) {
            // TODO: Should we set second parameter to false instead?
            // As here: https://www.texelate.co.uk/blog/retaining-png-transparency-with-php-gd
            // (PS: I have backed up some local changes - to Gd.php, which includes changing that param
            // to false. But I didn't finish up back then and now I forgot, so need to retest before
            // changing anything...
            if (!imagealphablending($image, true)) {
                $this->logLn('Warning: imagealphablending() failed');
                return false;
            }
        } else {
            $this->logLn(
                'Warning: imagealphablending() is not available on your system.' .
                ' Converting PNGs with transparency might fail on some systems'
            );
            return false;
        }

        if (function_exists('imagesavealpha')) {
            if (!imagesavealpha($image, true)) {
                $this->logLn('Warning: imagesavealpha() failed');
                return false;
            }
        } else {
            $this->logLn(
                'Warning: imagesavealpha() is not available on your system. ' .
                'Converting PNGs with transparency might fail on some systems'
            );
            return false;
        }
        return true;
    }

    protected function errorHandlerWhileCreatingWebP($errno, $errstr, $errfile, $errline)
    {
        $this->errorNumberWhileCreating = $errno;
        $this->errorMessageWhileCreating = $errstr . ' in ' . $errfile . ', line ' . $errline .
            ', PHP ' . PHP_VERSION . ' (' . PHP_OS . ')';
        //return false;
    }

    /**
     * Get error messages (short and detailed) for an image exceeding the WebP dimensions.
     *
     * Used both when diagnosing a failed imagewebp() call and when rejecting an image
     * before calling imagewebp(). The latter is needed on PHP/GD builds where a failed
     * encoding raises an uncatchable E_ERROR (#369).
     *
     * @param int $width
     * @param int $height
     * @return array Array with two items: short message and detailed message
     */
    private function getErrorMessagesForOversizedImage($width, $height)
    {
        $limit = self::WEBP_MAX_DIMENSION . ' x ' . self::WEBP_MAX_DIMENSION . ' pixels';
        return [
            'The image dimensions exceed what the WebP format supports ' .
            '(' . $limit . '). The image cannot be converted to webp without being resized.',

            'The image is ' . $width . ' x ' . $height . ' pixels, which exceeds ' .
            'the maximum dimensions supported by the WebP format (' . $limit . '). The image cannot ' .
            'be converted to webp without being resized.'
        ];
    }

    /**
     * Get error messages (short and detailed) for a failed encoding.
     *
     * A failed encoding is most often caused by the image exceeding the maximum dimensions
     * supported by the WebP format (libwebp refuses to encode such images, and Gd then
     * reports "gd-webp encoding failed"). The image is already loaded here, so it is cheap
     * to check if that is the case - and we tell the user either way. When the dimensions
     * do not explain the failure, we do not know the cause, so we hint at possible causes
     * and ask the user kindly to report the problem (#342).
     *
     * @param string $gdReported The error message captured during the call ('', if none)
     * @param resource|\GdImage $image
     * @return array Array with two items: short message and detailed message
     */
    private function getErrorMessagesForFailedEncoding($gdReported, $image)
    {
        $gdReportedSuffix = '';
        $inclusionHint = ' (or, even better, the complete conversion log)';
        if ($gdReported != '') {
            $gdReportedSuffix = ' Gd reported: "' . $gdReported . '"';
            $inclusionHint = ', especially the error message that Gd reported below';
        }

        $limit = self::WEBP_MAX_DIMENSION . ' x ' . self::WEBP_MAX_DIMENSION . ' pixels';
        $width = imagesx($image);
        $height = imagesy($image);

        if (($width > self::WEBP_MAX_DIMENSION) || ($height > self::WEBP_MAX_DIMENSION)) {
            // The dimensions explain the failure
            list($shortMsg, $detailedMsg) = $this->getErrorMessagesForOversizedImage($width, $height);
            return [
                'imagewebp() failed: ' . $shortMsg,
                'imagewebp() failed: ' . $detailedMsg . $gdReportedSuffix
            ];
        } else {
            // The dimensions do not explain the failure. We do not know the exact cause,
            // so we hint at possible causes and ask the user to report the problem (#342)
            return [
                'imagewebp() failed: The image dimensions do not exceed what the WebP format ' .
                'supports (' . $limit . '), so that is not the cause of the failure.',

                'imagewebp() failed: The image is ' . $width . ' x ' . $height . ' pixels, which is ' .
                'within the maximum dimensions supported by the WebP format (' . $limit . '), so the ' .
                'image dimensions are not the cause of the failure. It must have another cause - for ' .
                'example that memory ran out during encoding, or that the Gd installation is broken. ' .
                'We would very much like to hear about these problems, so that we can improve the ' .
                'diagnosis. Please create an issue at https://github.com/rosell-dk/webp-convert/issues ' .
                'and include this message' . $inclusionHint . '.' . $gdReportedSuffix
            ];
        }
    }

    /**
     *
     * @param  resource|\GdImage  $image
     * @return void
     */
    protected function destroyAndRemove($image)
    {
        $this->destroyImage($image);
        if (file_exists($this->destination)) {
            unlink($this->destination);
        }
    }

    /**
     *
     * @param  resource|\GdImage  $image
     * @return void
     */
    protected function tryConverting($image)
    {
        $options = $this->getOptions();
        $useLossless = ($options['encoding'] == 'lossless');
        if ($useLossless && !$this->supportsLossless()) {
            $msg = 'Gd cannot encode lossless WebP on this system (IMG_WEBP_LOSSLESS is not available). ' .
                'Lossless WebP encoding requires PHP 8.1+ and a GD build with libwebp lossless support.';
            if (!empty($options['allow-lossy-fallback'])) {
                $this->logLn(
                    'Warning: ' . $msg . ' Falling back to lossy encoding. ' .
                    'If you would rather have it fail, set allow-lossy-fallback to false'
                );
                $useLossless = false;
            } else {
                throw new ConversionFailedException(
                    $msg . '. If you would prefer falling back to lossy instead, ' .
                    'set the allow-lossy-fallback to true'
                );
            }
        }

        $addedZeroPadding = false;
        set_error_handler(array($this, "errorHandlerWhileCreatingWebP"));

        if ($useLossless) {
            $q = constant('IMG_WEBP_LOSSLESS');  // Will always go through, as supportsLossless passed above
        } else {
            // This line may trigger log, so we need to do it BEFORE ob_start() !
            $q = $this->getCalculatedQuality();
        }

        // Danger zone!
        //    Using output buffering to generate image.
        //    In this zone, Do NOT do anything that might produce unwanted output
        //    Do NOT call $this->logLn
        // --------------------------------- (start of danger zone)

        ob_start();

        // Adding this try/catch is perhaps not neccessary.
        // I'm not certain that the error handler takes care of Throwable errors.
        // and - sorry - was to lazy to find out right now. So for now: better safe than sorry. #320
        $error = null;
        $success = false;

        try {
            // Beware: This call can throw FATAL on windows (cannot be catched)
            // This for example happens on palette images
            $success = imagewebp($image, null, $q);
        } catch (\Exception $e) {
            $error = $e;
        } catch (\Throwable $e) {
            $error = $e;
        }
        if (!is_null($error)) {
            restore_error_handler();
            ob_end_clean();
            $this->destroyAndRemove($image);
            throw $error;
        }
        if (!$success) {
            ob_end_clean();
            restore_error_handler();
            list($shortMsg, $detailedMsg) = $this->getErrorMessagesForFailedEncoding(
                $this->errorMessageWhileCreating,
                $image
            );
            $this->destroyAndRemove($image);
            throw new ConversionFailedException($shortMsg, $detailedMsg);
        }


        // The following hack solves an `imagewebp` bug
        // See https://stackoverflow.com/questions/30078090/imagewebp-php-creates-corrupted-webp-files
        if (ob_get_length() % 2 == 1) {
            echo "\0";
            $addedZeroPadding = true;
        }
        $output = ob_get_clean();
        restore_error_handler();

        if ($output == '') {
            // The encoding failed - no webp data was produced.
            // On newer PHP versions, imagewebp() returns true even when the encoding fails,
            // so we diagnose the failure from the error message captured during the call
            // (and the image dimensions) instead of just reporting the empty output. (#342)
            list($shortMsg, $detailedMsg) = $this->getErrorMessagesForFailedEncoding(
                $this->errorMessageWhileCreating,
                $image
            );
            $this->destroyAndRemove($image);
            throw new ConversionFailedException($shortMsg, $detailedMsg);
        }

        // --------------------------------- (end of danger zone).


        if ($this->errorMessageWhileCreating != '') {
            switch ($this->errorNumberWhileCreating) {
                case E_WARNING:
                    $this->logLn('An warning was produced during conversion: ' . $this->errorMessageWhileCreating);
                    break;
                case E_NOTICE:
                    $this->logLn('An notice was produced during conversion: ' . $this->errorMessageWhileCreating);
                    break;
                default:
                    $this->destroyAndRemove($image);
                    throw new ConversionFailedException(
                        'An error was produced during conversion',
                        $this->errorMessageWhileCreating
                    );
                    //break;
            }
        }

        if ($addedZeroPadding) {
            $this->logLn(
                'Fixing corrupt webp by adding a zero byte ' .
                '(older versions of Gd had a bug, but this hack fixes it)'
            );
        }

        $success = file_put_contents($this->destination, $output);

        if (!$success) {
            $this->destroyAndRemove($image);
            throw new ConversionFailedException(
                'Gd failed when trying to save the image. Check file permissions!'
            );
        }

        /*
        Previous code was much simpler, but on a system, the hack was not activated (a file with uneven number of bytes
        was created). This is puzzeling. And the old code did not provide any insights.
        Also, perhaps having two subsequent writes to the same file could perhaps cause a problem.
        In the new code, there is only one write.
        However, a bad thing about the new code is that the entire webp file is read into memory. This might cause
        memory overflow with big files.
        Perhaps we should check the filesize of the original and only use the new code when it is smaller than
        memory limit set in PHP by a certain factor.
        Or perhaps only use the new code on older versions of Gd
        https://wordpress.org/support/topic/images-not-seen-on-chrome/#post-11390284

        Here is the old code:

        $success = imagewebp($image, $this->destination, $this->getCalculatedQuality());

        if (!$success) {
            throw new ConversionFailedException(
                'Gd failed when trying to save the image as webp (call to imagewebp() failed). ' .
                'It probably failed writing file. Check file permissions!'
            );
        }


        // This hack solves an `imagewebp` bug
        // See https://stackoverflow.com/questions/30078090/imagewebp-php-creates-corrupted-webp-files
        if (filesize($this->destination) % 2 == 1) {
            file_put_contents($this->destination, "\0", FILE_APPEND);
        }
        */
    }

    // Although this method is public, do not call directly.
    // You should rather call the static convert() function, defined in AbstractConverter, which
    // takes care of preparing stuff before calling doConvert, and validating after.
    protected function doActualConvert()
    {
        $versionString = gd_info()["GD Version"];
        $this->logLn('GD Version: ' . $versionString);

        // Btw: Check out processWebp here:
        // https://github.com/Intervention/image/blob/master/src/Intervention/Image/Gd/Encoder.php

        // Create image resource
        $image = $this->createImageResource();

        // Reject images that WebP cannot represent before calling imagewebp().
        // On some PHP/GD builds, failed encoding raises an uncatchable E_ERROR (#369).
        // The two imagesx()/imagesy() calls are O(1) field reads, so this is free on the happy path.
        $width = imagesx($image);
        $height = imagesy($image);
        if (($width > self::WEBP_MAX_DIMENSION) || ($height > self::WEBP_MAX_DIMENSION)) {
            list($shortMsg, $detailedMsg) = $this->getErrorMessagesForOversizedImage($width, $height);
            throw new ConversionFailedException($shortMsg, $detailedMsg);
        }

        // Try to convert color palette if it is not true color
        $isItTrueColorNow = $this->tryToMakeTrueColorIfNot($image);
        if ($isItTrueColorNow === false) {
            // our tests shows that converting palette fails on all systems,
            throw new ConversionFailedException(
                'Cannot convert image because it is a palette image and the palette image cannot ' .
                'be converted to RGB (which is required). To convert to RGB, we would need ' .
                'imagepalettetotruecolor(), which is not available on your system. ' .
                'Our workaround does not have the neccasary functions for converting to RGB either.'
            );
        }
        if (is_null($isItTrueColorNow)) {
            $isWindows = preg_match('/^win/i', PHP_OS);
            $isMacDarwin = preg_match('/^darwin/i', PHP_OS); // actually no problem in PHP 7.4 and 8.0
            if ($isWindows || $isMacDarwin) {
                throw new ConversionFailedException(
                    'Cannot convert image because it appears to be a palette image and the palette image ' .
                    'cannot be converted to RGB, as you do not have imagepalettetotruecolor() enabled. ' .
                    'Converting palette on ' .
                    ($isWindows ? 'Windows causes FATAL error' : 'Mac causes halt') .
                    'So we abort now'
                );
            }
        }

        $mimeTypeOfSource = $this->getMimeTypeOfSource();
        if ($mimeTypeOfSource == 'image/png') {
            // On PHP 7+, "bundled (2.1.0 compatible)" is not a reliable GD library version.
            $hasUnreliableGdVersion = (PHP_VERSION_ID >= 70000) && (strpos($versionString, 'bundled') === 0);
            if (!$hasUnreliableGdVersion && function_exists('version_compare')) {
                if (version_compare($versionString, "2.1.1", "<=")) {
                    $this->logLn(
                        'BEWARE: Your version of Gd looses the alpha chanel when converting to webp.' .
                        'You should upgrade Gd, use another converter or stop converting PNGs. ' .
                        'See: https://github.com/rosell-dk/webp-convert/issues/238'
                    );
                } elseif (version_compare($versionString, "2.2.4", "<=")) {
                    $this->logLn(
                        'BEWARE: Older versions of Gd looses the alpha chanel when converting to webp.' .
                        'We have not tested if transparency fails on your (rather old) version of Gd. ' .
                        'Please let us know. ' .
                        'See: https://github.com/rosell-dk/webp-convert/issues/238'
                    );
                }
            }

            // Try to set alpha blending
            $this->trySettingAlphaBlending($image);
        }

        if ($mimeTypeOfSource == 'image/gif') {
            // GIFs can contain a transparent color, so preserve alpha like for PNGs
            $this->trySettingAlphaBlending($image);
        }

        // Try to convert it to webp
        $this->tryConverting($image);

        // End of story
        $this->destroyImage($image);
    }

    /**
     * Safely destroy GD image resource.
     *
     * imagedestroy() has no effect since PHP 8.0 and is deprecated in PHP 8.5.
     * This wrapper avoids deprecation warnings while keeping backward compatibility.
     *
     * @param resource|\GdImage|null $image
     * @return void
     */
    private function destroyImage($image)
    {
        if (PHP_VERSION_ID < 80000 && is_resource($image)) {
            imagedestroy($image);
        }
    }
}
