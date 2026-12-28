<?php

namespace WebPConvert\Convert\Converters;

use ExecWithFallback\ExecWithFallback;
use LocateBinaries\LocateBinaries;

use WebPConvert\Convert\Converters\AbstractConverter;
use WebPConvert\Convert\Converters\ConverterTraits\EncodingAutoTrait;
use WebPConvert\Convert\Converters\ConverterTraits\ExecTrait;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperational\SystemRequirementsNotMetException;
use WebPConvert\Convert\Exceptions\ConversionFailed\InvalidInputException;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use WebPConvert\Helpers\GifInfo;
use WebPConvert\Options\OptionFactory;

//use WebPConvert\Convert\Exceptions\ConversionFailed\InvalidInput\TargetNotFoundException;

/**
 * Convert images to webp by calling gmagick binary (gm).
 *
 * @package    WebPConvert
 * @author     Bjørn Rosell <it@rosell.dk>
 * @since      Class available since Release 2.0.0
 */
class GraphicsMagick extends AbstractConverter
{
    use ExecTrait;
    use EncodingAutoTrait;

    protected function getUnsupportedDefaultOptions()
    {
        return [
            'near-lossless',
            'size-in-percentage',
        ];
    }

    /**
     * Get the options unique for this converter
     *
     * @return  array  Array of options
     */
    public function getUniqueOptions($imageType)
    {
        return OptionFactory::createOptions([
            self::niceOption(),
            ['try-common-system-paths', 'boolean', [
                'title' => 'Try locating GraphicsMagick in common system paths',
                'description' => 'If set, the converter will look for a GraphicsMagick "gm" binary ' .
                    'in common system locations. ' .
                    'Candidates are used only after verifying that they identify as GraphicsMagick.',
                'default' => true,
                'ui' => [
                    'component' => 'checkbox',
                    'advanced' => true
                ]
            ]]
        ]);
    }

    private $binaryPath = null;

    /**
     * Check whether a candidate identifies as GraphicsMagick.
     *
     * @param  string $candidate  Binary name or path to check
     * @return bool
     */
    private function isGraphicsMagickBinary($candidate)
    {
        ExecWithFallback::exec($candidate . ' -version 2>&1', $output, $returnCode);
        return $this->isGraphicsMagickVersionOutput($output, $returnCode);
    }

    /**
     * @param  mixed $output     Command output
     * @param  int   $returnCode Command return code
     * @return bool
     */
    private function isGraphicsMagickVersionOutput($output, $returnCode)
    {
        if (($returnCode != 0) || (!is_array($output)) || (count($output) == 0)) {
            return false;
        }
        return (stripos(implode("\n", $output), 'GraphicsMagick') !== false);
    }

    /**
     * @param  array         $candidates  Binary names/paths, in preference order
     * @param  callable|null $verifier    Optional verification callable
     * @return string|null
     */
    private function selectGraphicsMagickBinary($candidates, $verifier = null)
    {
        if (is_null($verifier)) {
            $verifier = [$this, 'isGraphicsMagickBinary'];
        }
        foreach ($candidates as $candidate) {
            if (call_user_func($verifier, $candidate)) {
                return $candidate;
            }
        }
        return null;
    }

    private function getPath()
    {
        if (!is_null($this->binaryPath)) {
            return $this->binaryPath;
        }
        if (defined('WEBPCONVERT_GRAPHICSMAGICK_PATH')) {
            $this->binaryPath = constant('WEBPCONVERT_GRAPHICSMAGICK_PATH');
            return $this->binaryPath;
        }
        if (!empty(getenv('WEBPCONVERT_GRAPHICSMAGICK_PATH'))) {
            $this->binaryPath = getenv('WEBPCONVERT_GRAPHICSMAGICK_PATH');
            return $this->binaryPath;
        }

        $candidates = [];
        if ($this->options['try-common-system-paths']) {
            $candidates = LocateBinaries::locateInCommonSystemPaths('gm');
        }
        $candidates[] = 'gm';
        $selected = $this->selectGraphicsMagickBinary($candidates);
        $this->binaryPath = (!is_null($selected) ? $selected : 'gm');
        return $this->binaryPath;
    }

    public function isInstalled()
    {
        ExecWithFallback::exec($this->getPath() . ' -version 2>&1', $output, $returnCode);
        return ($returnCode == 0);
    }

    public function getVersion()
    {
        ExecWithFallback::exec($this->getPath() . ' -version 2>&1', $output, $returnCode);
        if (($returnCode == 0) && isset($output[0])) {
            return preg_replace('#http.*#', '', $output[0]);
        }
        return 'unknown';
    }

    // Check if webp delegate is installed
    public function isWebPDelegateInstalled()
    {
        ExecWithFallback::exec($this->getPath() . ' -version 2>&1', $output, $returnCode);
        foreach ($output as $line) {
            if (preg_match('#WebP.*yes#i', $line)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Check if specific file is convertable with current converter / converter settings.
     *
     * GraphicsMagick's WebP encoder only writes a single frame, so an animated
     * GIF would lose its animation. Such conversions are therefore only allowed
     * when the allow-animation-loss option is true.
     */
    public function checkConvertability()
    {
        if ($this->getMimeTypeOfSource() != 'image/gif') {
            return;
        }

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

        $msg = 'GraphicsMagick cannot preserve animation when converting GIFs ' .
            '(its WebP encoder only writes a single frame)';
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
     * Check (general) operationality of imagack converter executable
     *
     * @throws SystemRequirementsNotMetException  if system requirements are not met
     */
    public function checkOperationality()
    {
        $this->checkOperationalityExecTrait();

        if (!$this->isInstalled()) {
            throw new SystemRequirementsNotMetException('gmagick is not installed');
        }
        if (!$this->isWebPDelegateInstalled()) {
            throw new SystemRequirementsNotMetException('webp delegate missing');
        }
    }

    /**
     * Build command line options
     *
     * @return string
     */
    private function createCommandLineOptions()
    {
        // For available webp options, check out:
        // https://github.com/kstep/graphicsmagick/blob/master/coders/webp.c

        $commandArguments = [];

        /*
        if ($this->isQualityDetectionRequiredButFailing()) {
            // Unlike imagick binary, it seems gmagick binary uses a fixed
            // quality (75) when quality is omitted
            // So we cannot simply omit in order to get same quality as source.
            // But perhaps there is another way?
            // Check out #91 - it is perhaps as easy as this: "-define jpeg:preserve-settings"
        }
        */
        $commandArguments[] = '-quality ' . escapeshellarg($this->getCalculatedQuality());

        $options = $this->options;

        // preset
        if (!is_null($options['preset'])) {
            if ($options['preset'] != 'none') {
                $imageHint = $options['preset'];
                switch ($imageHint) {
                    case 'drawing':
                    case 'icon':
                    case 'text':
                        $imageHint = 'graph';
                        $this->logLn(
                            'Note: the preset was mapped to "graph" because graphicsmagick does not support ' .
                            '"drawing", "icon" and "text", but grouped these into one option: "graph".'
                        );
                }
                $commandArguments[] = '-define webp:image-hint=' . escapeshellarg($imageHint);
            }
        }

        // encoding
        if ($options['encoding'] == 'lossless') {
            // Btw:
            // I am not sure if we should set "quality" for lossless.
            // Quality should not apply to lossless, but my tests shows that it does in some way for gmagick
            // setting it low, you get bad visual quality and small filesize. Setting it high, you get the opposite
            // Some claim it is a bad idea to set quality, but I'm not so sure.
            // https://stackoverflow.com/questions/4228027/
            // First, I do not just get bigger images when setting quality, as toc777 does.
            // Secondly, the answer is very old and that bad behaviour is probably fixed by now.
            $commandArguments[] = '-define webp:lossless=true';
        } else {
            $commandArguments[] = '-define webp:lossless=false';
        }

        if ($options['auto-filter'] === true) {
            $commandArguments[] = '-define webp:auto-filter=true';
        }

        if ($options['alpha-quality'] !== 100) {
            $commandArguments[] = '-define webp:alpha-quality=' . strval($options['alpha-quality']);
        }

        if ($options['low-memory']) {
            $commandArguments[] = '-define webp:low-memory=true';
        }

        if ($options['sharp-yuv'] === true) {
            $commandArguments[] = '-define webp:use-sharp-yuv=true';
        }

        if ($options['metadata'] == 'none') {
            $commandArguments[] = '-strip';
        }

        $commandArguments[] = '-define webp:method=' . $options['method'];

        $commandArguments[] = escapeshellarg($this->source);
        $commandArguments[] = escapeshellarg('webp:' . $this->destination);

        return implode(' ', $commandArguments);
    }

    protected function doActualConvert()
    {
        //$this->logLn('Using quality:' . $this->getCalculatedQuality());

        $this->logLn('Version: ' . $this->getVersion());

        $command = $this->getPath() . ' convert ' . $this->createCommandLineOptions() . ' 2>&1';

        $useNice = ($this->options['use-nice'] && $this->checkNiceSupport());
        if ($useNice) {
            $command = 'nice ' . $command;
        }
        $this->logLn('Executing command: ' . $command);
        ExecWithFallback::exec($command, $output, $returnCode);

        $this->logExecOutput($output);
        if ($returnCode == 0) {
            $this->logLn('success');
        } else {
            $this->logLn('return code: ' . $returnCode);
        }

        if ($returnCode == 127) {
            throw new SystemRequirementsNotMetException('gmagick is not installed');
        }
        if ($returnCode != 0) {
            $this->logLn('command:' . $command);
            $this->logLn('return code:' . $returnCode);
            $this->logLn('output:' . print_r(implode("\n", $output), true));
            throw new SystemRequirementsNotMetException('The exec() call failed');
        }
    }
}
