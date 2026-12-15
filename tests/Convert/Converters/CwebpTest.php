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
