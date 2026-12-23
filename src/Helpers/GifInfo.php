<?php

namespace WebPConvert\Helpers;

use WebPConvert\Exceptions\InvalidInputException;
use WebPConvert\Exceptions\InvalidInput\TargetNotFoundException;

/**
 * Inspects GIF files without decoding them.
 *
 * @package    WebPConvert
 * @author     Bjørn Rosell <it@rosell.dk>
 */
class GifInfo
{
    const EXTENSION_INTRODUCER = 0x21;
    const IMAGE_SEPARATOR = 0x2C;
    const TRAILER = 0x3B;

    /**
     * Determine whether a GIF contains more than one image frame.
     *
     * The GIF header has no "animated" flag, so the block structure is walked and the
     * image descriptors are counted. Parsing stops as soon as a second image is found.
     *
     * The NETSCAPE2.0 application extension (the loop block) is deliberately not used as
     * an indicator: a still GIF may contain it, and an animated GIF may omit it.
     *
     * @param  string  $filePath  Path to a GIF file
     * @return boolean  True if the file contains more than one image frame
     * @throws TargetNotFoundException  If the file does not exist
     * @throws InvalidInputException  If the file is not a readable, well-formed GIF
     */
    public static function isAnimated($filePath)
    {
        PathChecker::checkAbsolutePathAndExists($filePath, 'GIF');

        $handle = @fopen($filePath, 'rb');
        if ($handle === false) {
            throw new TargetNotFoundException('GIF file could not be opened');
        }

        try {
            $header = self::readBytes($handle, 6, 'header');
            if (($header !== 'GIF87a') && ($header !== 'GIF89a')) {
                return false;
            }

            $screenDescriptor = self::readBytes($handle, 7, 'logical screen descriptor');
            $packed = ord($screenDescriptor[4]);
            if (($packed & 0x80) !== 0) {
                self::skipBytes($handle, 3 * (1 << (($packed & 0x07) + 1)));
            }

            $imageCount = 0;
            while (true) {
                $introducer = fread($handle, 1);
                if (($introducer === false) || ($introducer === '')) {
                    throw new InvalidInputException('Malformed GIF: missing trailer');
                }

                $introducer = ord($introducer);
                if ($introducer === self::TRAILER) {
                    return false;
                }

                if ($introducer === self::IMAGE_SEPARATOR) {
                    $imageCount++;
                    if ($imageCount > 1) {
                        return true;
                    }

                    $imageDescriptor = self::readBytes($handle, 9, 'image descriptor');
                    $packed = ord($imageDescriptor[8]);
                    if (($packed & 0x80) !== 0) {
                        self::skipBytes($handle, 3 * (1 << (($packed & 0x07) + 1)));
                    }

                    self::readBytes($handle, 1, 'LZW minimum code size');
                    self::skipSubBlocks($handle);
                } elseif ($introducer === self::EXTENSION_INTRODUCER) {
                    self::readBytes($handle, 1, 'extension label');
                    self::skipSubBlocks($handle);
                } else {
                    throw new InvalidInputException(
                        'Malformed GIF: unknown block introducer (' . $introducer . ')'
                    );
                }
            }
        } finally {
            fclose($handle);
        }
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
                throw new InvalidInputException('Malformed GIF: unexpected end of file while reading ' . $what);
            }
            $data .= $chunk;
        }
        return $data;
    }

    private static function skipBytes($handle, $length)
    {
        if ($length > 0) {
            fseek($handle, $length, SEEK_CUR);
        }
    }

    /**
     * Skip a chain of data sub-blocks, terminated by a zero-length block.
     */
    private static function skipSubBlocks($handle)
    {
        while (true) {
            $size = ord(self::readBytes($handle, 1, 'sub-block size'));
            if ($size === 0) {
                return;
            }
            self::skipBytes($handle, $size);
        }
    }
}
