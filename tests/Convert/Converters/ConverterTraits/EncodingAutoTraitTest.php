<?php

namespace WebPConvert\Tests\Convert\Converters\ConverterTraits;

use WebPConvert\Convert\Converters\AbstractConverter;
use WebPConvert\Convert\Converters\ConverterTraits\EncodingAutoTrait;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use WebPConvert\Tests\Convert\TestConverters\EncodingAutoTestConverter;

use PHPUnit\Framework\TestCase;

class EncodingAutoTraitTest extends TestCase
{
    public static function getImageFolder()
    {
        return realpath(__DIR__ . '/../../../images');
    }

    public static function getImagePath($image)
    {
        return self::getImageFolder() . '/' . $image;
    }

    private function tempDir($name)
    {
        $dir = sys_get_temp_dir() . '/wpc-351-' . $name . '-' . str_replace('.', '', uniqid('', true));
        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }
        return $dir;
    }

    private function cleanupDir($dir)
    {
        foreach ((array) glob($dir . '/*') as $file) {
            @unlink($file);
        }
        @rmdir($dir);
    }

    private function convertWithBehaviour($dirName, $behaviour)
    {
        $dir = $this->tempDir($dirName);
        $destination = $dir . '/test.png.webp';

        $converter = EncodingAutoTestConverter::createInstance(
            self::getImagePath('test.png'),
            $destination,
            ['encoding' => 'auto']
        );
        $converter->behaviour = $behaviour;

        $warnings = [];
        $handler = function () use (&$warnings) {
            $warnings[] = func_get_arg(1);
            return true;
        };
        set_error_handler($handler);

        try {
            $converter->doConvert();
        } finally {
            restore_error_handler();
        }

        return [$dir, $destination, $warnings, $converter];
    }

    public function testAutoPicksSmallerAndCleansTemps()
    {
        list($dir, $destination, $warnings) = $this->convertWithBehaviour('pick-smaller', function ($c) {
            $dest = $c->getDestination();
            if (strpos($dest, '.lossless.') !== false) {
                file_put_contents($dest, str_repeat('L', 100));
            } else {
                file_put_contents($dest, str_repeat('Y', 200));
            }
        });

        try {
            $this->assertFileExists($destination);
            $this->assertSame(100, filesize($destination));
            $leftovers = glob($dir . '/*.webp');
            $this->assertCount(1, $leftovers);
            $this->assertEmpty($warnings);
        } finally {
            $this->cleanupDir($dir);
        }
    }

    public function testMissingLossyTempPicksLosslessAndWarnsNothing()
    {
        list($dir, $destination, $warnings) = $this->convertWithBehaviour('missing-lossy', function ($c) {
            $dest = $c->getDestination();
            if (strpos($dest, '.lossy.') !== false) {
                // Simulate: this conversion produced a file, but another request moved it away
                // before selection happened.
                file_put_contents($dest, str_repeat('Y', 200));
                return;
            }
            // Lossless pass: create lossless output and remove the lossy temp,
            // simulating the race described in #351.
            file_put_contents($dest, str_repeat('L', 100));
            foreach ((array) glob(dirname($dest) . '/*.lossy.*.webp') as $f) {
                @unlink($f);
            }
        });

        try {
            $this->assertFileExists($destination);
            $this->assertSame(100, filesize($destination));
            $leftovers = glob($dir . '/*.webp');
            $this->assertCount(1, $leftovers);
            // No "stat failed" / rename warnings should leak.
            $bad = array_filter($warnings, function ($w) {
                return stripos($w, 'stat failed') !== false || stripos($w, 'rename(') !== false;
            });
            $this->assertEmpty($bad, 'Unexpected warnings: ' . implode(' | ', $warnings));
        } finally {
            $this->cleanupDir($dir);
        }
    }

    public function testBothMissingThrowsClearExceptionAndCleansUp()
    {
        $dir = $this->tempDir('both-missing');
        $destination = $dir . '/test.png.webp';

        $converter = EncodingAutoTestConverter::createInstance(
            self::getImagePath('test.png'),
            $destination,
            ['encoding' => 'auto']
        );
        $converter->behaviour = function ($c) {
            // Produce nothing
        };

        try {
            $this->expectException(ConversionFailedException::class);
            $this->expectExceptionMessage('Neither the lossless nor the lossy conversion produced a usable file');
            $converter->doConvert();
        } finally {
            $this->assertFalse(file_exists($destination));
            $leftovers = glob($dir . '/*.webp');
            $this->assertEmpty($leftovers);
            $this->cleanupDir($dir);
        }
    }

    public function testLosslessConversionThrowsCleansLossyTemp()
    {
        $dir = $this->tempDir('lossless-throws');
        $destination = $dir . '/test.png.webp';

        $converter = EncodingAutoTestConverter::createInstance(
            self::getImagePath('test.png'),
            $destination,
            ['encoding' => 'auto']
        );
        $converter->behaviour = function ($c) {
            $dest = $c->getDestination();
            if (strpos($dest, '.lossy.') !== false) {
                file_put_contents($dest, str_repeat('Y', 200));
                return;
            }
            if (strpos($dest, '.lossless.') !== false) {
                throw new ConversionFailedException('lossless failed on purpose');
            }
        };

        try {
            $this->expectException(ConversionFailedException::class);
            $this->expectExceptionMessage('lossless failed on purpose');
            $converter->doConvert();
        } finally {
            $this->assertFalse(file_exists($destination));
            $leftovers = glob($dir . '/*.webp');
            $this->assertEmpty($leftovers, 'Temp files leaked: ' . implode(', ', (array) $leftovers));
            $this->cleanupDir($dir);
        }
    }

    public function testAutoConversionSucceedsWhenGetmypidIsUnavailable()
    {
        global $pretend;
        reset_pretending();
        // Hosts such as Kinsta disable getmypid() (see #375)
        $pretend['functionsNotExisting'] = ['getmypid'];

        $dir = null;
        try {
            list($dir, $destination, $warnings) = $this->convertWithBehaviour('no-getmypid', null);

            $this->assertFileExists($destination);
            $this->assertEmpty($warnings, 'Unexpected warnings: ' . implode(' | ', $warnings));
            $leftovers = glob($dir . '/*.webp');
            $this->assertCount(1, (array) $leftovers);
        } finally {
            reset_pretending();
            if ($dir !== null) {
                $this->cleanupDir($dir);
            }
        }
    }
}

require_once(__DIR__ . '/../pretend.inc');
