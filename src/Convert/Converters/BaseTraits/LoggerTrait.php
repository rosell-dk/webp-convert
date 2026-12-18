<?php

namespace WebPConvert\Convert\Converters\BaseTraits;

/**
 * Trait for providing logging capabilities.
 *
 * This trait is currently only used in the AbstractConverter class. It has been extracted into a
 * trait in order to bundle the methods concerning logging.
 *
 * @package    WebPConvert
 * @author     Bjørn Rosell <it@rosell.dk>
 * @since      Class available since Release 2.0.0
 */
trait LoggerTrait
{

    /** @var \WebPConvert\Loggers\BaseLogger|null  The logger (or null if not set) */
    protected $logger;

    /**
     * Set logger
     *
     * @param   \WebPConvert\Loggers\BaseLogger $logger (optional)  $logger
     * @return  void
     */
    public function setLogger($logger = null)
    {
        $this->logger = $logger;
    }

    /**
     * Write a line to the logger.
     *
     * @param  string  $msg    The line to write.
     * @param  string  $style  (optional) Ie "italic" or "bold"
     * @return void
     */
    public function logLn($msg, $style = '')
    {
        if (isset($this->logger)) {
            $this->logger->logLn($msg, $style);
        }
    }

    /**
     * New line
     *
     * @return  void
     */
    protected function ln()
    {
        if (isset($this->logger)) {
            $this->logger->ln();
        }
    }

    /**
     * Write to the logger, without newline
     *
     * @param  string  $msg    What to write.
     * @param  string  $style  (optional) Ie "italic" or "bold"
     * @return void
     */
    public function log($msg, $style = '')
    {
        if (isset($this->logger)) {
            $this->logger->log($msg, $style);
        }
    }

    /**
     * Explain the iTXt warning, if the text contains the harmless one.
     *
     * libpng warns about iTXt chunks that it cannot read ("iTXt: bad compression info" on
     * libpng 1.6, "Unknown iTXt compression type or method" on libpng 1.5, ie the one shipped
     * with CentOS 7) - and skips the chunk, so the image is not affected. iTXt chunks only
     * contain text metadata, which is not needed for the conversion, so the warning is
     * harmless - and we tell that, so that it does not worry anyone (#344). Beware that
     * libpng 1.5 even warns about completely standard compressed chunks.
     *
     * Only the compression warnings are explained. Other iTXt warnings (ie CRC errors or
     * out of memory) may indicate a real problem and must not be explained away (#372).
     *
     * @param   string  $text  Text that may contain an iTXt warning (ie warnings captured
     *                 during a load, or output from a converter binary)
     * @return  void
     */
    protected function explainItxtWarningIfAny($text)
    {
        // The word boundary ensures that "decompression" does not match
        if (!preg_match('/iTXt[^\r\n]*\bcompress/i', $text)) {
            return;
        }
        $this->logLn(
            'The warning is however nothing to worry about: it only means that a text metadata ' .
            'chunk in the PNG (iTXt) could not be read and was skipped. It has no effect on the ' .
            'image, nor on the conversion result'
        );
    }
}
