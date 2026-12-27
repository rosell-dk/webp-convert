<?php
/**
 * WebPConvert - Convert JPEG & PNG to WebP with PHP
 *
 * @link https://github.com/rosell-dk/webp-convert
 * @license MIT
 */

namespace WebPConvert\Tests\Convert\Converters;

use WebPConvert\Convert\Converters\ImageMagick;
use WebPConvert\Tests\Convert\Exposers\ImageMagickExposer;

use PHPUnit\Framework\TestCase;

/**
 * Guards #377: the imagemagick converter must run the ImageMagick binary
 * ("magick" since v7, legacy "convert" before), and must never run the
 * unrelated Windows filesystem tool C:\Windows\System32\convert.exe.
 *
 * @coversNothing
 */
class ImageMagickBinaryTest extends TestCase
{

    private function getExposer()
    {
        $source = ImageMagickTest::getImagePath('test.jpg');
        $destination = ImageMagickTest::getImagePath('test.jpg.webp');
        return new ImageMagickExposer(new ImageMagick($source, $destination));
    }

    public function testSelectsFirstVerifiedCandidate()
    {
        $exposer = $this->getExposer();
        $onlySecondIsImageMagick = function ($candidate) {
            return $candidate === 'magick';
        };
        $selected = $exposer->selectImageMagickBinary(
            ['C:\\Windows\\System32\\convert.exe', 'magick', 'convert'],
            $onlySecondIsImageMagick
        );
        $this->assertSame('magick', $selected);
    }

    public function testReturnsNullWhenNoCandidateVerifies()
    {
        $exposer = $this->getExposer();
        $nothingVerifies = function ($candidate) {
            return false;
        };
        $selected = $exposer->selectImageMagickBinary(['magick', 'convert'], $nothingVerifies);
        $this->assertNull($selected);
    }

    public function testWindowsSystem32ConvertExeIsNeverAccepted()
    {
        // The filesystem convert.exe in System32 exists on every Windows
        // machine. It must be rejected without being executed at all.
        $exposer = $this->getExposer();
        $this->assertFalse($exposer->isVerifiableAsImageMagick('C:\\Windows\\System32\\convert.exe'));
        $this->assertFalse($exposer->isVerifiableAsImageMagick('c:/windows/system32/CONVERT.EXE'));
    }

    public function testUnrelatedWindowsConvertVariantsAreRejected()
    {
        $exposer = $this->getExposer();

        // Bare "convert" on Windows resolves to the filesystem tool via PATH
        $this->assertTrue($exposer->isUnrelatedWindowsConvert('convert', true));
        $this->assertTrue($exposer->isUnrelatedWindowsConvert('convert.exe', true));
        $this->assertTrue($exposer->isUnrelatedWindowsConvert('CONVERT.EXE', true));

        // System32 and its 32-bit / WOW64 aliases
        $this->assertTrue($exposer->isUnrelatedWindowsConvert('C:\\Windows\\System32\\convert.exe'));
        $this->assertTrue($exposer->isUnrelatedWindowsConvert('c:/windows/system32/CONVERT.EXE'));
        $this->assertTrue($exposer->isUnrelatedWindowsConvert('C:\\Windows\\SysWOW64\\convert.exe', true));
        $this->assertTrue($exposer->isUnrelatedWindowsConvert('C:\\Windows\\Sysnative\\convert.exe', true));

        // Legitimate binaries and non-Windows legacy convert remain allowed
        $this->assertFalse($exposer->isUnrelatedWindowsConvert('C:\\Program Files\\ImageMagick-6.9.13\\convert.exe', true));
        $this->assertFalse($exposer->isUnrelatedWindowsConvert('magick', true));
        $this->assertFalse($exposer->isUnrelatedWindowsConvert('convert', false));
        $this->assertFalse($exposer->isUnrelatedWindowsConvert('/usr/bin/convert', false));
    }

    public function testMagickBinaryNeedsConvertSubCommand()
    {
        // IM7's unified "magick" CLI rejects image settings (eg -strip)
        // placed before the input image: "magick -strip in out" fails with
        // "no images found for operation '-strip'". The legacy "convert"
        // command (IM6, and the IM7 shim) implicitly adds the subcommand.
        $exposer = $this->getExposer();
        $this->assertSame(' convert', $exposer->getConvertSubCommand('magick'));
        $this->assertSame(' convert', $exposer->getConvertSubCommand('/usr/bin/magick'));
        $this->assertSame(' convert', $exposer->getConvertSubCommand('C:\\Program Files\\ImageMagick-7.1.1\\magick.exe'));
        $this->assertSame('', $exposer->getConvertSubCommand('convert'));
        $this->assertSame('', $exposer->getConvertSubCommand('/usr/bin/convert'));
    }

    public function testConverterSourceDoesNotFallBackToBareConvert()
    {
        $source = file_get_contents(realpath(__DIR__ . '/../../../src/Convert/Converters/ImageMagick.php'));
        $this->assertFalse(
            strpos($source, "return 'convert';") !== false,
            "ImageMagick::getPath() must not fall back to a bare, unverified 'convert' (#377)"
        );
        $this->assertTrue(
            strpos($source, "'magick'") !== false,
            "ImageMagick::getPath() must consider the IM7 'magick' command (#377)"
        );
    }

    public function testJpegQualityDetectorTriesMagickIdentify()
    {
        $source = file_get_contents(realpath(__DIR__ . '/../../../src/Convert/Helpers/JpegQualityDetector.php'));
        $this->assertTrue(
            strpos($source, 'magick identify') !== false,
            "JpegQualityDetector must try 'magick identify' (IM7) before bare 'identify' (#377)"
        );
    }
}
