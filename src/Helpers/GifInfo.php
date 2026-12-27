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
    const GRAPHIC_CONTROL_LABEL = 0xF9;
    const APPLICATION_EXTENSION_LABEL = 0xFF;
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
     * Get the loop count from the NETSCAPE2.0 application extension.
     *
     * @param  string  $filePath  Path to a GIF file
     * @return integer|null  Loop count (0 = loop indefinitely), or null if the file
     *                       is not a GIF or has no NETSCAPE2.0 extension
     *                       (the animation then plays once)
     * @throws TargetNotFoundException  If the file does not exist
     * @throws InvalidInputException  If the file is not a readable, well-formed GIF
     */
    public static function getLoopCount($filePath)
    {
        PathChecker::checkAbsolutePathAndExists($filePath, 'GIF');

        $handle = @fopen($filePath, 'rb');
        if ($handle === false) {
            throw new TargetNotFoundException('GIF file could not be opened');
        }

        try {
            $header = self::readBytes($handle, 6, 'header');
            if (($header !== 'GIF87a') && ($header !== 'GIF89a')) {
                return null;
            }

            $screenDescriptor = self::readBytes($handle, 7, 'logical screen descriptor');
            $packed = ord($screenDescriptor[4]);
            if (($packed & 0x80) !== 0) {
                self::skipBytes($handle, 3 * (1 << (($packed & 0x07) + 1)));
            }

            while (true) {
                $introducer = fread($handle, 1);
                if (($introducer === false) || ($introducer === '')) {
                    throw new InvalidInputException('Malformed GIF: missing trailer');
                }

                $introducer = ord($introducer);
                if ($introducer === self::TRAILER) {
                    return null;
                }

                if ($introducer === self::IMAGE_SEPARATOR) {
                    $imageDescriptor = self::readBytes($handle, 9, 'image descriptor');
                    $packed = ord($imageDescriptor[8]);
                    if (($packed & 0x80) !== 0) {
                        self::skipBytes($handle, 3 * (1 << (($packed & 0x07) + 1)));
                    }

                    self::readBytes($handle, 1, 'LZW minimum code size');
                    self::skipSubBlocks($handle);
                } elseif ($introducer === self::EXTENSION_INTRODUCER) {
                    $label = ord(self::readBytes($handle, 1, 'extension label'));
                    if ($label === self::APPLICATION_EXTENSION_LABEL) {
                        $loopCount = self::readNetscapeLoopCount($handle);
                        if ($loopCount !== null) {
                            return $loopCount;
                        }
                    } else {
                        self::skipSubBlocks($handle);
                    }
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
     * Determine whether an animated GIF consists of at least two frames that
     * are all identical.
     *
     * Frame identity is established conservatively, without decoding pixels:
     * every frame must have the same values for the graphic control fields
     * that affect compositing (disposal method, transparency - delays are
     * ignored, as they cannot change what is displayed when the pixels are
     * the same), the same image descriptor, local color table and compressed
     * image data. Identical compressed data with identical descriptors and
     * palettes decodes to identical pixels. Frames with a disposal method
     * other than "unspecified" (0) or "do not dispose" (1) are never
     * considered identical, because the disposal of a previous frame can
     * change the composited result of a following frame.
     *
     * Note that this can produce false negatives (the same pixels encoded
     * differently are not recognized as identical), but no false positives.
     *
     * @param  string  $filePath  Path to a GIF file
     * @return boolean  True if the file contains at least two frames and they are all identical
     * @throws TargetNotFoundException  If the file does not exist
     * @throws InvalidInputException  If the file is not a readable, well-formed GIF
     */
    public static function allFramesIdentical($filePath)
    {
        // The hash extension is bundled with PHP and enabled by default, but
        // hash_init/hash_update/hash_final can be blocked via disable_functions
        // on some hosts. Without them, identity cannot be established - report
        // "not identical" (the safe side) rather than failing fatally.
        if (!function_exists('hash_init') || !function_exists('hash_update') || !function_exists('hash_final')) {
            return false;
        }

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

            $firstFrameHash = null;
            $frameCount = 0;
            $graphicControl = null;
            while (true) {
                $introducer = fread($handle, 1);
                if (($introducer === false) || ($introducer === '')) {
                    throw new InvalidInputException('Malformed GIF: missing trailer');
                }

                $introducer = ord($introducer);
                if ($introducer === self::TRAILER) {
                    break;
                }

                if ($introducer === self::IMAGE_SEPARATOR) {
                    $frameCount++;
                    $hash = hash_init('md5');
                    if ($graphicControl !== null) {
                        $disposal = ($graphicControl['packed'] >> 2) & 0x07;
                        if ($disposal > 1) {
                            return false;
                        }
                        hash_update($hash, chr($graphicControl['packed']));
                        if (($graphicControl['packed'] & 0x01) !== 0) {
                            hash_update($hash, chr($graphicControl['transparentIndex']));
                        }
                    }
                    $imageDescriptor = self::readBytes($handle, 9, 'image descriptor');
                    hash_update($hash, $imageDescriptor);
                    $packed = ord($imageDescriptor[8]);
                    if (($packed & 0x80) !== 0) {
                        $palette = self::readBytes(
                            $handle,
                            3 * (1 << (($packed & 0x07) + 1)),
                            'local color table'
                        );
                        hash_update($hash, $palette);
                    }
                    hash_update($hash, self::readBytes($handle, 1, 'LZW minimum code size'));
                    self::hashSubBlocks($handle, $hash);

                    $frameHash = hash_final($hash);
                    if ($firstFrameHash === null) {
                        $firstFrameHash = $frameHash;
                    } elseif ($frameHash !== $firstFrameHash) {
                        return false;
                    }
                    $graphicControl = null;
                } elseif ($introducer === self::EXTENSION_INTRODUCER) {
                    $label = ord(self::readBytes($handle, 1, 'extension label'));
                    if ($label === self::GRAPHIC_CONTROL_LABEL) {
                        $graphicControl = self::readGraphicControl($handle);
                    } else {
                        self::skipSubBlocks($handle);
                    }
                } else {
                    throw new InvalidInputException(
                        'Malformed GIF: unknown block introducer (' . $introducer . ')'
                    );
                }
            }

            return ($frameCount > 1);
        } finally {
            fclose($handle);
        }
    }

    /**
     * Read a graphic control extension (positioned just after its label),
     * consuming all of its sub-blocks.
     *
     * @param  resource  $handle  Open GIF file handle
     * @return array  Array with 'packed' and 'transparentIndex' of the first
     *                (well-formed) sub-block. A malformed block yields a
     *                packed value whose disposal bits are all set, so such
     *                frames are never considered identical
     */
    private static function readGraphicControl($handle)
    {
        $size = ord(self::readBytes($handle, 1, 'sub-block size'));
        if ($size !== 4) {
            if ($size > 0) {
                self::skipBytes($handle, $size);
                self::skipSubBlocks($handle);
            }
            return array('packed' => 0xFF, 'transparentIndex' => 0);
        }
        $block = self::readBytes($handle, 4, 'graphic control extension');
        self::skipSubBlocks($handle);
        return array(
            'packed' => ord($block[0]),
            'transparentIndex' => ord($block[3]),
        );
    }

    /**
     * Hash a chain of data sub-blocks (terminated by a zero-length block)
     * into the given hash context, instead of skipping them.
     *
     * @param  resource  $handle  Open GIF file handle
     * @param  resource  $hash    Hash context from hash_init()
     */
    private static function hashSubBlocks($handle, $hash)
    {
        while (true) {
            $size = ord(self::readBytes($handle, 1, 'sub-block size'));
            if ($size === 0) {
                return;
            }
            hash_update($hash, self::readBytes($handle, $size, 'image data'));
        }
    }

    /**
     * Read an application extension (positioned just after its label),
     * consuming all of its sub-blocks.
     *
     * @param  resource  $handle  Open GIF file handle
     * @return integer|null  The NETSCAPE2.0 loop count if this is a looping
     *                       extension, null otherwise
     */
    private static function readNetscapeLoopCount($handle)
    {
        $size = ord(self::readBytes($handle, 1, 'sub-block size'));
        if ($size === 0) {
            return null;
        }
        $data = self::readBytes($handle, $size, 'application extension');
        if ($data !== 'NETSCAPE2.0') {
            self::skipSubBlocks($handle);
            return null;
        }

        $size = ord(self::readBytes($handle, 1, 'sub-block size'));
        if ($size === 0) {
            return null;
        }
        if ($size !== 3) {
            self::skipBytes($handle, $size);
            self::skipSubBlocks($handle);
            return null;
        }
        $body = self::readBytes($handle, 3, 'NETSCAPE2.0 loop block');
        self::skipSubBlocks($handle);
        if (ord($body[0]) !== 1) {
            return null;
        }
        $loopCount = unpack('v', substr($body, 1, 2));
        return $loopCount[1];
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
