<?php

/**
 * WebPConvert - Convert JPEG & PNG to WebP with PHP
 *
 * @link https://github.com/rosell-dk/webp-convert
 * @license MIT
 */

namespace WebPConvert\Tests\Convert\Converters;

use ExecWithFallback\ExecWithFallback;
use WebPConvert\Convert\Converters\Cwebp;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperationalException;
use WebPConvert\Loggers\BufferLogger;
use WebPConvert\WebPConvert;

use WebPConvert\Tests\CompatibleTestCase;
use WebPConvert\Tests\Convert\Exposers\CwebpExposer;

use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass WebPConvert\Convert\Converters\Cwebp
 * @covers WebPConvert\Convert\Converters\Cwebp
 */
class CwebpTest extends CompatibleTestCase
{

    public static function getImageFolder()
    {
        return realpath(__DIR__ . '/../../images');
    }

    public static function getImagePath($image)
    {
        return self::getImageFolder() . '/' . $image;
    }

    public function testConvert()
    {
        ConverterTestHelper::runAllConvertTests($this, 'Cwebp');
    }

    public function testSource()
    {
        $source = self::getImagePath('test.png');
        $cwebp = new Cwebp($source, $source . '.webp');
        $cwebpExposer = new CwebpExposer($cwebp);

        $this->assertEquals($source, $cwebpExposer->getSource());
        $this->assertTrue(file_exists($source), 'source does not exist');
    }


    /**
     * @covers ::createCommandLineOptions
     */
    public function testCreateCommandLineOptions()
    {
        $source = self::getImagePath('test.png');
        $options = [
            'quality' => 'auto',
            'method' => 3,
            'command-line-options' => '-sharpness 5 -crop 10 10 40 40 -low_memory',
        ];
        $cwebp = new Cwebp($source, $source . '.webp', $options);
        $cwebpExposer = new CwebpExposer($cwebp);

        //$cwebpExposer->prepareOptions();

        $commandLineOptions = $cwebpExposer->createCommandLineOptions();
        //$this->assertEquals('e', $commandLineOption); // use this to quickly see it...

        // Per default we have no preset set
        $this->assertDoesNotMatchRegularExpression2('#-preset#', $commandLineOptions);

        // Metadata is per default none
        $this->assertMatchesRegularExpression2('#-metadata none#', $commandLineOptions);

        // We passed the method option and set it to 3
        $this->assertMatchesRegularExpression2('#-m 3#', $commandLineOptions);

        // There must be an output option, and it must be quoted
        $this->assertMatchesRegularExpression2('#-o [\'"]#', $commandLineOptions);

        // There must be a quality option, and it must be digits
        $this->assertMatchesRegularExpression2('#-q \\d+#', $commandLineOptions);

        // -sharpness '5'
        $this->assertMatchesRegularExpression2('#-sharpness [\'"]5[\'"]#', $commandLineOptions);

        // Extra command line option with multiple values. Each are escapeshellarg'ed
        $this->assertMatchesRegularExpression2(
            '#-crop [\'"]10[\'"] [\'"]10[\'"] [\'"]40[\'"] [\'"]40[\'"]#', 
            $commandLineOptions
        );

        // Command line option (flag)
        $this->assertMatchesRegularExpression2('#-low_memory#', $commandLineOptions);

        // -sharpness '5'
        $this->assertMatchesRegularExpression2('#-sharpness [\'"]5[\'"]#', $commandLineOptions);
    }

    /**
     * @covers ::createCommandLineOptions
     */
    public function testCreateCommandLineOptions2()
    {
        $source = self::getImagePath('test.png');
        $options = [
            'quality' => 70,
            'method' => 3,
            'size-in-percentage' => 55,
            'preset' => 'picture'
        ];
        $cwebp = new Cwebp($source, $source . '.webp', $options);
        $cwebpExposer = new CwebpExposer($cwebp);

        //$cwebpExposer->prepareOptions();

        $commandLineOptions = $cwebpExposer->createCommandLineOptions();

        // Preset
        // Note that escapeshellarg uses doublequotes on Windows
        $this->assertMatchesRegularExpression2("#-preset ['\"]picture['\"]#", $commandLineOptions);

        // Size
        $fileSizeInBytes = floor($options['size-in-percentage']/100 * filesize($source));
        $this->assertEquals(1714, $fileSizeInBytes);
        $this->assertMatchesRegularExpression2('#-size ' . $fileSizeInBytes . '#', $commandLineOptions);

        // There must be no quality option, because -size overrules it.
        $this->assertDoesNotMatchRegularExpression2('#-q \\d+#', $commandLineOptions);
    }

    /**
     * @covers ::createCommandLineOptions
     */
    public function testCreateCommandLineOptions3()
    {
        $source = self::getImagePath('test.png');
        $options = [
            'encoding' => 'lossless',
            'near-lossless' => 75,
            'auto-filter' => true,
        ];
        $cwebp = new Cwebp($source, $source . '.webp', $options);
        $cwebpExposer = new CwebpExposer($cwebp);

        $commandLineOptions = $cwebpExposer->createCommandLineOptions();

        // near-lossless
        $this->assertMatchesRegularExpression2('#-near_lossless 75#', $commandLineOptions);

        // There must be no -lossless option, because -near-lossless overrules it.
        $this->assertDoesNotMatchRegularExpression2('#-lossless#', $commandLineOptions);

        // auto-filter
        $this->assertMatchesRegularExpression2('#-af#', $commandLineOptions);

        // no low-memory
        $this->assertDoesNotMatchRegularExpression2('#-low_memory#', $commandLineOptions);
    }

    /**
     * @covers ::createCommandLineOptions
     */
    public function testCreateCommandLineOptions4()
    {
        $source = self::getImagePath('test.png');
        $options = [
            'encoding' => 'lossless',
            'near-lossless' => 100,
            'low-memory' => true,
        ];
        $cwebp = new Cwebp($source, $source . '.webp', $options);
        $cwebpExposer = new CwebpExposer($cwebp);

        $commandLineOptions = $cwebpExposer->createCommandLineOptions();

        // lossless
        $this->assertMatchesRegularExpression2('#-lossless#', $commandLineOptions);

        // There must be no -near_lossless option, because -lossless overrules it.
        $this->assertDoesNotMatchRegularExpression2('#-near_lossless#', $commandLineOptions);

        // low-memory
        $this->assertMatchesRegularExpression2('#-low_memory#', $commandLineOptions);

        // No auto-filter
        $this->assertDoesNotMatchRegularExpression2('#-af#', $commandLineOptions);
    }

    /**
     * @covers ::createGif2WebpCommandLineOptions
     */
    public function testCreateGif2WebpCommandLineOptionsLossy()
    {
        $source = self::getImagePath('animated-two-colors.gif');
        $options = [
            'encoding' => 'lossy',
            'quality' => 70,
            'method' => 3,
        ];
        $cwebp = new Cwebp($source, $source . '.webp', $options);
        $cwebpExposer = new CwebpExposer($cwebp);

        $commandLineOptions = $cwebpExposer->createGif2WebpCommandLineOptions();

        // Lossy encoding is requested with the -lossy flag (lossless is the default)
        $this->assertMatchesRegularExpression2('#-lossy#', $commandLineOptions);
        $this->assertDoesNotMatchRegularExpression2('#-mixed#', $commandLineOptions);

        // Metadata is per default none
        $this->assertMatchesRegularExpression2('#-metadata none#', $commandLineOptions);

        // Quality and method are mapped like for cwebp
        $this->assertMatchesRegularExpression2('#-q 70#', $commandLineOptions);
        $this->assertMatchesRegularExpression2('#-m 3#', $commandLineOptions);

        // cwebp-only options must not be passed to gif2webp
        $this->assertDoesNotMatchRegularExpression2('#-preset#', $commandLineOptions);
        $this->assertDoesNotMatchRegularExpression2('#-alpha_q#', $commandLineOptions);
        $this->assertDoesNotMatchRegularExpression2('#-(\s|^)af(\s|$)#', $commandLineOptions);

        // There must be an output option, and it must be quoted
        $this->assertMatchesRegularExpression2('#-o [\'"]#', $commandLineOptions);
    }

    /**
     * @covers ::createGif2WebpCommandLineOptions
     */
    public function testCreateGif2WebpCommandLineOptionsLossless()
    {
        $source = self::getImagePath('animated-two-colors.gif');
        $options = [
            'encoding' => 'lossless',
            'near-lossless' => 75,
        ];
        $cwebp = new Cwebp($source, $source . '.webp', $options);
        $cwebpExposer = new CwebpExposer($cwebp);

        $commandLineOptions = $cwebpExposer->createGif2WebpCommandLineOptions();

        // Lossless is the gif2webp default - no -lossy or -mixed flag
        $this->assertDoesNotMatchRegularExpression2('#-lossy#', $commandLineOptions);
        $this->assertDoesNotMatchRegularExpression2('#-mixed#', $commandLineOptions);

        // kmin/kmax default to null (converter defaults) - no flags unless set
        $this->assertDoesNotMatchRegularExpression2('#-kmin#', $commandLineOptions);
        $this->assertDoesNotMatchRegularExpression2('#-kmax#', $commandLineOptions);

        // gif2webp supports -near_lossless like cwebp
        $this->assertMatchesRegularExpression2('#-near_lossless 75#', $commandLineOptions);
    }

    /**
     * encoding-auto-mixed makes encoding=auto use gif2webp's per-frame mixed
     * mode (the two-pass behaviour itself is handled in runActualConvert())
     *
     * @covers ::createGif2WebpCommandLineOptions
     */
    public function testCreateGif2WebpCommandLineOptionsMixed()
    {
        $source = self::getImagePath('animated-two-colors.gif');
        $options = [
            'encoding' => 'auto',
            'encoding-auto-mixed' => true,
            // (loop-compatibility is not a general option anymore; the
            // obsolete gif2webp flag remains available via the escape hatch)
            'gif2webp-command-line-options' => '-loop_compatibility',
            'kmin' => 3,
            'kmax' => 30,
            // These are cwebp-only and must be ignored (with a log line) for gif2webp
            'preset' => 'picture',
            'size-in-percentage' => 55,
            'alpha-quality' => 50,
            'metadata' => 'exif,icc',
        ];
        $logger = new BufferLogger();
        $cwebp = new Cwebp($source, $source . '.webp', $options, $logger);
        $cwebpExposer = new CwebpExposer($cwebp);

        $commandLineOptions = $cwebpExposer->createGif2WebpCommandLineOptions();

        // Mixed mode must be set, and it must not be combined with -lossy
        $this->assertMatchesRegularExpression2('#-mixed#', $commandLineOptions);
        $this->assertDoesNotMatchRegularExpression2('#-lossy#', $commandLineOptions);

        // Loop compatibility maps to the gif2webp flag of the same name
        $this->assertMatchesRegularExpression2('#-loop_compatibility#', $commandLineOptions);

        // Keyframe intervals map to the gif2webp flags
        $this->assertMatchesRegularExpression2('#-kmin 3#', $commandLineOptions);
        $this->assertMatchesRegularExpression2('#-kmax 30#', $commandLineOptions);

        // cwebp-only options must not be passed along
        $this->assertDoesNotMatchRegularExpression2('#-preset#', $commandLineOptions);
        $this->assertDoesNotMatchRegularExpression2('#-size \d+#', $commandLineOptions);
        $this->assertDoesNotMatchRegularExpression2('#-alpha_q#', $commandLineOptions);

        // gif2webp does not support exif metadata - it must be filtered out
        $this->assertMatchesRegularExpression2('#-metadata icc#', $commandLineOptions);
        $this->assertDoesNotMatchRegularExpression2('#exif#', $commandLineOptions);

        // Ignored options must be explained in the log
        $log = $logger->getText("\n");
        $this->assertTrue(strpos($log, 'preset') !== false);
        $this->assertTrue(strpos($log, 'exif') !== false);
    }

    /**
     * @covers ::checkOperationality
     */
     public function testOperatinalityException()
     {
         $source = self::getImagePath('test.png');
         $options = [
             'try-cwebp' => false,
             'try-supplied-binary-for-os' => false,
             'try-common-system-paths' => false,
             'try-discovering-cwebp' => false,
         ];
         $this->expectException(ConverterNotOperationalException::class);
         //$cwebp = new Cwebp($source, $source . '.webp', $options);
         Cwebp::convert($source, $source . '.webp', $options);
     }

    /**
     * The shared command-line-options are only passed to cwebp. They must not leak
     * into gif2webp conversions, because gif2webp exits with an error on flags it
     * does not know (ie cwebp's -sharpness). GIF-specific flags go in the separate
     * gif2webp-command-line-options option instead.
     *
     * @covers ::createGif2WebpCommandLineOptions
     */
    public function testGif2WebpCommandLineOptionsAreNotSharedWithCwebp()
    {
        $source = self::getImagePath('animated-two-colors.gif');
        $options = [
            'command-line-options' => '-sharpness 5',
            'gif2webp-command-line-options' => '-min_size -f 30',
        ];
        $cwebp = new Cwebp($source, $source . '.webp', $options);
        $cwebpExposer = new CwebpExposer($cwebp);

        $commandLineOptions = $cwebpExposer->createGif2WebpCommandLineOptions();

        // The gif-specific flags must be included (escaped like other extra options)
        $this->assertMatchesRegularExpression2('#-min_size#', $commandLineOptions);
        $this->assertMatchesRegularExpression2('#-f [\'"]30[\'"]#', $commandLineOptions);

        // The shared cwebp flags must not leak into the gif2webp command
        $this->assertDoesNotMatchRegularExpression2('#-sharpness#', $commandLineOptions);
    }

    private function webpHasChunk($webp, $chunkType)
    {
        if (substr($webp, 0, 4) != 'RIFF' || substr($webp, 8, 4) != 'WEBP') {
            return false;
        }

        $length = strlen($webp);
        for ($offset = 12; $offset + 8 <= $length;) {
            $chunkSize = unpack('V', substr($webp, $offset + 4, 4));
            $chunkSize = $chunkSize[1];
            if ($chunkSize > $length - $offset - 8) {
                return false;
            }
            if (substr($webp, $offset, 4) == $chunkType) {
                return true;
            }
            $offset += 8 + $chunkSize + ($chunkSize % 2);
        }

        return false;
    }

    private function suppliedGif2WebpOnlyOptions($skipThese = [])
    {
        return [
            'try-cwebp' => false,
            'try-supplied-binary-for-os' => true,
            'try-common-system-paths' => false,
            'try-discovering-cwebp' => false,
            'skip-these-precompiled-binaries' => implode(',', $skipThese),
        ];
    }

    /**
     * @dataProvider gifEncodingProvider
     */
    public function testConvertAnimatedGifWithGif2Webp($encodingOptions)
    {
        $source = self::getImagePath('animated-two-colors.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';

        $cwebp = new Cwebp($source, $destination);
        $suppliedBinariesInfo = (new CwebpExposer($cwebp))->getSuppliedGif2WebpBinariesInfo();
        if (!isset($suppliedBinariesInfo[PHP_OS])) {
            $this->markTestSkipped('No supplied gif2webp binaries for ' . PHP_OS);
        }

        try {
            Cwebp::convert($source, $destination, $this->suppliedGif2WebpOnlyOptions() + $encodingOptions);

            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
            $this->assertSame('RIFF', substr($webp, 0, 4));
            $this->assertSame('WEBP', substr($webp, 8, 4));

            // The animation must be preserved in the resulting WebP
            $this->assertTrue($this->webpHasChunk($webp, 'ANIM'), 'Resulting WebP is not animated');
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

    public function gifEncodingProvider()
    {
        return [
            'lossy' => [['encoding' => 'lossy']],
            'lossless' => [['encoding' => 'lossless']],
            // encoding=auto for GIFs uses mixed mode by default (encoding-auto-mixed)
            'mixed (auto)' => [['encoding' => 'auto']],
            'auto without mixed' => [['encoding' => 'auto', 'encoding-auto-mixed' => false]],
        ];
    }

    public function testConvertStaticGifWithGif2Webp()
    {
        $source = self::getImagePath('test.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';

        $cwebp = new Cwebp($source, $destination);
        $suppliedBinariesInfo = (new CwebpExposer($cwebp))->getSuppliedGif2WebpBinariesInfo();
        if (!isset($suppliedBinariesInfo[PHP_OS])) {
            $this->markTestSkipped('No supplied gif2webp binaries for ' . PHP_OS);
        }

        try {
            Cwebp::convert($source, $destination, $this->suppliedGif2WebpOnlyOptions() + ['encoding' => 'lossy']);

            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
            $this->assertSame('RIFF', substr($webp, 0, 4));
            $this->assertSame('WEBP', substr($webp, 8, 4));
            $this->assertFalse($this->webpHasChunk($webp, 'ANIM'));
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

    public function testEncodingAutoMixedBypassesEncodingAutoTwoPassForGif()
    {
        $source = self::getImagePath('animated-two-colors.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';

        $cwebp = new Cwebp($source, $destination);
        $suppliedBinariesInfo = (new CwebpExposer($cwebp))->getSuppliedGif2WebpBinariesInfo();
        if (!isset($suppliedBinariesInfo[PHP_OS])) {
            $this->markTestSkipped('No supplied gif2webp binaries for ' . PHP_OS);
        }

        try {
            // encoding=auto with encoding-auto-mixed disabled: two-pass selection must run
            $loggerAuto = new BufferLogger();
            Cwebp::convert(
                $source,
                $destination,
                $this->suppliedGif2WebpOnlyOptions() + ['encoding' => 'auto', 'encoding-auto-mixed' => false],
                $loggerAuto
            );
            $this->assertTrue(
                strpos($loggerAuto->getText("\n"), 'converting to both lossless and lossy') !== false,
                'encoding=auto did not run the two-pass selection for GIF'
            );
            unlink($destination);

            // encoding=auto with encoding-auto-mixed enabled (the default): a single
            // mixed conversion must run instead of the two-pass selection
            $loggerMixed = new BufferLogger();
            Cwebp::convert(
                $source,
                $destination,
                $this->suppliedGif2WebpOnlyOptions() + ['encoding' => 'auto', 'encoding-auto-mixed' => true],
                $loggerMixed
            );
            $logMixed = $loggerMixed->getText("\n");
            $this->assertTrue(
                strpos($logMixed, 'converting to both lossless and lossy') === false,
                'encoding-auto-mixed did not bypass the encoding=auto two-pass selection for GIF'
            );
            $this->assertTrue(strpos($logMixed, '-mixed') !== false);

            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
            $this->assertTrue($this->webpHasChunk($webp, 'ANIM'), 'Resulting WebP is not animated');
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

    /**
     * Verify that the bundled gif2webp binary for this OS and architecture can
     * report its version and convert an animated GIF to an animated WebP.
     */
    public function testUsingSuppliedGif2WebpBinaryForOS()
    {
        $source = self::getImagePath('animated-two-colors.gif');
        $destination = self::getImagePath('animated-two-colors.gif.supplied-binary.webp');

        $cwebp = new Cwebp($source, $destination);
        $cwebpExposer = new CwebpExposer($cwebp);

        $suppliedBinariesInfo = $cwebpExposer->getSuppliedGif2WebpBinariesInfo();
        if (!isset($suppliedBinariesInfo[PHP_OS])) {
            $this->markTestSkipped('No supplied gif2webp binaries for ' . PHP_OS);
        }

        $architecture = self::getCurrentArchitecture();
        $binariesForOS = $suppliedBinariesInfo[PHP_OS];
        $tested = 0;

        foreach ($binariesForOS as $binaryInfo) {
            list($file, $hash, $version) = $binaryInfo;

            if (self::getArchitectureFromFilename($file) !== $architecture) {
                continue;
            }

            $binaryPath = realpath(__DIR__ . '/../../../src/Convert/Converters/Binaries/' . $file);
            $this->assertTrue($binaryPath !== false, 'Supplied binary not found: ' . $file);

            ExecWithFallback::exec(escapeshellarg($binaryPath) . ' -version 2>&1', $output, $returnCode);
            $this->assertSame(0, $returnCode, 'Could not execute supplied binary: ' . $file);
            $this->assertNotEmpty($output, 'Supplied binary produced no version output: ' . $file);
            // gif2webp -version prints "WebP Encoder version: 1.6.0" on the first line
            $this->assertTrue(
                strpos(implode("\n", $output), $version) !== false,
                'Unexpected version from ' . $file . ': ' . implode(' ', $output)
            );

            $skipThese = [];
            foreach ($binariesForOS as $otherBinaryInfo) {
                if ($otherBinaryInfo[0] !== $file) {
                    $skipThese[] = $otherBinaryInfo[0];
                }
            }

            Cwebp::convert($source, $destination, $this->suppliedGif2WebpOnlyOptions($skipThese));

            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
            $this->assertTrue($this->webpHasChunk($webp, 'ANIM'), 'Conversion with ' . $file . ' did not preserve animation');
            unlink($destination);
            $tested++;
        }

        if ($tested === 0) {
            $this->markTestSkipped(
                'No supplied gif2webp binary for architecture ' . $architecture . ' on ' . PHP_OS
            );
        }
    }

    /**
     * Bundled gif2webp builds must be free of known security vulnerabilities,
     * like the bundled cwebp builds (see testSuppliedBinariesAreNotVulnerable).
     */
    public function testSuppliedGif2WebpBinariesAreNotVulnerable()
    {
        $source = self::getImagePath('animated-two-colors.gif');
        $cwebp = new Cwebp($source, $source . '.webp');
        $cwebpExposer = new CwebpExposer($cwebp);

        $suppliedBinariesInfo = $cwebpExposer->getSuppliedGif2WebpBinariesInfo();
        $this->assertNotEmpty($suppliedBinariesInfo);

        foreach ($suppliedBinariesInfo as $os => $binaries) {
            foreach ($binaries as $binaryInfo) {
                list($file, $hash, $version) = $binaryInfo;

                $this->assertTrue(
                    version_compare($version, '1.3.2', '>='),
                    'Bundled gif2webp "' . $file . '" for ' . $os . ' is version ' . $version .
                    ', which has known security vulnerabilities. Use libwebp 1.3.2 or newer.'
                );
            }
        }
    }

    private static function getCurrentArchitecture()
    {
        $machine = strtolower(php_uname('m'));
        if (in_array($machine, ['x86_64', 'amd64', 'x64'])) {
            return 'x64';
        }
        if (in_array($machine, ['i386', 'i486', 'i586', 'i686', 'x86'])) {
            return 'x86';
        }
        if (in_array($machine, ['arm64', 'aarch64'])) {
            return 'arm64';
        }
        return $machine;
    }

    private static function getArchitectureFromFilename($filename)
    {
        if (strpos($filename, 'arm64') !== false) {
            return 'arm64';
        }
        if ((strpos($filename, 'x86-64') !== false) || (strpos($filename, 'x64') !== false)) {
            return 'x64';
        }
        return null;
    }

    /**
     * Verify that the binary we actually bundle for this OS and architecture can
     * report its version and perform a conversion.
     *
     * This test runs on the release matrix, which covers Windows x64, Linux x64,
     * macOS x64 and macOS arm64.
     */
    public function testUsingSuppliedBinaryForOS()
    {
        $source = self::getImagePath('test.png');
        $destination = self::getImagePath('test.png.supplied-binary.webp');

        $cwebp = new Cwebp($source, $destination);
        $cwebpExposer = new CwebpExposer($cwebp);

        $suppliedBinariesInfo = $cwebpExposer->getSuppliedBinariesInfo();
        if (!isset($suppliedBinariesInfo[PHP_OS])) {
            $this->markTestSkipped('No supplied cwebp binaries for ' . PHP_OS);
        }

        $architecture = self::getCurrentArchitecture();
        $binariesForOS = $suppliedBinariesInfo[PHP_OS];
        $tested = 0;

        foreach ($binariesForOS as $binaryInfo) {
            list($file, $hash, $version) = $binaryInfo;

            if (self::getArchitectureFromFilename($file) !== $architecture) {
                continue;
            }

            $binaryPath = realpath(__DIR__ . '/../../../src/Convert/Converters/Binaries/' . $file);
            $this->assertTrue($binaryPath !== false, 'Supplied binary not found: ' . $file);

            ExecWithFallback::exec(escapeshellarg($binaryPath) . ' -version 2>&1', $output, $returnCode);
            $this->assertSame(0, $returnCode, 'Could not execute supplied binary: ' . $file);
            $this->assertNotEmpty($output, 'Supplied binary produced no version output: ' . $file);
            $this->assertSame($version, trim($output[0]), 'Unexpected version from ' . $file);

            $skipThese = [];
            foreach ($binariesForOS as $otherBinaryInfo) {
                if ($otherBinaryInfo[0] !== $file) {
                    $skipThese[] = $otherBinaryInfo[0];
                }
            }

            Cwebp::convert($source, $destination, [
                'try-cwebp' => false,
                'try-supplied-binary-for-os' => true,
                'try-common-system-paths' => false,
                'try-discovering-cwebp' => false,
                'skip-these-precompiled-binaries' => implode(',', $skipThese),
            ]);

            $this->assertFileExists($destination, 'Conversion with ' . $file . ' did not produce a file');
            $this->assertGreaterThan(0, filesize($destination), 'Conversion with ' . $file . ' produced an empty file');
            unlink($destination);
            $tested++;
        }

        if ($tested === 0) {
            $this->markTestSkipped(
                'No supplied cwebp binary for architecture ' . $architecture . ' on ' . PHP_OS
            );
        }
    }

    /**
     * Regression test for #368: a supplied binary that arrived without the
     * executable bit (Composer zip extraction, Windows copies, FTP uploads)
     * must be repaired before execution, so conversion still succeeds.
     */
    public function testSuppliedBinarySelfHealsWhenNotExecutable()
    {
        if (preg_match('/^win/i', PHP_OS)) {
            $this->markTestSkipped('Unix executable bits are not meaningful on Windows');
        }

        $source = self::getImagePath('test.png');
        $destination = self::getImagePath('test.png.self-heal.webp');

        $cwebp = new Cwebp($source, $destination);
        $cwebpExposer = new CwebpExposer($cwebp);

        $suppliedBinariesInfo = $cwebpExposer->getSuppliedBinariesInfo();
        if (!isset($suppliedBinariesInfo[PHP_OS])) {
            $this->markTestSkipped('No supplied cwebp binaries for ' . PHP_OS);
        }

        $architecture = self::getCurrentArchitecture();
        $binariesForOS = $suppliedBinariesInfo[PHP_OS];
        $tested = 0;

        foreach ($binariesForOS as $binaryInfo) {
            list($file, $hash, $version) = $binaryInfo;

            if (self::getArchitectureFromFilename($file) !== $architecture) {
                continue;
            }

            $binaryPath = realpath(__DIR__ . '/../../../src/Convert/Converters/Binaries/' . $file);
            $this->assertTrue($binaryPath !== false, 'Supplied binary not found: ' . $file);

            $skipThese = [];
            foreach ($binariesForOS as $otherBinaryInfo) {
                if ($otherBinaryInfo[0] !== $file) {
                    $skipThese[] = $otherBinaryInfo[0];
                }
            }

            $originalPermissions = fileperms($binaryPath) & 0777;
            chmod($binaryPath, 0644);
            try {
                Cwebp::convert($source, $destination, [
                    'try-cwebp' => false,
                    'try-supplied-binary-for-os' => true,
                    'try-common-system-paths' => false,
                    'try-discovering-cwebp' => false,
                    'skip-these-precompiled-binaries' => implode(',', $skipThese),
                ]);

                $this->assertFileExists($destination, 'Conversion with ' . $file . ' did not produce a file');
                $this->assertGreaterThan(0, filesize($destination), 'Conversion produced an empty file');
                $this->assertTrue(is_executable($binaryPath), 'The executable bit was not repaired: ' . $file);
            } finally {
                chmod($binaryPath, $originalPermissions);
                if (file_exists($destination)) {
                    unlink($destination);
                }
            }
            $tested++;
        }

        if ($tested === 0) {
            $this->markTestSkipped(
                'No supplied cwebp binary for architecture ' . $architecture . ' on ' . PHP_OS
            );
        }
    }

    /**
     * @covers ::ensureSuppliedBinaryIsExecutable
     */
    public function testEnsureSuppliedBinaryIsExecutableRepairsNonExecutableFile()
    {
        if (preg_match('/^win/i', PHP_OS)) {
            $this->markTestSkipped('Unix executable bits are not meaningful on Windows');
        }

        $source = self::getImagePath('test.png');
        $cwebp = new Cwebp($source, $source . '.webp');
        $cwebpExposer = new CwebpExposer($cwebp);

        $file = tempnam(sys_get_temp_dir(), 'wpc368');
        chmod($file, 0644);
        try {
            $this->assertFalse(is_executable($file));
            $cwebpExposer->ensureSuppliedBinaryIsExecutable($file);
            $this->assertTrue(is_executable($file), 'The executable bit was not repaired');
            $this->assertSame(0755, fileperms($file) & 0777);
        } finally {
            unlink($file);
        }
    }

    /**
     * @covers ::ensureSuppliedBinaryIsExecutable
     */
    public function testEnsureSuppliedBinaryIsExecutableLeavesExecutableFileAlone()
    {
        if (preg_match('/^win/i', PHP_OS)) {
            $this->markTestSkipped('Unix executable bits are not meaningful on Windows');
        }

        $source = self::getImagePath('test.png');
        $cwebp = new Cwebp($source, $source . '.webp');
        $cwebpExposer = new CwebpExposer($cwebp);

        $file = tempnam(sys_get_temp_dir(), 'wpc368');
        chmod($file, 0755);
        try {
            $cwebpExposer->ensureSuppliedBinaryIsExecutable($file);
            $this->assertSame(0755, fileperms($file) & 0777, 'Permissions of an executable file were changed');
        } finally {
            unlink($file);
        }
    }

     public function testUsingCommonSystemPaths()
     {
         $source = self::getImagePath('test.png');
         $options = [
             'try-cwebp' => false,
             'try-supplied-binary-for-os' => false,
             'try-common-system-paths' => true,
             'try-discovering-cwebp' => false,
         ];
         //$this->expectException(ConverterNotOperationalException::class);
         //$cwebp = new Cwebp($source, $source . '.webp', $options);
         try {
             Cwebp::convert($source, $source . '.webp', $options);
         } catch (ConversionFailedException $e) {
             // this is ok.
             // - but other exceptions are not!
         }
         $this->addToAssertionCount(1);

     }

    /**
     * Bundled cwebp builds must be free of known security vulnerabilities.
     *
     * libwebp 1.3.2 fixes CVE-2023-4863 (lossless decoder). 1.3.1 fixes CVE-2023-1999
     * (lossless encoder), so no bundled binary may be older than 1.3.2.
     */
    public function testSuppliedBinariesAreNotVulnerable()
    {
        $source = self::getImagePath('test.png');
        $cwebp = new Cwebp($source, $source . '.webp');
        $cwebpExposer = new CwebpExposer($cwebp);

        $suppliedBinariesInfo = $cwebpExposer->getSuppliedBinariesInfo();
        $this->assertNotEmpty($suppliedBinariesInfo);

        foreach ($suppliedBinariesInfo as $os => $binaries) {
            foreach ($binaries as $binaryInfo) {
                list($file, $hash, $version) = $binaryInfo;

                $this->assertTrue(
                    version_compare($version, '1.3.2', '>='),
                    'Bundled cwebp "' . $file . '" for ' . $os . ' is version ' . $version .
                    ', which has known security vulnerabilities. Use libwebp 1.3.2 or newer.'
                );
            }
        }
    }

    /**
     * The hardcoded hashes must match the bundled binaries.
     */
    public function testSuppliedBinaryHashes()
    {
        $this->assertNull(Cwebp::checkAllHashes());
    }

    /**
     * A PNG containing an iTXt chunk that libpng cannot read should still convert
     * successfully (#344). The bundled cwebp decodes PNGs via libpng and prints libpng
     * warnings to stderr, which the converter captures into the log. The warning must not
     * escape to PHP, and the log should explain that the warning is harmless.
     */
    public function testConvertOnPngWithUnreadableItxt()
    {
        if (preg_match('/^win/i', PHP_OS)) {
            $this->markTestSkipped('Linux-only: relies on the bundled linux cwebp binary');
        }

        $source = sys_get_temp_dir() . '/test-with-unreadable-itxt.png';
        $destination = sys_get_temp_dir() . '/test-with-unreadable-itxt.webp';
        file_put_contents(
            $source,
            ConverterTestHelper::createPngWithUnreadableItxtChunk(self::getImagePath('test.png'))
        );

        try {
            $logger = new BufferLogger();
            $warnings = [];
            set_error_handler(function ($errno, $errstr) use (&$warnings) {
                $warnings[] = $errstr;
                return true;
            });

            try {
                WebPConvert::convert($source, $destination, ['converters' => ['cwebp']], $logger);
            } finally {
                restore_error_handler();
            }

            $this->assertEquals([], $warnings, 'A PHP warning escaped during conversion');
            $this->assertTrue(file_exists($destination), 'webp was not created');
            $this->assertGreaterThan(0, filesize($destination));

            $log = $logger->getText("\n");
            $this->assertMatchesRegularExpression2('/iTXt/', $log);
            $this->assertMatchesRegularExpression2('/nothing to worry about/', $log);
            $this->assertMatchesRegularExpression2(
                '/no effect on the image, nor on the conversion result/',
                $log
            );
        } finally {
            if (file_exists($source)) {
                unlink($source);
            }
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

  /*
    public function testCwebpDefaultPaths()
    {
        $default = [
            '/usr/bin/cwebp',
            '/usr/local/bin/cwebp',
            '/usr/gnu/bin/cwebp',
            '/usr/syno/bin/cwebp'
        ];

        foreach ($default as $key) {
            $this->assertContains($key, Cwebp::$cwebpDefaultPaths);
        }
    }*/

    /**
     * @expectedException \Exception
     */
     /*
    public function testUpdateBinariesInvalidFile()
    {
        $array = [];

        Cwebp::updateBinaries('InvalidFile', 'Hash', $array);
    }*/

    /**
     * @expectedException \Exception
     */
     /*
    public function testUpdateBinariesInvalidHash()
    {
        $array = [];

        Cwebp::updateBinaries('cwebp-linux', 'InvalidHash', $array);
    }

    public function testUpdateBinaries()
    {
        $file = 'cwebp.exe';
        $filePath = realpath(__DIR__ . '/../../Converters/Binaries/' . $file);
        $hash = hash_file('sha256', $filePath);
        $array = [];

        $this->assertContains($filePath, Cwebp::updateBinaries($file, $hash, $array));
    }

    public function testEscapeFilename()
    {
        $wrong = '/path/to/file Na<>me."ext"';
        $right = '/path/to/file\\\ Name.\&#34;ext\&#34;';

        $this->assertEquals($right, Cwebp::escapeFilename($wrong));
    }

    public function testHasNiceSupport()
    {
        $this->assertNotNull(Cwebp::hasNiceSupport());
    }*/
/*
    public function testConvert()
    {
        $source = realpath(__DIR__ . '/../test.jpg');
        $destination = realpath(__DIR__ . '/../test.webp');
        $quality = 85;
        $stripMetadata = true;

        $this->assertTrue(Cwebp::convert($source, $destination, $quality, $stripMetadata));
    }*/

}
