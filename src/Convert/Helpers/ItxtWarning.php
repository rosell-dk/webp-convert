<?php

namespace WebPConvert\Convert\Helpers;

/**
 * Helper for recognizing and explaining harmless libpng iTXt warnings.
 *
 * @package    WebPConvert
 * @author     Bjørn Rosell <it@rosell.dk>
 * @since      Class available since Release 2.10.1
 */
class ItxtWarning
{
    /**
     * Whether the text contains an iTXt warning that is known to be harmless.
     *
     * libpng warns about iTXt chunks that it cannot read ("iTXt: bad compression info" on
     * libpng 1.6, "Unknown iTXt compression type or method" on libpng 1.5, ie the one shipped
     * with CentOS 7) - and skips the chunk, so the image is not affected. iTXt chunks only
     * contain text metadata, which is not needed for the conversion.
     *
     * Only the compression warnings are considered harmless. Other iTXt warnings (ie CRC
     * errors or out of memory) may indicate a real problem (#372).
     *
     * @param   string  $text  Text that may contain an iTXt warning (ie warnings captured
     *                 during a load, or output from a converter binary)
     * @return  boolean
     */
    public static function isHarmless($text)
    {
        // The word boundary ensures that "decompression" does not match
        return (bool) preg_match('/iTXt[^\r\n]*\bcompress/i', $text);
    }

    /**
     * Get the explanation to log when isHarmless() returns true.
     *
     * @return  string
     */
    public static function getHarmlessExplanation()
    {
        return 'The warning is however nothing to worry about: it only means that a text metadata ' .
            'chunk in the PNG (iTXt) could not be read and was skipped. It has no effect on the ' .
            'image, nor on the conversion result';
    }
}
