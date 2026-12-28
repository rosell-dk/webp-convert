<?php

namespace WebPConvert\Convert\Converters;

use ExecWithFallback\ExecWithFallback;
use LocateBinaries\LocateBinaries;

use WebPConvert\Convert\Converters\AbstractConverter;
use WebPConvert\Convert\Converters\ConverterTraits\ExecTrait;
use WebPConvert\Convert\Converters\ConverterTraits\EncodingAutoTrait;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperational\SystemRequirementsNotMetException;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use WebPConvert\Helpers\WebpInfo;
use WebPConvert\Options\OptionFactory;

//use WebPConvert\Convert\Exceptions\ConversionFailed\InvalidInput\TargetNotFoundException;

/**
 * Convert images to webp by calling imagemagick binary.
 *
 * @package    WebPConvert
 * @author     Bjørn Rosell <it@rosell.dk>
 * @since      Class available since Release 2.0.0
 */
class ImageMagick extends AbstractConverter
{
    use ExecTrait;
    use EncodingAutoTrait;

    protected function getUnsupportedDefaultOptions()
    {
        return [
            'size-in-percentage',
        ];
    }

    /**
     *  Get the options unique for this converter
     *
     * @return  array  Array of options
     */
    public function getUniqueOptions($imageType)
    {
        return OptionFactory::createOptions([
            self::niceOption(),
            ['try-common-system-paths', 'boolean', [
                'title' => 'Try locating ImageMagick in common system paths',
                'description' =>
                    'If set, the converter will look for ImageMagick binaries ("magick", or legacy "convert") ' .
                    'residing in common system locations such as "/usr/bin/magick". ' .
                    'Candidates are only used after verifying that they identify as ImageMagick, so on Windows ' .
                    'the unrelated filesystem tool "C:\\Windows\\System32\\convert.exe" is never executed (#377). ',
                'default' => true,
                'ui' => [
                    'component' => 'checkbox',
                    'advanced' => true
                ]
            ]],
        ]);
    }

    // To futher improve this converter, I could check out:
    // https://github.com/Orbitale/ImageMagickPHP

    private $binaryPath = null;

    /**
     * Check whether a candidate binary actually identifies as ImageMagick.
     *
     * This matters on Windows, where a bare "convert" resolves to the
     * filesystem tool in C:\Windows\System32, which exists on every machine
     * but has nothing to do with ImageMagick (#377). That particular binary
     * is rejected outright, without executing it. Other candidates are
     * verified by running "<candidate> -version" and requiring both a zero
     * exit code and "ImageMagick" in the output.
     *
     * @param  string $candidate  Binary name or path to check
     * @return bool
     */
    private function isImageMagickBinary($candidate)
    {
        if ($this->isUnrelatedWindowsConvert($candidate)) {
            return false;
        }
        ExecWithFallback::exec($candidate . ' -version 2>&1', $output, $returnCode);
        if ($returnCode != 0) {
            return false;
        }
        if (!is_array($output)) {
            return false;
        }
        return (stripos(implode("\n", $output), 'ImageMagick') !== false);
    }

    /**
     * Check whether a candidate is the unrelated Windows filesystem convert tool.
     *
     * On Windows, C:\Windows\System32\convert.exe exists on every machine and
     * must never be executed with converter arguments (#377). Its SysWOW64 and
     * Sysnative variants are the same tool. A bare "convert" candidate on
     * Windows resolves to it through PATH and is rejected as well; on other
     * systems "convert" is the legitimate legacy ImageMagick 6 command.
     *
     * @param  string    $candidate  Binary name or path to check
     * @param  bool|null $isWindows  Optional OS override (mainly for tests)
     * @return bool
     */
    private function isUnrelatedWindowsConvert($candidate, $isWindows = null)
    {
        if (is_null($isWindows)) {
            $isWindows = (stripos(PHP_OS, 'WIN') === 0);
        }
        $normalized = str_replace('\\', '/', $candidate);
        if (preg_match('#(^|/)(system32|syswow64|sysnative)/convert(\\.exe)?$#i', $normalized)) {
            return true;
        }
        if ($isWindows && (strpos($normalized, '/') === false)) {
            return in_array(strtolower($normalized), ['convert', 'convert.exe'], true);
        }
        return false;
    }

    /**
     * Return the first candidate that verifies as ImageMagick, or null.
     *
     * @param  array         $candidates  Binary names/paths, in preference order
     * @param  callable|null $verifier    Optional verification callable (mainly for tests).
     *                                    Defaults to isImageMagickBinary().
     * @return string|null
     */
    private function selectImageMagickBinary($candidates, $verifier = null)
    {
        if (is_null($verifier)) {
            $verifier = [$this, 'isImageMagickBinary'];
        }
        foreach ($candidates as $candidate) {
            if (call_user_func($verifier, $candidate)) {
                return $candidate;
            }
        }
        return null;
    }

    /**
     * The IM7 unified "magick" CLI needs the "convert" subcommand before
     * image settings: "magick -strip in.jpg webp:out.webp" fails with
     * "no images found for operation '-strip'", while
     * "magick convert -strip in.jpg webp:out.webp" works. The legacy
     * "convert" binary (IM6, and the IM7 compatibility shim) already
     * implies the subcommand, so it gets none.
     *
     * @param  string $binaryPath  Selected binary (name or path)
     * @return string  " convert" for the magick binary, "" otherwise
     */
    private function getConvertSubCommand($binaryPath)
    {
        $baseName = strtolower(basename(str_replace('\\', '/', $binaryPath)));
        if ($baseName === 'magick' || $baseName === 'magick.exe') {
            return ' convert';
        }
        return '';
    }

    private function getPath()
    {
        if (!is_null($this->binaryPath)) {
            return $this->binaryPath;
        }

        if (defined('WEBPCONVERT_IMAGEMAGICK_PATH')) {
            $this->binaryPath = constant('WEBPCONVERT_IMAGEMAGICK_PATH');
            return $this->binaryPath;
        }
        if (!empty(getenv('WEBPCONVERT_IMAGEMAGICK_PATH'))) {
            $this->binaryPath = getenv('WEBPCONVERT_IMAGEMAGICK_PATH');
            return $this->binaryPath;
        }

        // Since ImageMagick 7 the command is "magick"; "convert" is the
        // legacy (v6) name. Prefer "magick", but only ever use a candidate
        // after verifying that it identifies as ImageMagick - a bare
        // "convert" on Windows is the filesystem tool, not ImageMagick (#377)
        $candidates = [];
        if ($this->options['try-common-system-paths']) {
            $candidates = array_merge(
                $candidates,
                LocateBinaries::locateInCommonSystemPaths('magick'),
                LocateBinaries::locateInCommonSystemPaths('convert')
            );
        }
        $candidates[] = 'magick';
        $candidates[] = 'convert';

        $selected = $this->selectImageMagickBinary($candidates);
        // No verified binary: fall back to "magick" (not bare "convert", which
        // on Windows would be the filesystem tool). The operationality check
        // will then fail cleanly with "imagemagick is not installed"
        $this->binaryPath = (!is_null($selected) ? $selected : 'magick');
        return $this->binaryPath;
    }

    private function getVersion()
    {
        ExecWithFallback::exec($this->getPath() . ' -version 2>&1', $output, $returnCode);
        if (($returnCode == 0) && isset($output[0])) {
            return $output[0];
        } else {
            return 'unknown';
        }
    }

    public function isInstalled()
    {
        ExecWithFallback::exec($this->getPath() . ' -version 2>&1', $output, $returnCode);
        return ($returnCode == 0);
    }

    // Check if webp delegate is installed
    public function isWebPDelegateInstalled()
    {
        ExecWithFallback::exec($this->getPath() . ' -list delegate 2>&1', $output, $returnCode);
        foreach ($output as $line) {
            if (preg_match('#webp\\s*=#i', $line)) {
                return true;
            }
        }

        // try other command
        ExecWithFallback::exec($this->getPath() . ' -list configure 2>&1', $output, $returnCode);
        foreach ($output as $line) {
            if (preg_match('#DELEGATE.*webp#i', $line)) {
                return true;
            }
        }

        return false;

        // PS, convert -version does not output delegates on travis, so it is not reliable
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
            throw new SystemRequirementsNotMetException(
                'imagemagick is not installed (cannot execute: "' . $this->getPath() . '")'
            );
        }
        if (!$this->isWebPDelegateInstalled()) {
            throw new SystemRequirementsNotMetException('webp delegate missing');
        }
    }

    /**
     * Check if specific file is convertable with current converter / converter settings.
     *
     * ImageMagick's PNG coder exposes only the default image of an APNG, so
     * an APNG would silently become a static WebP unless a static result is
     * acceptable. Animated GIFs are unaffected: they use the coalesce +
     * ANIM post-check path in doActualConvert().
     */
    public function checkConvertability()
    {
        if ($this->isAnimatedPngSource()) {
            $this->checkAnimationLossIsAllowed(
                'ImageMagick cannot preserve animation when converting APNG images ' .
                '(ImageMagick\'s PNG coder only exposes the first frame)'
            );
        }
    }

    /**
     * Build command line options
     *
     * @param  string $versionNumber. Ie "6.9.10-23"
     * @return string
     */
    private function createCommandLineOptions($versionNumber = 'unknown')
    {
        // Available webp options for imagemagick are documented here:
        // - https://imagemagick.org/script/webp.php
        // - https://github.com/ImageMagick/ImageMagick/blob/main/coders/webp.c
        //
        // Animation-specific options - examined 2026-12-27 against coders/webp.c
        // (WriteAnimatedWEBPImage() and the option parsing in WriteWEBPImage()):
        // ImageMagick currently exposes NO animation-specific webp defines.
        // The anim encoder options it sets are only "verbose" (from -verbose)
        // and kmin/kmax, hardcoded from the uniform frame config
        // (lossless: kmin 9/kmax 17, lossy: kmin 3/kmax 5). In particular
        // libwebp's "allow_mixed" (gif2webp -mixed: pick lossy/lossless per
        // frame) is never set and cannot be enabled via -define, so per-frame
        // mixed encoding is not achievable through this converter at present.
        // An upstream feature request for a "webp:allow-mixed" define is planned.
        //
        // Periodic re-check: re-read WriteAnimatedWEBPImage() and the
        // SetBooleanOption/SetIntegerOption list in WriteWEBPImage() in
        // coders/webp.c - new animation options (mixed, kmin, kmax, ...)
        // would appear there first. If ImageMagick ever exposes them, the
        // candidates to wire up here are webp:allow-mixed (for the general
        // "encoding-auto-mixed" option) and webp:kmin/webp:kmax.
        //
        // We should perhaps implement low-memory. Its already in cwebp, it
        // could perhaps be promoted to a general option

        $commandArguments = [];
        if ($this->isQualityDetectionRequiredButFailing()) {
            // quality:auto was specified, but could not be determined.
            // we cannot apply the max-quality logic, but we can provide auto quality
            // simply by not specifying the quality option.
        } else {
            $commandArguments[] = '-quality ' . escapeshellarg($this->getCalculatedQuality());
        }

        $options = $this->options;

        if (!is_null($options['preset'])) {
            // "image-hint" is at least available from 6.9.4-0 (I can't see further back)
            if ($options['preset'] != 'none') {
                $imageHint = $options['preset'];
                switch ($imageHint) {
                    case 'drawing':
                    case 'icon':
                    case 'text':
                        $imageHint = 'graph';
                        $this->logLn(
                            'The "preset" value was mapped to "graph" because imagemagick does not support "drawing",' .
                            ' "icon" and "text", but grouped these into one option: "graph".'
                        );
                }
                $commandArguments[] = '-define webp:image-hint=' . escapeshellarg($imageHint);
            }
        }

        if ($options['encoding'] == 'lossless') {
            // lossless is at least available from 6.9.4-0 (I can't see further back)
            $commandArguments[] = '-define webp:lossless=true';
        }

        if ($options['low-memory']) {
            // low-memory is at least available from 6.9.4-0 (I can't see further back)
            $commandArguments[] = '-define webp:low-memory=true';
        }

        if ($options['auto-filter'] === true) {
            // auto-filter is at least available from 6.9.4-0 (I can't see further back)
            $commandArguments[] = '-define webp:auto-filter=true';
        }

        if ($options['metadata'] == 'none') {
            $commandArguments[] = '-strip';
        }

        if ($options['alpha-quality'] !== 100) {
            // alpha-quality is at least available from 6.9.4-0 (I can't see further back)
            $commandArguments[] = '-define webp:alpha-quality=' . strval($options['alpha-quality']);
        }

        if ($options['sharp-yuv'] === true) {
            if (version_compare($versionNumber, '7.0.8-26', '>=')) {
                $commandArguments[] = '-define webp:use-sharp-yuv=true';
            } else {
                $this->logLn(
                    'Note: "sharp-yuv" option is not supported in your version of ImageMagick. ' .
                        'ImageMagic >= 7.0.8-26 is required',
                    'italic'
                );
            }
        }

        if ($options['near-lossless'] != 100) {
            if (version_compare($versionNumber, '7.0.10-54', '>=')) { // #299
                $commandArguments[] = '-define webp:near-lossless=' . escapeshellarg($options['near-lossless']);
            } else {
                $this->logLn(
                    'Note: "near-lossless" option is not supported in your version of ImageMagick. ' .
                        'ImageMagic >= 7.0.10-54 is required',
                    'italic'
                );
            }
        }

        // "method" is at least available from 6.9.4-0 (I can't see further back)
        $commandArguments[] = '-define webp:method=' . $options['method'];

        $commandArguments[] = escapeshellarg($this->source);

        if ($this->isAnimatedGifSource()) {
            // Composite the GIF frames before writing, so that sub-rectangle
            // frames and disposal methods result in correct full frames
            // in the animated WebP
            $commandArguments[] = '-coalesce';
        }

        $commandArguments[] = escapeshellarg('webp:' . $this->destination);

        return implode(' ', $commandArguments);
    }

    protected function doActualConvert()
    {
        $version = $this->getVersion();

        $this->logLn($version);

        preg_match('#\d+\.\d+\.\d+[\d\.\-]+#', $version, $matches);
        $versionNumber = (isset($matches[0]) ? $matches[0] : 'unknown');

        $this->logLn('Extracted version number: ' . $versionNumber);

        $command = $this->getPath() . $this->getConvertSubCommand($this->getPath()) . ' ' .
            $this->createCommandLineOptions($versionNumber) . ' 2>&1';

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
            throw new SystemRequirementsNotMetException('imagemagick is not installed');
        }
        if ($returnCode != 0) {
            throw new SystemRequirementsNotMetException('The exec call failed');
        }

        if (($returnCode == 0) && $this->isAnimatedGifSource() &&
            (!file_exists($this->destination) || !WebpInfo::isAnimated($this->destination))) {
            // Some ImageMagick builds cannot write animated WebP and produce a
            // static result instead - or, in old versions (< 7.0.8-68 /
            // < 6.9.10-85), no destination file at all, writing one file per
            // frame. Never lose animation silently - fail this converter so
            // the Stack can fall back
            $destinationExists = file_exists($this->destination);
            $prerequisite = $this->getAnimatedWebPSupportRequirement($versionNumber);

            if ($destinationExists && $this->allGifFramesIdentical()) {
                $this->logLn(
                    'Note: All frames of the GIF are identical, so the static WebP is visually ' .
                    'equivalent to the animation - accepting the static result'
                );
            } elseif ($destinationExists && !empty($this->options['allow-animation-loss'])) {
                $this->logLn(
                    'Warning: ImageMagick did not preserve animation when converting this image to WebP. ' .
                    'The resulting WebP is static (first frame only). ' .
                    $prerequisite . '. ' .
                    'Continuing because allow-animation-loss is true'
                );
            } else {
                if ($destinationExists) {
                    @unlink($this->destination);
                    $reason = 'the resulting WebP is static';
                    $hint = 'If you would prefer converting only the first frame, ' .
                        'set the allow-animation-loss option to true, or use another converter';
                } else {
                    $this->unlinkSceneFiles();
                    $reason = 'no destination file was created (older ImageMagick versions write ' .
                        'one file per frame instead of an animated WebP)';
                    $hint = 'Use another converter, or upgrade ImageMagick';
                }
                throw new ConversionFailedException(
                    'ImageMagick did not preserve animation when converting this image to WebP (' .
                    $reason . '). ' . $prerequisite . '. ' . $hint
                );
            }
        }
    }

    /**
     * Describe the animated WebP prerequisite that this ImageMagick version
     * or build apparently misses (used in the animation-loss messages).
     * Depending on the detected version, the likely cause is either an old
     * ImageMagick (animated WebP writing arrived in 7.0.8-68 / 6.9.10-85),
     * or a new-enough build compiled without libwebpmux (which only supports
     * single-frame WebP). With an unknown version, both are mentioned.
     *
     * @param  string  $versionNumber  Extracted version number, or 'unknown'
     * @return string
     */
    private function getAnimatedWebPSupportRequirement($versionNumber)
    {
        if ($versionNumber === 'unknown') {
            return 'Preserving animation requires ImageMagick >= 7.0.8-68 (or >= 6.9.10-85) ' .
                'built with the libwebp and libwebpmux delegate libraries (without libwebpmux, ' .
                'only single-frame WebP is supported; check with "magick -list format | grep -i webp"). ' .
                'Note that if all frames of the GIF are identical, the encoder may write a static ' .
                'WebP even when animated support is present';
        }

        $versionSupportsAnimatedWebP = version_compare($versionNumber, '7.0.8-68', '>=')
            || (version_compare($versionNumber, '6.9.10-85', '>=') &&
                version_compare($versionNumber, '7.0.0', '<'));

        if (!$versionSupportsAnimatedWebP) {
            return 'This ImageMagick version (' . $versionNumber . ') cannot write animated WebP - ' .
                'support was added in ImageMagick 7.0.8-68 (or 6.9.10-85+)';
        }

        return 'This ImageMagick build (' . $versionNumber . ') apparently lacks animated WebP support, ' .
            'which requires the libwebpmux delegate library (>= 0.5.0) alongside libwebp at build time ' .
            '(without libwebpmux, only single-frame WebP is supported; ' .
            'check with "magick -list format | grep -i webp"). ' .
            'Note that if all frames of the GIF are identical, the encoder may write a static ' .
            'WebP even when animated support is present';
    }
}
