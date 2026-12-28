<?php

namespace WebPConvert\Convert\Converters;

use ExecWithFallback\ExecWithFallback;

use WebPConvert\Convert\Converters\AbstractConverter;
use WebPConvert\Convert\Converters\BaseTraits\WarningLoggerTrait;
use WebPConvert\Convert\Converters\ConverterTraits\EncodingAutoTrait;
use WebPConvert\Convert\Converters\ConverterTraits\ExecTrait;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperational\SystemRequirementsNotMetException;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperationalException;
use WebPConvert\Convert\Helpers\LibwebpBinaryLocator;
use WebPConvert\Options\OptionFactory;

/**
 * Convert images to webp by calling the cwebp binary (for JPEG and PNG sources)
 * or the gif2webp binary (for GIF sources).
 *
 * @package    WebPConvert
 * @author     Bjørn Rosell <it@rosell.dk>
 * @since      Class available since Release 2.0.0
 */
class Cwebp extends AbstractConverter
{

    use EncodingAutoTrait;
    use ExecTrait;

    /** @var LibwebpBinaryLocator|null */
    private $binaryLocator;

    private function getBinaryLocator()
    {
        if (!isset($this->binaryLocator)) {
            $this->binaryLocator = new LibwebpBinaryLocator($this->logger, $this->options);
        }
        return $this->binaryLocator;
    }

    /**
     * gif2webp supports per-frame mixed encoding (-mixed flag), which the
     * EncodingAutoTrait uses in place of the encoding=auto two-pass selection
     * for GIF sources (see ::isMixedEncodingActive()).
     */
    public function supportsMixedEncoding()
    {
        return true;
    }

    private function isGifSource()
    {
        return ($this->getMimeTypeOfSource() == 'image/gif');
    }

    protected function getUnsupportedDefaultOptions()
    {
        return [];
    }

    /**
     * Get the options unique for this converter
     *
     * @return  array  Array of options
     */
    public function getUniqueOptions($imageType)
    {
        $binariesForOS = [];
        foreach ([self::$suppliedBinariesInfo, self::$suppliedGif2WebpBinariesInfo] as $suppliedBinariesInfo) {
            if (isset($suppliedBinariesInfo[PHP_OS])) {
                foreach ($suppliedBinariesInfo[PHP_OS] as $i => list($file, $hash, $version)) {
                    $binariesForOS[] = $file;
                }
            }
        }

        return OptionFactory::createOptions([
            self::niceOption(),
            ['try-cwebp', 'boolean', [
                'title' => 'Try plain cwebp/gif2webp command',
                'description' =>
                    'If set, the converter will try executing "cwebp -version" ' .
                    '(or "gif2webp -version" for GIF sources). ' .
                    'In case it succeeds, and the version is higher than those working binaries ' .
                    'found using other methods, ' .
                    'the conversion will be done by executing this binary.',
                'default' => true,
                'ui' => [
                    'component' => 'checkbox',
                    'advanced' => true
                ]
            ]],
            ['try-discovering-cwebp', 'boolean', [
                'title' => 'Try discovering cwebp/gif2webp binaries',
                'description' =>
                    'If set, the converter will try to discover installed cwebp/gif2webp binaries using a ' .
                    '"which -a cwebp" command, or in case that fails, a "whereis -b cwebp" command ' .
                    '(or the gif2webp equivalents when converting a GIF). These commands ' .
                    'will find binaries residing in PATH',
                'default' => true,
                'ui' => [
                    'component' => 'checkbox',
                    'advanced' => true
                ]
            ]],
            ['try-common-system-paths', 'boolean', [
                'title' => 'Try locating cwebp/gif2webp in common system paths',
                'description' =>
                    'If set, the converter will look for cwebp/gif2webp binaries residing in common system locations ' .
                    'such as "/usr/bin/cwebp" (or "/usr/bin/gif2webp" when converting a GIF). ' .
                    'If such exist, it is assumed that they are valid binaries. ' .
                    'A version check will be run on the binaries found (they are executed with the "-version" flag. ' .
                    'The binary with the highest version found using this method and the other enabled methods will ' .
                    'be used for the actual conversion.' .
                    'Note: All methods for discovering binaries are per default enabled. You can save a few ' .
                    'microseconds by disabling some, but it is probably not worth it, as your ' .
                    'setup will then become less resilient to system changes.',
                'default' => true,
                'ui' => [
                    'component' => 'checkbox',
                    'advanced' => true
                ]
            ]],
            ['try-supplied-binary-for-os', 'boolean', [
                'title' => 'Try precompiled cwebp/gif2webp binaries',
                'description' =>
                    'If set, the converter will try use a precompiled cwebp/gif2webp binary ' .
                    'that comes with webp-convert. ' .
                    'But only if it has a higher version that those found by other methods. As the library knows ' .
                    'the versions of its bundled binaries, no additional time is spent executing them with the ' .
                    '"-version" parameter. The binaries are hash-checked before executed. ' .
                    'The library btw. comes with several versions of precompiled binaries ' .
                    'because they have different ' .
                    'dependencies - some works on some systems and others on others.',
                'default' => true,
                'ui' => [
                    'component' => 'checkbox',
                    'advanced' => true
                ]
            ]],
            ['skip-these-precompiled-binaries', 'string', [
              'title' => 'Skip these precompiled binaries',
                  'description' =>
                      '',
                  'default' => '',
                  'ui' => [
                      'component' => 'multi-select',
                      'advanced' => true,
                      'options' => $binariesForOS,
                      'display' => "option('cwebp-try-supplied-binary-for-os') == true"
                  ]

            ]],
            ['rel-path-to-precompiled-binaries', 'string', [
              'title' => 'Rel path to precompiled binaries',
                  'description' =>
                      '',
                  'default' => './Binaries',
                  'ui' => [
                      'component' => '',
                      'advanced' => true,
                      'display' => "option('cwebp-try-supplied-binary-for-os') == true"
                  ],
                  'sensitive' => true
            ]],
            ['command-line-options', 'string', [
              'title' => 'Command line options',
                  'description' =>
                      '',
                  'default' => '',
                  'ui' => [
                      'component' => 'input',
                      'advanced' => true,
                  ]

            ]],
            ['gif2webp-command-line-options', 'string', [
              'title' => 'gif2webp command line options',
                  'description' =>
                      'Extra command line options passed to gif2webp when converting GIFs. ' .
                      'Separate from "command-line-options" (which is only passed to cwebp), because gif2webp ' .
                      'rejects cwebp flags it does not know, and vice versa.',
                  'default' => '',
                  'ui' => [
                      'component' => 'input',
                      'advanced' => true,
                  ]

            ]],
        ]);
    }


    // OS-specific binaries included in this library, along with hashes and versions.
    //
    // Only bundle cwebp builds that are free of known security vulnerabilities.
    // libwebp before 1.3.2 is affected by CVE-2023-4863 (lossless decoder), and 1.3.1
    // and below are affected by CVE-2023-1999 (lossless encoder).
    //
    // If other binaries are going to be added, notice that the first argument is what PHP_OS returns.
    // (possible values, see here: https://stackoverflow.com/questions/738823/possible-values-for-php-os)
    // Got the precompiled binaries here: https://developers.google.com/speed/webp/docs/precompiled
    // Note when changing binaries:
    // 1: Do NOT use "." in filename. It causes unzipping to fail on some hosts
    // 2: Set permission to 775. 755 causes unzipping to fail on some hosts
    private static $suppliedBinariesInfo = [
        'WINNT' => [
            ['cwebp-160-windows-x64.exe', '6a2f5cb5dce71366353ab1d9caf9c636e039f25703acfce1c148eed346f2f72a', '1.6.0'],
        ],
        'Darwin' => [
            // x86-64 is listed first. On Apple Silicon it can run through Rosetta, and if that
            // is not available, the arm64 build is tried next.
            ['cwebp-160-mac-x86-64', '5e3017e6106d331a11e6e1684baa6d60d5a48dc30047018bd142756e29014c28', '1.6.0'],
            ['cwebp-160-mac-arm64', '07ba910950253f18ca227d085848ff39be530f6ef22005e778cd48d4850734f2', '1.6.0'],
        ],
        'Linux' => [
            // Statically linked, so it does not depend on the GLIBC version on the host
            // (which the previously bundled 1.2.0 binary did - see #278)
            ['cwebp-160-linux-x86-64', '5ac7ece6bdda1587f3c169ce74ab2734994f9d14e07fc5358208443c1b29edec', '1.6.0'],
        ]
    ];

    // OS-specific gif2webp binaries included in this library (for GIF sources),
    // along with hashes and versions. Same precompiled 1.6.0 libwebp releases as the cwebp binaries above.
    private static $suppliedGif2WebpBinariesInfo = [
        'WINNT' => [
            [
                'gif2webp-160-windows-x64.exe',
                'cc0044eb724703fc87e8292fca9a4ae6b581e2a07389ee2cf631f312705dfae2',
                '1.6.0'
            ],
        ],
        'Darwin' => [
            ['gif2webp-160-mac-x86-64', 'c978f91354688913e39c83e3857d9c4da99bea5fb12cb4fca5e62fcec1368581', '1.6.0'],
            ['gif2webp-160-mac-arm64', '423c2a330f6d22ca846d5bda2cae2ab96d2b58e8773bc66a932e2c6d8c376c1f', '1.6.0'],
        ],
        'Linux' => [
            ['gif2webp-160-linux-x86-64', '96afd7d152bf425092779b4ec6fe96d5019d0f22b8c9fc01b0db8a83e0576d2a', '1.6.0'],
        ]
    ];

    /**
     *  Check all hashes of the precompiled binaries.
     *
     *  This isn't used when converting, but can be used as a startup check.
     */
    public static function checkAllHashes()
    {
        foreach ([self::$suppliedBinariesInfo, self::$suppliedGif2WebpBinariesInfo] as $suppliedBinariesInfo) {
            foreach ($suppliedBinariesInfo as $os => $arr) {
                foreach ($arr as $i => list($filename, $expectedHash)) {
                    $actualHash = hash_file("sha256", __DIR__ . '/Binaries/' . $filename);
                    if ($expectedHash != $actualHash) {
                        throw new \Exception(
                            'Hash for ' . $filename . ' is incorrect! ' .
                            'Checksum is: ' . $actualHash . ', ' .
                            ', but expected: ' . $expectedHash .
                            '. Did you transfer with FTP, but not in binary mode? '
                        );
                    }
                }
            }
        }
    }

    /**
     * Check if specific file is convertable with current converter / converter settings.
     *
     * Animated GIFs are handled by gif2webp (animation preserved). APNGs, on
     * the other hand, would go through plain cwebp, which only reads the
     * default (first) PNG image - so gate them like the other static-only
     * converters unless a static result is acceptable.
     */
    public function checkConvertability()
    {
        if ($this->isAnimatedPngSource()) {
            $this->checkAnimationLossIsAllowed(
                'Cwebp cannot preserve animation when converting APNG images ' .
                '(cwebp only reads the default PNG image; gif2webp handles GIF images only)'
            );
        }
    }

    public function checkOperationality()
    {
        $this->checkOperationalityExecTrait();

        $options = $this->options;
        if (!$options['try-supplied-binary-for-os'] &&
            !$options['try-common-system-paths'] &&
            !$options['try-cwebp'] &&
            !$options['try-discovering-cwebp']
        ) {
            throw new ConverterNotOperationalException(
                'Configured to neither try pure cwebp command, ' .
                'nor look for cweb binaries in common system locations and ' .
                'nor to use one of the supplied precompiled binaries. ' .
                'But these are the only ways this converter can convert images. No conversion can be made!'
            );
        }
    }

    private function executeBinary($binary, $commandOptions, $useNice)
    {
        // Redirect stderr to same place as stdout with "2>&1"
        // https://www.brianstorti.com/understanding-shell-script-idiom-redirect/

        $command = ($useNice ? 'nice ' : '') . $binary . ' ' . $commandOptions . ' 2>&1';

        //$logger->logLn('command options:' . $commandOptions);
        $this->logLn('Trying to convert by executing the following command:');
        $startExecuteBinaryTime = LibwebpBinaryLocator::startTimer();
        $this->logLn($command);
        ExecWithFallback::exec($command, $output, $returnCode);
        $this->logExecOutput($output);
        $this->getBinaryLocator()->logTimeSpent($startExecuteBinaryTime, 'Executing binary took: ');
        $this->logLn('');
        /*
        if ($returnCode == 255) {
            if (isset($output[0])) {
                // Could be an error like 'Error! Cannot open output file' or 'Error! ...preset... '
                $this->logLn(print_r($output[0], true));
            }
        }*/
        //$logger->logLn(self::msgForExitCode($returnCode));
        return intval($returnCode);
    }

    /**
     * Build command line options for a given version of cwebp.
     *
     * The "-near_lossless" param is not supported on older versions of cwebp, so skip on those.
     *
     * @param  string $version  Version of cwebp (ie "1.0.3")
     * @return string
     */
    private function createCommandLineOptions($version)
    {

        $this->logLn('Creating command line options for version: ' . $version);

        // we only need two decimal places for version.
        // convert to number to make it easier to compare
        $version = preg_match('#^\d+\.\d+#', $version, $matches);
        $versionNum = 0;
        if (isset($matches[0])) {
            $versionNum = floatval($matches[0]);
        } else {
            $this->logLn(
                'Could not extract version number from the following version string: ' . $version,
                'bold'
            );
        }

        //$this->logLn('version:' . strval($versionNum));

        $options = $this->options;

        $cmdOptions = [];

        // Metadata (all, exif, icc, xmp or none (default))
        // Comma-separated list of existing metadata to copy from input to output
        if ($versionNum >= 0.3) {
            $cmdOptions[] = '-metadata ' . $options['metadata'];
        } else {
            $this->logLn('Ignoring metadata option (requires cwebp 0.3)', 'italic');
        }

        // preset. Appears first in the list as recommended in the docs
        if (!is_null($options['preset'])) {
            if ($options['preset'] != 'none') {
                $cmdOptions[] = '-preset ' . escapeshellarg($options['preset']);
            }
        }

        // Size
        $addedSizeOption = false;
        if (!is_null($options['size-in-percentage'])) {
            $sizeSource = filesize($this->source);
            if ($sizeSource !== false) {
                $targetSize = floor($sizeSource * $options['size-in-percentage'] / 100);
                $cmdOptions[] = '-size ' . $targetSize;
                $addedSizeOption = true;
            }
        }

        // quality
        if (!$addedSizeOption) {
            $cmdOptions[] = '-q ' . $this->getCalculatedQuality();
        }

        // alpha-quality
        if ($this->options['alpha-quality'] !== 100) {
            $cmdOptions[] = '-alpha_q ' . escapeshellarg($this->options['alpha-quality']);
        }

        // Losless PNG conversion
        if ($options['encoding'] == 'lossless') {
            // No need to add -lossless when near-lossless is used (on version >= 0.5)
            if (($options['near-lossless'] === 100) || ($versionNum < 0.5)) {
                $cmdOptions[] = '-lossless';
            }
        }

        // Near-lossles
        if ($options['near-lossless'] !== 100) {
            if ($versionNum < 0.5) {
                $this->logLn('Ignoring near-lossless option (requires cwebp 0.5)', 'italic');
            } else {
                // The "-near_lossless" flag triggers lossless encoding. We don't want that to happen,
                // we want the "encoding" option to be respected, and we need it to be in order for
                // encoding=auto to work.
                // So: Only set when "encoding" is set to "lossless"
                if ($options['encoding'] == 'lossless') {
                    $cmdOptions[] = '-near_lossless ' . $options['near-lossless'];
                } else {
                    $this->logLn(
                        'The near-lossless option ignored for lossy'
                    );
                }
            }
        }

        // Autofilter
        if ($options['auto-filter'] === true) {
            $cmdOptions[] = '-af';
        }

        // SharpYUV
        if ($options['sharp-yuv'] === true) {
            if ($versionNum >= 0.6) {  // #284
                $cmdOptions[] = '-sharp_yuv';
            } else {
                $this->logLn('Ignoring sharp-yuv option (requires cwebp 0.6)', 'italic');
            }
        }


        // Built-in method option
        $cmdOptions[] = '-m ' . strval($options['method']);

        // Built-in low memory option
        if ($options['low-memory']) {
            $cmdOptions[] = '-low_memory';
        }

        // command-line-options
        if ($options['command-line-options']) {
            /*
            In some years, we can use the splat instead (requires PHP 5.6)
            array_push(
                $cmdOptions,
                ...LibwebpBinaryLocator::escapeShellArgOnCommandLineOptions($options['command-line-options'])
            );
            */
            $extraCommandLineOptions = LibwebpBinaryLocator::escapeShellArgOnCommandLineOptions(
                $options['command-line-options']
            );
            foreach ($extraCommandLineOptions as $cmdLineOption) {
                array_push($cmdOptions, $cmdLineOption);
            }
        }

        // Source file
        $cmdOptions[] = escapeshellarg($this->source);

        // Output
        $cmdOptions[] = '-o ' . escapeshellarg($this->destination);

        $commandOptions = implode(' ', $cmdOptions);
        //$this->logLn('command line options:' . $commandOptions);

        return $commandOptions;
    }

    /**
     * Build command line options for a given version of gif2webp.
     *
     * gif2webp only supports a subset of the cwebp options. Options that do not
     * apply are ignored with a log line, like elsewhere in this converter.
     * Additional gif2webp flags can be passed with the gif2webp-command-line-options option
     * (not the shared command-line-options, which is only passed to cwebp - gif2webp
     * exits with an error on flags it does not know).
     *
     * @param  string $version  Version of gif2webp (ie "1.6.0")
     * @return string
     */
    private function createGif2WebpCommandLineOptions($version)
    {
        $this->logLn('Creating gif2webp command line options for version: ' . $version);

        $options = $this->options;

        $cmdOptions = [];

        // Metadata (all, icc, xmp or none). gif2webp does not support exif, so filter it out
        $metadata = $options['metadata'];
        if (($metadata != 'all') && ($metadata != 'none')) {
            $keptMetadata = [];
            $droppedExif = false;
            foreach (explode(',', $metadata) as $metadataItem) {
                $metadataItem = trim($metadataItem);
                if ($metadataItem == 'exif') {
                    $droppedExif = true;
                } elseif ($metadataItem != '') {
                    $keptMetadata[] = $metadataItem;
                }
            }
            if ($droppedExif) {
                $this->logLn(
                    'Ignoring exif metadata when converting GIF with gif2webp ' .
                    '(gif2webp only supports icc and xmp, or all/none)',
                    'italic'
                );
            }
            $metadata = (count($keptMetadata) > 0) ? implode(',', $keptMetadata) : 'none';
        }
        $cmdOptions[] = '-metadata ' . $metadata;

        // Encoding. gif2webp encodes losslessly by default, so lossy and mixed
        // are opt-in flags. Mixed mode is active only in the single-pass
        // encoding=auto flow decided by the EncodingAutoTrait - explicit
        // lossy/lossless requests are honoured.
        $isMixed = $this->isMixedEncodingActive();
        if ($isMixed) {
            $cmdOptions[] = '-mixed';
        } elseif ($options['encoding'] == 'lossless') {
            // Nothing to add - lossless is the gif2webp default
        } else {
            // encoding=lossy here. encoding=auto never reaches this method untouched:
            // the encoding=auto two-pass selection sets it to lossy/lossless first
            $cmdOptions[] = '-lossy';
        }

        // Quality. gif2webp also applies -q in lossless mode, where it trades
        // compression speed for file size - like cwebp, we always pass it
        $cmdOptions[] = '-q ' . $this->getCalculatedQuality();

        // Near-lossless (gif2webp supports it like cwebp, for lossless frames)
        if ($options['near-lossless'] !== 100) {
            if (($options['encoding'] == 'lossless') || $isMixed) {
                $cmdOptions[] = '-near_lossless ' . $options['near-lossless'];
            } else {
                $this->logLn('The near-lossless option ignored for lossy');
            }
        }

        // SharpYUV (lossy only, like in gif2webp)
        if ($options['sharp-yuv'] === true) {
            if (($options['encoding'] == 'lossy') || $isMixed) {
                $cmdOptions[] = '-sharp_yuv';
            } else {
                $this->logLn('Ignoring sharp-yuv option for lossless encoding with gif2webp', 'italic');
            }
        }

        // Built-in method option
        $cmdOptions[] = '-m ' . strval($options['method']);

        // Keyframe intervals (animated WebPs). Always passed explicitly:
        // unset options resolve to webp-convert's own encoding-dependent
        // defaults (see EncodingAutoTrait::getEffectiveKmin())
        $cmdOptions[] = '-kmin ' . strval($this->getEffectiveKmin());
        $cmdOptions[] = '-kmax ' . strval($this->getEffectiveKmax());

        // Options that gif2webp does not support - ignore them with a log line each
        if (!is_null($options['preset']) && ($options['preset'] != 'none')) {
            $this->logLn(
                'Ignoring preset option when converting GIF with gif2webp (not supported by gif2webp)',
                'italic'
            );
        }
        if (!is_null($options['size-in-percentage'])) {
            $this->logLn(
                'Ignoring size-in-percentage option when converting GIF with gif2webp (not supported by gif2webp)',
                'italic'
            );
        }
        if ($options['alpha-quality'] !== 100) {
            $this->logLn(
                'Ignoring alpha-quality option when converting GIF with gif2webp (not supported by gif2webp)',
                'italic'
            );
        }
        if ($options['auto-filter'] === true) {
            $this->logLn(
                'Ignoring auto-filter option when converting GIF with gif2webp (not supported by gif2webp)',
                'italic'
            );
        }
        if ($options['low-memory']) {
            $this->logLn(
                'Ignoring low-memory option when converting GIF with gif2webp (not supported by gif2webp)',
                'italic'
            );
        }

        // gif2webp-command-line-options. Deliberately separate from the shared
        // "command-line-options" (only passed to cwebp): gif2webp exits with an
        // error on cwebp flags it does not know, so cwebp flags provided there
        // must not leak into GIF conversions (and vice versa)
        if ($options['gif2webp-command-line-options']) {
            $extraCommandLineOptions = LibwebpBinaryLocator::escapeShellArgOnCommandLineOptions(
                $options['gif2webp-command-line-options']
            );
            foreach ($extraCommandLineOptions as $cmdLineOption) {
                array_push($cmdOptions, $cmdLineOption);
            }
        }

        // Source file (the GIF)
        $cmdOptions[] = escapeshellarg($this->source);

        // Output
        $cmdOptions[] = '-o ' . escapeshellarg($this->destination);

        $commandOptions = implode(' ', $cmdOptions);

        return $commandOptions;
    }

    /**
     * Try executing a libwebp binary with the given command options.
     *
     * @param  string   $binary         Binary to execute
     * @param  string   $commandOptions Command line options for the binary
     * @param  boolean  $useNice        Whether to use "nice" command or not
     * @return boolean  success or not
     */
    private function tryBinary($binary, $commandOptions, $useNice)
    {
        $returnCode = $this->executeBinary($binary, $commandOptions, $useNice);
        if ($returnCode == 0) {
            // It has happened that even with return code 0, there was no file at destination.
            if (!file_exists($this->destination)) {
                $this->logLn('executing binary returned success code - but no file was found at destination!');
                return false;
            } else {
                $this->logLn('Success');
                return true;
            }
        } else {
            $this->logLn(
                'Exec failed (return code: ' . $returnCode . ')'
            );
            return false;
        }
    }

    protected function doActualConvert()
    {
        // GIF sources are converted with gif2webp, everything else with cwebp
        $isGif = $this->isGifSource();
        $binaryName = $isGif ? 'gif2webp' : 'cwebp';
        $pathConstantName = $isGif ? 'WEBPCONVERT_GIF2WEBP_PATH' : 'WEBPCONVERT_CWEBP_PATH';
        $suppliedBinariesInfoForOS = null;
        $allSuppliedBinariesInfo = $isGif ? self::$suppliedGif2WebpBinariesInfo : self::$suppliedBinariesInfo;
        if (isset($allSuppliedBinariesInfo[PHP_OS])) {
            $suppliedBinariesInfoForOS = $allSuppliedBinariesInfo[PHP_OS];
        }

        $binaryLocator = $this->getBinaryLocator();
        list($foundBinaries, $suppliedBinariesInfo) = $binaryLocator->discoverBinaries(
            $binaryName,
            $pathConstantName,
            $suppliedBinariesInfoForOS
        );
        $suppliedBinaries = $suppliedBinariesInfo[0];
        $allBinaries = array_merge($foundBinaries, $suppliedBinaries);

        if (count($allBinaries) == 0) {
            $this->logLn('No ' . $binaryName . ' binaries found!');

            $discoverOptions = [
                'try-supplied-binary-for-os',
                'try-common-system-paths',
                'try-cwebp',
                'try-discovering-cwebp'
            ];
            $disabledDiscoverOptions = [];
            foreach ($discoverOptions as $discoverOption) {
                if (!$this->options[$discoverOption]) {
                    $disabledDiscoverOptions[] = $discoverOption;
                }
            }
            if (count($disabledDiscoverOptions) == 0) {
                throw new SystemRequirementsNotMetException(
                    'No ' . $binaryName . ' binaries found.'
                );
            } else {
                throw new SystemRequirementsNotMetException(
                    'No ' . $binaryName . ' binaries found. Try enabling the "' .
                    implode('" option or the "', $disabledDiscoverOptions) . '" option.'
                );
            }
        }

        $detectedVersions = [];
        if (count($foundBinaries) > 0) {
            $this->logLn(
                'Detecting versions of the ' . $binaryName . ' binaries found' .
                (count($suppliedBinaries) > 0 ? ' (except supplied binaries)' : '.')
            );
            $startDetectionTime = LibwebpBinaryLocator::startTimer();
            $versions = $binaryLocator->detectVersions($foundBinaries);
            $detectedVersions = $versions['detected'];

            $binaryLocator->logTimeSpent($startDetectionTime, 'Detecting versions took: ');
        }

        //$suppliedVersions = [];
        $suppliedBinariesHash = [];
        $suppliedBinariesFilename = [];

        $binaryVersions = $detectedVersions;
        foreach ($suppliedBinariesInfo[1] as list($path, $hash, $version, $filename)) {
            $binaryVersions[$path] = $version;
            $suppliedBinariesHash[$path] = $hash;
            $suppliedBinariesFilename[$path] = $filename;
        }

        // Sort binaries so those with highest numbers comes first
        arsort($binaryVersions);
        $this->logLn(
            'Binaries ordered by version number.'
        );
        foreach ($binaryVersions as $binary => $version) {
            $this->logLn('- ' . $binary . ': (version: ' . $version . ')');
        }

        // Execute!
        $this->logLn(
            'Starting conversion, using the first of these. If that should fail, ' .
            'the next will be tried and so on.'
        );
        $useNice = ($this->options['use-nice'] && $this->checkNiceSupport());

        $success = false;
        foreach ($binaryVersions as $binary => $version) {
            if (isset($suppliedBinariesHash[$binary])) {
                if (!$binaryLocator->checkHashForSuppliedBinary($binary, $suppliedBinariesHash[$binary])) {
                    continue;
                }
                $binaryLocator->ensureSuppliedBinaryIsExecutable($binary);
            }
            $commandOptions = $isGif
                ? $this->createGif2WebpCommandLineOptions($version)
                : $this->createCommandLineOptions($version);
            if ($this->tryBinary($binary, $commandOptions, $useNice)) {
                $success = true;
                break;
            } else {
                if (isset($suppliedBinariesFilename[$binary])) {
                    $this->logLn(
                        'Note: You can prevent trying this precompiled binary, by setting the ' .
                        '"skip-these-precompiled-binaries" option to "' . $suppliedBinariesFilename[$binary] . '"'
                    );
                }
            }
        }

        // The binary sets file permissions to 664 but instead ..
        // .. $this->source file permissions should be used

        if ($success) {
            $fileStatistics = stat($this->source);
            if ($fileStatistics !== false) {
                // Apply same permissions as source file, but strip off the executable bits
                $permissions = $fileStatistics['mode'] & 0000666;
                chmod($this->destination, $permissions);
            }
        } else {
            throw new SystemRequirementsNotMetException('Failed converting. Check the conversion log for details.');
        }
    }
}
