<?php

namespace WebPConvert\Convert\Helpers;

use ExecWithFallback\ExecWithFallback;

/**
 * Try to detect quality of a jpeg image using various tools.
 *
 * @package    WebPConvert
 * @author     Bjørn Rosell <it@rosell.dk>
 * @since      Class available since Release 2.0.0
 */
class JpegQualityDetector
{

    /**
     * Try to detect quality of jpeg using imagick extension.
     *
     * Note that the detection might fail for two different reasons:
     * 1) Imagick is not installed
     * 2) Imagick for some reason fails to detect quality for some images
     *
     * In both cases, null is returned.
     *
     * @param  string  $filename  A complete file path to file to be examined
     * @return int|null  Quality, or null if it was not possible to detect quality
     */
    private static function detectQualityOfJpgUsingImagick($filename)
    {
        if (extension_loaded('imagick') && class_exists('\\Imagick')) {
            try {
                $img = new \Imagick($filename);

                // The required function is available as from PECL imagick v2.2.2
                if (method_exists($img, 'getImageCompressionQuality')) {
                    $quality = $img->getImageCompressionQuality();
                    if ($quality === 0) {
                        // We have experienced that this Imagick method returns 0 for some images,
                        // (even though the imagemagick binary is able to detect the quality)
                        // ie "/test/images/quality-undetectable-with-imagick.jpg". See #208
                        $quality = null;
                    }
                    return $quality;
                }
            } catch (\Exception $e) {
                // Well well, it just didn't work out.
                // - But perhaps next method will work...
            } catch (\Throwable $e) {
            }
        }
        return null;
    }


    /**
     * Try to detect quality of jpeg using imagick binary.
     *
     * Note that the detection might fail for three different reasons:
     * 1) exec function is not available
     * 2) the 'identify' command is not available on the system
     * 3) imagemagick for some reason fails to detect quality for some images
     *
     * In the first two cases, null is returned.
     * In the third case, 92 is returned. This is what imagemagick returns when it cannot detect the quality.
     *    and unfortunately we cannot distinguish between the situation where the quality is undetectable
     *    and the situation where the quality is actually 92 (at least, I have not found a way to do so)
     *
     * @param  string  $filename  A complete file path to file to be examined
     * @return int|null  Quality, or null if it was not possible to detect quality
     */
    private static function detectQualityOfJpgUsingImageMagick($filename)
    {
        return self::detectQualityOfJpgUsingIdentifyCommands($filename, ['magick identify', 'identify']);
    }

    /**
     * Try detecting quality by running the given identify commands in order.
     *
     * @param  string   $filename          A complete file path to file to be examined
     * @param  string[] $identifyCommands  Identify commands to try, in order
     * @return int|null  Quality, or null if it was not possible to detect quality
     */
    private static function detectQualityOfJpgUsingIdentifyCommands($filename, $identifyCommands)
    {
        if (ExecWithFallback::anyAvailable()) {
            // Try Imagick using exec, and routing stderr to stdout (the "2>$1" magic)
            // Note that the format argument is quoted with double quotes. On Windows, the
            // command is executed through cmd.exe, which does not strip single quotes.
            // identify would then receive the format argument with the quotes included -
            // and the quality in the output would be wrapped in quotes as well (#338)

            // Since ImageMagick 7, the identify functionality is invoked as
            // "magick identify"; standalone "identify" is the legacy v6 name (#377).
            // Try "magick identify" first, then bare "identify".
            foreach ($identifyCommands as $identifyCommand) {
                // Reset before each attempt: ExecWithFallback::exec() appends to an
                // existing output array, so lines from a failed attempt would
                // otherwise leak into the next attempt's count check (#377)
                $output = null;
                $returnCode = null;
                try {
                    ExecWithFallback::exec(
                        $identifyCommand . ' -format "%Q" ' . escapeshellarg($filename) . ' 2>&1',
                        $output,
                        $returnCode
                    );
                    //echo 'out:' . print_r($output, true);
                    if ((intval($returnCode) == 0) && (is_array($output)) && (count($output) == 1)) {
                        // Do not trust the output blindly - anything else than a plain
                        // integer is treated as a failure to detect (null is returned)
                        $quality = self::extractQualityFromOutput($output[0]);
                        if (!is_null($quality)) {
                            return $quality;
                        }
                    }
                } catch (\Exception $e) {
                    // its ok, there are other fish in the sea
                } catch (\Throwable $e) {
                }
            }
        }
        return null;
    }


    /**
     * Try to detect quality of jpeg using graphicsmagick binary.
     *
     * It seems that graphicsmagick is never able to detect the quality! - and always returns
     * the default quality, which is 75.
     * However, as this might be solved in future versions, the method might be useful one day.
     * But we treat "75" as a failure to detect and shall return null in that case.
     *
     * @param  string  $filename  A complete file path to file to be examined
     * @return int|null  Quality, or null if it was not possible to detect quality
     */
    private static function detectQualityOfJpgUsingGraphicsMagick($filename)
    {
        if (ExecWithFallback::anyAvailable()) {
            // Try GraphicsMagick
            // (regarding the double quotes around the format argument, see the comment in
            // the detectQualityOfJpgUsingImageMagick method - the same applies here)
            try {
                ExecWithFallback::exec(
                    'gm identify -format "%Q" ' . escapeshellarg($filename) . ' 2>&1',
                    $output,
                    $returnCode
                );
                if ((intval($returnCode) == 0) && (is_array($output)) && (count($output) == 1)) {
                    $quality = self::extractQualityFromOutput($output[0]);

                    // It seems that graphicsmagick is (currently) never able to detect the quality!
                    // - and always returns 75 as a fallback
                    // We shall therefore treat 75 as a failure to detect. (#209)
                    if (is_null($quality) || ($quality == 75)) {
                        return null;
                    }
                    return $quality;
                }
            } catch (\Exception $e) {
            } catch (\Throwable $e) {
            }
        }
        return null;
    }


    /**
     * Extract a quality value from the output of an identify command.
     *
     * The output must be a plain integer (1-100). Anything else is treated as a failure to
     * detect and null is returned. This protects against output that is not a quality, such
     * as a quality wrapped in single quotes - which is what identify produces on Windows, if
     * the format argument has been quoted with single quotes, as cmd.exe does not strip those
     * quotes (#338). Note that intval() would convert such output to 0.
     *
     * @param  string  $outputLine  The output of the identify command (expected to be one line)
     * @return int|null  The quality, or null, if the output could not be parsed
     */
    private static function extractQualityFromOutput($outputLine)
    {
        $value = trim($outputLine);
        if (preg_match('/^[0-9]+$/', $value, $matches)) {
            $quality = intval($matches[0]);
            if (($quality > 0) && ($quality <= 100)) {
                return $quality;
            }
        }
        return null;
    }


    /**
     * Try to detect quality of jpeg.
     *
     * Note: This method does not throw errors, but might dispatch warnings.
     * You can use the WarningsIntoExceptions class if it is critical to you that nothing gets "printed"
     *
     * @param  string  $filename  A complete file path to file to be examined
     * @return int|null  Quality, or null if it was not possible to detect quality
     */
    public static function detectQualityOfJpg($filename)
    {

        //trigger_error('warning test', E_USER_WARNING);

        // Test that file exists in order not to break things.
        if (!file_exists($filename)) {
            // One could argue that it would be better to throw an Exception...?
            return null;
        }

        // Try Imagick extension, if available
        $quality = self::detectQualityOfJpgUsingImagick($filename);

        if (is_null($quality)) {
            $quality = self::detectQualityOfJpgUsingImageMagick($filename);
        }

        if (is_null($quality)) {
            $quality = self::detectQualityOfJpgUsingGraphicsMagick($filename);
        }

        return $quality;
    }
}
