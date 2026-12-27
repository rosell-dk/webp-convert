<?php

namespace WebPConvert\Helpers;

/**
 * Inspects WebP files without decoding them.
 *
 * @package    WebPConvert
 * @author     Bjørn Rosell <it@rosell.dk>
 */
class WebpInfo
{
    /**
     * Determine whether a WebP file is animated.
     *
     * Only the first chunks are inspected (an animated WebP starts with VP8X
     * followed by ANIM, a static one with VP8 or VP8L), so this is cheap
     * even for large files. Non-WebP and missing files are not animated.
     *
     * @param  string  $filePath  Path to a WebP file
     * @return boolean  True if the file is an animated WebP
     */
    public static function isAnimated($filePath)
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
