<?php

// TODO:
// Read this: https://sourcemaking.com/design_patterns/strategy

namespace WebPConvert\Convert\Converters;

use WebPConvert\Helpers\GifInfo;
use WebPConvert\Helpers\InputValidator;
use WebPConvert\Helpers\MimeType;
use WebPConvert\Helpers\PngInfo;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperational\SystemRequirementsNotMetException;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use WebPConvert\Convert\Converters\BaseTraits\AutoQualityTrait;
use WebPConvert\Convert\Converters\BaseTraits\DestinationPreparationTrait;
use WebPConvert\Convert\Converters\BaseTraits\LoggerTrait;
use WebPConvert\Convert\Converters\BaseTraits\OptionsTrait;
use WebPConvert\Convert\Converters\BaseTraits\WarningLoggerTrait;
use WebPConvert\Exceptions\WebPConvertException;
use WebPConvert\Loggers\BaseLogger;

/**
 * Base for all converter classes.
 *
 * @package    WebPConvert
 * @author     Bjørn Rosell <it@rosell.dk>
 * @since      Class available since Release 2.0.0
 */
abstract class AbstractConverter
{
    use AutoQualityTrait;
    use OptionsTrait;
    use WarningLoggerTrait;
    use DestinationPreparationTrait;
    use LoggerTrait;

    /**
     * The actual conversion is be done by a concrete converter extending this class.
     *
     * At the stage this method is called, the abstract converter has taken preparational steps.
     * - It has created the destination folder (if neccesary)
     * - It has checked the input (valid mime type)
     * - It has set up an error handler, mostly in order to catch and log warnings during the doConvert fase
     *
     * Note: This method is not meant to be called from the outside. Use the static *convert* method for converting
     *       or, if you wish, create an instance with ::createInstance() and then call ::doConvert()
     *
     * @throws ConversionFailedException in case conversion failed in an antipiciated way (or subclass)
     * @throws \Exception in case conversion failed in an unantipiciated way
     */
    abstract protected function doActualConvert();

    /**
     * Whether or not the converter supports lossless encoding (even for jpegs)
     *
     * PS: Converters that supports lossless encoding all use the EncodingAutoTrait, which
     * overrides this function.
     *
     * @return  boolean  Whether the converter supports lossless encoding (even for jpegs).
     */
    public function supportsLossless()
    {
        return false;
    }

    /** @var string  The filename of the image to convert (complete path) */
    protected $source;

    /** @var string  Where to save the webp (complete path) */
    protected $destination;

    /**
     * Check basis operationality
     *
     * Converters may override this method for the purpose of performing basic operationaly checks. It is for
     * running general operation checks for a conversion method.
     * If some requirement is not met, it should throw a ConverterNotOperationalException (or subtype)
     *
     * The method is called internally right before calling doActualConvert() method.
     * - It SHOULD take options into account when relevant. For example, a missing api key for a
     *   cloud converter should be detected here
     * - It should NOT take the actual filename into consideration, as the purpose is *general*
     *   For that pupose, converters should override checkConvertability
     *   Also note that doConvert method is allowed to throw ConverterNotOperationalException too.
     *
     * @return  void
     */
    public function checkOperationality()
    {
    }

    /**
     * Converters may override this for the purpose of performing checks on the concrete file.
     *
     * This can for example be used for rejecting big uploads in cloud converters or rejecting unsupported
     * image types.
     *
     * @return  void
     */
    public function checkConvertability()
    {
    }

    /**
     * Constructor.
     *
     * @param   string  $source              path to source file
     * @param   string  $destination         path to destination
     * @param   array   $options (optional)  options for conversion
     * @param   BaseLogger $logger (optional)
     */
    final public function __construct($source = '', $destination = '', $options = [], $logger = null)
    {
        if ($source == '') {
            return;
        }
        InputValidator::checkSourceAndDestination($source, $destination);

        $this->source = $source;
        $this->destination = $destination;

        $this->setLogger($logger);
        $this->setProvidedOptions($options);

        if (!isset($this->options['_skip_input_check'])) {
            $this->logLn('WebP Convert 2.9.0 ignited', 'bold');
            $this->logLn('PHP version: ' . phpversion());
            if (isset($_SERVER['SERVER_SOFTWARE'])) {
                $this->logLn('Server software: ' . $_SERVER['SERVER_SOFTWARE']);
            }
            $this->logLn('');
            if (isset($this->options['log-call-arguments']) && $this->options['log-call-arguments']) {
                $this->logLn('source: ' . $this->source);
                $this->logLn('destination: ' . $this->destination);
                $this->logLn('');
            }

            $this->logLn(self::getConverterDisplayName() . ' converter ignited', 'bold');
        }
    }

    /**
     * Get source.
     *
     * @return string  The source.
     */
    public function getSource()
    {
        return $this->source;
    }

    /**
     * Get destination.
     *
     * @return string  The destination.
     */
    public function getDestination()
    {
        return $this->destination;
    }

    /**
     * Set destination.
     *
     * @param   string  $destination         path to destination
     * @return  void
     */
    public function setDestination($destination)
    {
        $this->destination = $destination;
    }


    /**
     *  Get converter name for display (defaults to the class name (short)).
     *
     *  Converters can override this.
     *
     * @return string  A display name, ie "Gd"
     */
    protected static function getConverterDisplayName()
    {
        // https://stackoverflow.com/questions/19901850/how-do-i-get-an-objects-unqualified-short-class-name/25308464
        return substr(strrchr('\\' . static::class, '\\'), 1);
    }


    /**
     *  Get converter id (defaults to the class name lowercased)
     *
     *  Converters can override this.
     *
     * @return string  A display name, ie "Gd"
     */
    protected static function getConverterId()
    {
        return strtolower(self::getConverterDisplayName());
    }


    /**
     * Create an instance of this class
     *
     * @param  string  $source       The path to the file to convert
     * @param  string  $destination  The path to save the converted file to
     * @param  array   $options      (optional)
     * @param  \WebPConvert\Loggers\BaseLogger   $logger       (optional)
     *
     * @return static
     */
    public static function createInstance($source, $destination, $options = [], $logger = null)
    {
        return new static($source, $destination, $options, $logger);
    }

    protected function logReduction($source, $destination)
    {
        $canControlWarnings = method_exists($this, 'disableWarningsTemporarily')
            && method_exists($this, 'reenableWarnings');
        if ($canControlWarnings) {
            $this->disableWarningsTemporarily();
        }
        $sourceSize = @filesize($source);
        $destSize = @filesize($destination);
        if ($canControlWarnings) {
            $this->reenableWarnings();
        }
        if (($sourceSize === false) || ($sourceSize === 0) || ($destSize === false)) {
            $this->logLn('(could not determine file sizes)');
            return;
        }
        $this->log(round(($sourceSize - $destSize) / $sourceSize * 100) . '% ');
        if ($sourceSize < 10000) {
            $this->logLn('(went from ' . strval($sourceSize) . ' bytes to ' . strval($destSize) . ' bytes)');
        } else {
            $this->logLn('(went from ' . round($sourceSize / 1024) . ' kb to ' . round($destSize / 1024) . ' kb)');
        }
    }

    /**
     * Run conversion.
     *
     * @return void
     */
    private function doConvertImplementation()
    {
        $beginTime = microtime(true);

        $this->activateWarningLogger();

        try {
            $this->checkOptions();

            // Prepare destination folder
            $this->createWritableDestinationFolder();
            $this->removeExistingDestinationIfExists();

            if (!isset($this->options['_skip_input_check'])) {
                // Check that a file can be written to destination
                $this->checkDestinationWritable();
            }

            $this->checkOperationality();
            $this->checkConvertability();

            if ($this->options['log-call-arguments']) {
                $this->logOptions();
                $this->logLn('');
            }

            $this->runActualConvert();

            $source = $this->source;
            $destination = $this->destination;

            if (!@file_exists($destination)) {
                throw new ConversionFailedException('Destination file is not there: ' . $destination);
            }

            if (@filesize($destination) === 0) {
                @unlink($destination);
                throw new ConversionFailedException('Destination file was completely empty');
            }

            if (!isset($this->options['_suppress_success_message'])) {
                $this->ln();
                $this->log('Converted image in ' . round((microtime(true) - $beginTime) * 1000) . ' ms');

                $sourceSize = @filesize($source);
                if ($sourceSize !== false) {
                    $this->log(', reducing file size with ');
                    $this->logReduction($source, $destination);
                }
            }
        } finally {
            $this->deactivateWarningLogger();
        }
    }

    //private function logEx
    /**
     * Start conversion.
     *
     * Usually it would be more convenience to call the static convert method, but alternatively you can call
     * call ::createInstance to get an instance and then ::doConvert().
     *
     * @return void
     */
    public function doConvert()
    {
        try {
            //trigger_error('hello', E_USER_ERROR);
            $this->doConvertImplementation();
        } catch (WebPConvertException $e) {
            $this->logLn('');
            /*
            if (isset($e->description) && ($e->description != '')) {
                $this->log('Error: ' . $e->description . '. ', 'bold');
            } else {
                $this->log('Error: ', 'bold');
            }
            */
            $this->log('Error: ', 'bold');
            $this->logLn($e->getMessage(), 'bold');
            throw $e;
        } catch (\Exception $e) {
            $className = get_class($e);
            $classNameParts = explode("\\", $className);
            $shortClassName = array_pop($classNameParts);

            $this->logLn('');
            $this->logLn($shortClassName . ' thrown in ' . $e->getFile() . ':' . $e->getLine(), 'bold');
            $this->logLn('Message: "' . $e->getMessage() . '"', 'bold');

            $this->logLn('Trace:');
            foreach ($e->getTrace() as $trace) {
                //$this->logLn(print_r($trace, true));
                if (isset($trace['file']) && isset($trace['line'])) {
                    $this->logLn(
                        $trace['file'] . ':' . $trace['line']
                    );
                }
            }
            throw $e;
        } catch (\Throwable $e) {
            $className = get_class($e);
            $classNameParts = explode("\\", $className);
            $shortClassName = array_pop($classNameParts);

            $this->logLn('');
            $this->logLn($shortClassName . ' thrown in ' . $e->getFile() . ':' . $e->getLine(), 'bold');
            $this->logLn('Message: "' . $e->getMessage() . '"', 'bold');
            throw $e;
        }
    }

    /**
     * Runs the actual conversion (after setup and checks)
     * Simply calls the doActualConvert() of the actual converter.
     * However, in the EncodingAutoTrait, this method is overridden to make two conversions
     * and select the smallest.
     *
     * @return void
     */
    protected function runActualConvert()
    {
        $this->doActualConvert();
    }

    /**
     * Convert an image to webp.
     *
     * @param   string  $source              path to source file
     * @param   string  $destination         path to destination
     * @param   array   $options (optional)  options for conversion
     * @param   BaseLogger $logger (optional)
     *
     * @throws  ConversionFailedException   in case conversion fails in an antipiciated way
     * @throws  \Exception   in case conversion fails in an unantipiciated way
     * @return  void
     */
    public static function convert($source, $destination, $options = [], $logger = null)
    {
        $c = self::createInstance($source, $destination, $options, $logger);
        $c->doConvert();
        //echo $instance->id;
    }

    /**
     * Get mime type for image (best guess).
     *
     * It falls back to using file extension. If that fails too, false is returned
     *
     * PS: Is it a security risk to fall back on file extension?
     * - By setting file extension to "jpg", one can lure our library into trying to convert a file, which isn't a jpg.
     * hmm, seems very unlikely, though not unthinkable that one of the converters could be exploited
     *
     * @return  string|false|null mimetype (if it is an image, and type could be determined / guessed),
     *    false (if it is not an image type that the server knowns about)
     *    or null (if nothing can be determined)
     */
    public function getMimeTypeOfSource()
    {
        return MimeType::getMimeTypeDetectionResult($this->source);
    }

    /**
     * Check if the source is an animated GIF (more than one frame).
     *
     * A GIF that cannot be inspected is treated as not animated here - the
     * conversion attempt itself will fail for such a file.
     *
     * @return boolean
     */
    protected function isAnimatedGifSource()
    {
        if ($this->getMimeTypeOfSource() != 'image/gif') {
            return false;
        }
        try {
            return GifInfo::isAnimated($this->source);
        } catch (\WebPConvert\Exceptions\InvalidInputException $e) {
            $this->logLn(
                'Note: The GIF source could not be inspected for animation: ' . $e->getMessage(),
                'italic'
            );
            return false;
        }
    }

    /**
     * Check if all frames of the GIF source are identical (see GifInfo::allFramesIdentical()).
     *
     * Only used at decision points where an animated GIF would otherwise be
     * rejected for losing its animation: if all frames are identical, a static
     * result is visually equivalent to the animation, so the apparent loss is
     * not real. A GIF that cannot be inspected is treated as not identical
     * (the apparent loss is then handled as usual).
     *
     * @return boolean
     */
    protected function allGifFramesIdentical()
    {
        if ($this->getMimeTypeOfSource() != 'image/gif') {
            return false;
        }
        try {
            return GifInfo::allFramesIdentical($this->source);
        } catch (\WebPConvert\Exceptions\InvalidInputException $e) {
            $this->logLn(
                'Note: The GIF source could not be inspected for frame identity: ' . $e->getMessage(),
                'italic'
            );
            return false;
        }
    }

    /**
     * Check if the source is an animated PNG (APNG, more than one frame).
     *
     * Like the GIF equivalent, a PNG that cannot be inspected is treated as
     * not animated here - the conversion attempt itself will fail for such a
     * file.
     *
     * @return boolean
     */
    protected function isAnimatedPngSource()
    {
        if ($this->getMimeTypeOfSource() != 'image/png') {
            return false;
        }
        try {
            return PngInfo::isAnimated($this->source);
        } catch (\WebPConvert\Exceptions\InvalidInputException $e) {
            $this->logLn(
                'Note: The PNG source could not be inspected for animation: ' . $e->getMessage(),
                'italic'
            );
            return false;
        }
    }

    /**
     * Check if all frames of the APNG source are identical (see PngInfo::allFramesIdentical()).
     *
     * @return boolean
     */
    protected function allPngFramesIdentical()
    {
        if ($this->getMimeTypeOfSource() != 'image/png') {
            return false;
        }
        try {
            return PngInfo::allFramesIdentical($this->source);
        } catch (\WebPConvert\Exceptions\InvalidInputException $e) {
            $this->logLn(
                'Note: The PNG source could not be inspected for frame identity: ' . $e->getMessage(),
                'italic'
            );
            return false;
        }
    }

    /**
     * Check if the source is an animated GIF or APNG.
     *
     * @return boolean
     */
    protected function isAnimatedSource()
    {
        return $this->isAnimatedGifSource() || $this->isAnimatedPngSource();
    }

    /**
     * Check if all frames of the animated source (GIF or APNG) are identical.
     *
     * @return boolean
     */
    protected function allSourceFramesIdentical()
    {
        if ($this->getMimeTypeOfSource() == 'image/gif') {
            return $this->allGifFramesIdentical();
        }
        if ($this->getMimeTypeOfSource() == 'image/png') {
            return $this->allPngFramesIdentical();
        }
        return false;
    }

    /**
     * Whether the user explicitly provided the "preserve-animation" option
     * (directly, via a source-type sub-array such as "png", or via a
     * converter-prefixed key - all are merged into providedOptions).
     *
     * @return boolean
     */
    protected function hasExplicitPreserveAnimationOption()
    {
        return isset($this->providedOptions['preserve-animation']);
    }

    /**
     * Resolve the effective "preserve-animation" setting for this source.
     *
     * An explicitly provided option always wins. When it is not set, the
     * default depends on the source type: animated GIFs are preserved by
     * default, while animated PNGs are not preserved by default *yet* -
     * APNG conversion has always produced a static first frame, and flipping
     * the PNG default will be announced in advance (see
     * docs/development/animated-png.md, #378).
     *
     * @return boolean
     */
    protected function getEffectivePreserveAnimation()
    {
        if ($this->hasExplicitPreserveAnimationOption()) {
            return !empty($this->providedOptions['preserve-animation']);
        }
        if ($this->getMimeTypeOfSource() == 'image/png') {
            return false;
        }
        return true;
    }

    /**
     * Determine whether a static (first-frame) result is acceptable for an
     * animated source, and why.
     *
     * @return string|null  One of "identical-frames" (a static result is
     *                      visually equivalent), "preserve-animation-disabled"
     *                      (the user deliberately requested static output),
     *                      "allow-animation-loss" (the user accepts the loss
     *                      as a fallback), or null when a static result must
     *                      not be accepted
     */
    protected function getAnimationLossAcceptance()
    {
        if ($this->allSourceFramesIdentical()) {
            return 'identical-frames';
        }
        if (!$this->getEffectivePreserveAnimation()) {
            return 'preserve-animation-disabled';
        }
        if (!empty($this->options['allow-animation-loss'])) {
            return 'allow-animation-loss';
        }
        return null;
    }

    /**
     * Gate for converters that can only produce a static (first-frame) result
     * from an animated source.
     *
     * Does nothing when the source is not an animated GIF/APNG, or when a
     * static result is acceptable (see ::getAnimationLossAcceptance()) - in
     * the latter cases a note or warning is logged. Otherwise throws, so the
     * converter fails and the Stack can try another converter.
     *
     * Inspection failures are translated to a conversion-failed
     * InvalidInputException (instead of the helpers' InvalidInputException),
     * so the Stack catches them as conversion failures and can fall back.
     *
     * @param  string  $cannotPreserveMsg  Message describing why this converter cannot preserve animation
     * @throws \WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperational\SystemRequirementsNotMetException
     * @throws \WebPConvert\Convert\Exceptions\ConversionFailed\InvalidInputException
     * @return void
     */
    protected function checkAnimationLossIsAllowed($cannotPreserveMsg)
    {
        $mimeType = $this->getMimeTypeOfSource();
        if ($mimeType == 'image/gif') {
            $sourceKind = 'GIF';
            try {
                $isAnimated = GifInfo::isAnimated($this->source);
            } catch (\WebPConvert\Exceptions\InvalidInputException $e) {
                throw new \WebPConvert\Convert\Exceptions\ConversionFailed\InvalidInputException(
                    'Failed to inspect the GIF source',
                    'The GIF source could not be inspected for animation: ' . $e->getMessage()
                );
            }
        } elseif ($mimeType == 'image/png') {
            $sourceKind = 'PNG';
            try {
                $isAnimated = PngInfo::isAnimated($this->source);
            } catch (\WebPConvert\Exceptions\InvalidInputException $e) {
                throw new \WebPConvert\Convert\Exceptions\ConversionFailed\InvalidInputException(
                    'Failed to inspect the PNG source',
                    'The PNG source could not be inspected for animation: ' . $e->getMessage()
                );
            }
        } else {
            return;
        }

        if (!$isAnimated) {
            return;
        }

        $acceptance = $this->getAnimationLossAcceptance();
        if ($acceptance === 'identical-frames') {
            $this->logLn(
                'Note: All frames of the ' . $sourceKind . ' are identical, so a static WebP is visually ' .
                'equivalent to the animation'
            );
            return;
        }
        if ($acceptance === 'preserve-animation-disabled') {
            if ($this->hasExplicitPreserveAnimationOption()) {
                $reason = 'Continuing because preserve-animation is false';
            } else {
                $reason = 'Continuing with the current default for PNG sources ' .
                    '(preserve-animation is not set; the default will change to true in an upcoming release)';
            }
            $this->logLn(
                'Note: ' . $cannotPreserveMsg . '. The resulting WebP will be static (first frame only). ' .
                $reason
            );
            return;
        }
        if ($acceptance === 'allow-animation-loss') {
            $this->logLn(
                'Warning: ' . $cannotPreserveMsg . '. The resulting WebP will be static (first frame only). ' .
                'Continuing because allow-animation-loss is true'
            );
            return;
        }

        throw new SystemRequirementsNotMetException(
            $cannotPreserveMsg . '. If you would prefer converting only the first frame, ' .
            'set the preserve-animation option to false (deliberate static result), ' .
            'set the allow-animation-loss option to true (accept loss as a fallback), ' .
            'or use another converter'
        );
    }

    /**
     * Remove the per-frame files that old ImageMagick versions write instead
     * of an animated WebP (eg "image-0.webp", "image-1.webp" next to the
     * destination file). Used by converters based on ImageMagick when the
     * destination file was not created for an animated GIF source.
     */
    protected function unlinkSceneFiles()
    {
        $scenePattern = preg_replace('/\.webp$/i', '-*.webp', $this->destination);
        $sceneFiles = glob($scenePattern);
        if (is_array($sceneFiles)) {
            foreach ($sceneFiles as $sceneFile) {
                if (preg_match('/-\d+\.webp$/i', $sceneFile)) {
                    @unlink($sceneFile);
                }
            }
        }
    }
}
