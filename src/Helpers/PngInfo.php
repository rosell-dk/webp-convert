<?php

namespace WebPConvert\Helpers;

use WebPConvert\Exceptions\InvalidInputException;
use WebPConvert\Exceptions\InvalidInput\TargetNotFoundException;

/**
 * Inspects PNG files (including APNG) without decoding them.
 *
 * @package    WebPConvert
 * @author     Bjørn Rosell <it@rosell.dk>
 */
class PngInfo
{
    const PNG_SIGNATURE = "\x89PNG\r\n\x1a\n";

    /**
     * Determine whether a PNG is an animated PNG (APNG).
     *
     * An APNG carries an acTL chunk (before the first IDAT) declaring more
     * than one frame. A static PNG, a non-PNG file, an acTL declaring a
     * single frame, or an acTL appearing after IDAT (invalid) are not
     * animated.
     *
     * @param  string  $filePath  Path to a PNG file
     * @return boolean  True if the file is an APNG with more than one frame
     * @throws TargetNotFoundException  If the file does not exist
     * @throws InvalidInputException  If the file is a truncated/malformed PNG
     */
    public static function isAnimated($filePath)
    {
        $handle = self::openPng($filePath);
        if ($handle === null) {
            return false;
        }

        try {
            $seenIdat = false;
            while (($chunk = self::readChunkHeader($handle)) !== null) {
                list($type, $length) = $chunk;
                if ($type === 'acTL') {
                    $data = self::consumeChunk($handle, $length, $type);
                    if (!$seenIdat) {
                        $frames = self::unpackUint32($data, 0);
                        if ($frames > 1) {
                            return true;
                        }
                    }
                } elseif ($type === 'IDAT') {
                    if (!$seenIdat) {
                        // acTL must precede IDAT; without it this is static
                        return false;
                    }
                    self::consumeChunk($handle, $length, $type);
                } elseif ($type === 'IEND') {
                    self::consumeChunk($handle, $length, $type);
                    return false;
                } else {
                    self::consumeChunk($handle, $length, $type);
                }
                if ($type === 'IDAT') {
                    $seenIdat = true;
                }
            }
            throw new InvalidInputException('Malformed PNG: missing IEND chunk');
        } finally {
            fclose($handle);
        }
    }

    /**
     * Get the loop count (num_plays) from the acTL chunk.
     *
     * @param  string  $filePath  Path to a PNG file
     * @return integer|null  Loop count (0 = loop indefinitely), or null if the
     *                       file is not an APNG (plays once as a static image)
     * @throws TargetNotFoundException  If the file does not exist
     * @throws InvalidInputException  If the file is a truncated/malformed PNG
     */
    public static function getLoopCount($filePath)
    {
        $handle = self::openPng($filePath);
        if ($handle === null) {
            return null;
        }

        try {
            $seenIdat = false;
            while (($chunk = self::readChunkHeader($handle)) !== null) {
                list($type, $length) = $chunk;
                if ($type === 'acTL') {
                    $data = self::consumeChunk($handle, $length, $type);
                    if (!$seenIdat) {
                        return self::unpackUint32($data, 4);
                    }
                    return null;
                } elseif ($type === 'IDAT') {
                    return null;
                } elseif ($type === 'IEND') {
                    self::consumeChunk($handle, $length, $type);
                    return null;
                } else {
                    self::consumeChunk($handle, $length, $type);
                }
            }
            throw new InvalidInputException('Malformed PNG: missing IEND chunk');
        } finally {
            fclose($handle);
        }
    }

    /**
     * Determine whether an APNG consists of at least two frames that are all
     * identical.
     *
     * Frame identity is established conservatively, without decoding pixels:
     * every frame must have the same fcTL geometry and compositing operations
     * (dispose_op, blend_op) and the same compressed image data. Delays are
     * ignored, as they cannot change what is displayed when the pixels are
     * the same. (The GIF equivalent additionally rejects disposal methods
     * other than 0/1 because disposal of a previous frame can change the
     * composited result; in APNG the ops are part of the hashed fcTL, so any
     * difference already breaks identity.)
     *
     * Note that this can produce false negatives (the same pixels encoded
     * differently are not recognized as identical), but no false positives.
     *
     * @param  string  $filePath  Path to a PNG file
     * @return boolean  True if the file is an APNG with at least two frames and they are all identical
     * @throws TargetNotFoundException  If the file does not exist
     * @throws InvalidInputException  If the file is a truncated/malformed PNG
     */
    public static function allFramesIdentical($filePath)
    {
        // See the corresponding fallback in GifInfo::allFramesIdentical()
        if (!function_exists('hash_init') || !function_exists('hash_update') || !function_exists('hash_final')) {
            return false;
        }

        $handle = self::openPng($filePath);
        if ($handle === null) {
            return false;
        }

        try {
            $isApng = false;
            $frameCount = 0;
            $firstFrameHash = null;
            $frameHash = null;
            $inAnimationFrame = false;

            while (($chunk = self::readChunkHeader($handle)) !== null) {
                list($type, $length) = $chunk;
                if ($type === 'acTL') {
                    $data = self::consumeChunk($handle, $length, $type);
                    // acTL before IDAT is handled by isAnimated semantics; here
                    // we simply record that the following frames count
                    $isApng = (self::unpackUint32($data, 0) > 1);
                } elseif ($type === 'fcTL') {
                    $data = self::consumeChunk($handle, $length, $type);
                    $frameCount++;
                    if ($frameHash !== null) {
                        $hash = hash_final($frameHash);
                        if ($firstFrameHash === null) {
                            $firstFrameHash = $hash;
                        } elseif ($hash !== $firstFrameHash) {
                            return false;
                        }
                    }
                    $frameHash = hash_init('md5');
                    // Hash width/height/x/y (bytes 4-19) and dispose/blend ops
                    // (bytes 24-25); ignore sequence number and delays
                    hash_update($frameHash, substr($data, 4, 16));
                    hash_update($frameHash, substr($data, 24, 2));
                    $inAnimationFrame = true;
                } elseif ($type === 'IDAT') {
                    // Only part of the animation if an fcTL preceded it
                    self::consumeChunk($handle, $length, $type, $inAnimationFrame ? $frameHash : null, 0);
                } elseif ($type === 'fdAT') {
                    // First 4 bytes are the sequence number, not image data
                    self::consumeChunk($handle, $length, $type, $frameHash, 4);
                } elseif ($type === 'IEND') {
                    self::consumeChunk($handle, $length, $type);
                    break;
                } else {
                    self::consumeChunk($handle, $length, $type);
                }
            }

            if ($frameHash !== null) {
                $hash = hash_final($frameHash);
                if ($firstFrameHash === null) {
                    $firstFrameHash = $hash;
                } elseif ($hash !== $firstFrameHash) {
                    return false;
                }
            }

            return $isApng && ($frameCount > 1);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Open a file and consume the PNG signature.
     *
     * @return resource|null  Handle positioned after the signature, or null if
     *                        the file is not a PNG (including too short)
     */
    private static function openPng($filePath)
    {
        PathChecker::checkAbsolutePathAndExists($filePath, 'PNG');

        $handle = @fopen($filePath, 'rb');
        if ($handle === false) {
            throw new TargetNotFoundException('PNG file could not be opened');
        }

        $signature = fread($handle, 8);
        if ($signature !== self::PNG_SIGNATURE) {
            fclose($handle);
            return null;
        }
        return $handle;
    }

    /**
     * Read a chunk header (4-byte big-endian length + 4-byte type).
     *
     * @return array|null  Array of (type, length), or null at end of file
     */
    private static function readChunkHeader($handle)
    {
        $header = fread($handle, 8);
        if (($header === false) || ($header === '')) {
            return null;
        }
        if (strlen($header) < 8) {
            throw new InvalidInputException('Malformed PNG: unexpected end of file while reading chunk header');
        }
        $length = self::unpackUint32($header, 0);
        if ($length > 0x7fffffff) {
            throw new InvalidInputException('Malformed PNG: chunk length too large');
        }
        return array(substr($header, 4, 4), $length);
    }

    /**
     * Consume a chunk's data (streaming, in blocks) and verify its CRC.
     * Optionally hash the data into the given frame hash context, and
     * optionally return the data (only sensible for small chunks).
     *
     * @return string|null  The chunk data, or null when not hashing/collecting
     */
    private static function consumeChunk($handle, $length, $type, $frameHash = null, $skipBytes = 0)
    {
        $crc = hash_init('crc32b');
        hash_update($crc, $type);

        $collect = ($length <= 1024) && ($frameHash === null);
        $data = $collect ? '' : null;

        $remaining = $length;
        $skipped = 0;
        while ($remaining > 0) {
            $block = fread($handle, min(8192, $remaining));
            if (($block === false) || ($block === '')) {
                throw new InvalidInputException(
                    'Malformed PNG: unexpected end of file while reading ' . $type . ' chunk'
                );
            }
            $remaining -= strlen($block);
            hash_update($crc, $block);
            if ($collect) {
                $data .= $block;
            }
            if ($frameHash !== null) {
                $toHash = $block;
                if ($skipped < $skipBytes) {
                    $toHash = substr($block, $skipBytes - $skipped);
                    if ($toHash === false) {
                        $toHash = '';
                    }
                }
                if ($toHash !== '') {
                    hash_update($frameHash, $toHash);
                }
            }
            $skipped += strlen($block);
        }

        $crcBytes = self::readBytes($handle, 4, 'chunk CRC');
        $expected = hexdec(hash_final($crc));
        $actual = self::unpackUint32($crcBytes, 0);
        if ($expected !== $actual) {
            throw new InvalidInputException('Malformed PNG: CRC mismatch in ' . $type . ' chunk');
        }

        return $data;
    }

    private static function unpackUint32($bytes, $offset)
    {
        if ($offset + 4 > strlen($bytes)) {
            throw new InvalidInputException('Malformed PNG: unexpected end of file');
        }
        $values = unpack('N', substr($bytes, $offset, 4));
        return $values[1];
    }

    /**
     * Read exactly the requested number of bytes, or fail.
     */
    private static function readBytes($handle, $length, $what)
    {
        $data = '';
        while (strlen($data) < $length) {
            $chunk = fread($handle, $length - strlen($data));
            if (($chunk === false) || ($chunk === '')) {
                throw new InvalidInputException('Malformed PNG: unexpected end of file while reading ' . $what);
            }
            $data .= $chunk;
        }
        return $data;
    }
}
