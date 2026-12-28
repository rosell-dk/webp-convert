<?php

namespace WebPConvert\Tests\Helpers;

use WebPConvert\Helpers\PngInfo;
use WebPConvert\Exceptions\InvalidInputException;
use WebPConvert\Exceptions\InvalidInput\TargetNotFoundException;

use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass WebPConvert\Helpers\PngInfo
 * @covers WebPConvert\Helpers\PngInfo
 */
class PngInfoTest extends TestCase
{
    private static function imageDir()
    {
        return realpath(__DIR__ . '/../images');
    }

    private static function pngChunk($type, $data)
    {
        return pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data) & 0xffffffff);
    }

    private static function minimalPng($extraChunks = '')
    {
        // signature + 1x1 IHDR (8-bit RGB)
        $ihdr = pack('NNCCCCC', 1, 1, 8, 2, 0, 0, 0);
        return "\x89PNG\r\n\x1a\n" . self::pngChunk('IHDR', $ihdr) . $extraChunks;
    }

    private static function acTl($numFrames, $numPlays)
    {
        return self::pngChunk('acTL', pack('NN', $numFrames, $numPlays));
    }

    private static function createTempPng($bytes)
    {
        $file = tempnam(sys_get_temp_dir(), 'wpc-png');
        file_put_contents($file, $bytes);
        return $file;
    }

    public function testStaticPngIsNotAnimated()
    {
        $this->assertFalse(PngInfo::isAnimated(self::imageDir() . '/test.png'));
    }

    public function testAnimatedPngIsAnimated()
    {
        $this->assertTrue(PngInfo::isAnimated(self::imageDir() . '/animated-two-colors.png'));
        $this->assertTrue(PngInfo::isAnimated(self::imageDir() . '/animated-identical.png'));
    }

    public function testSingleFrameAcTlIsNotAnimated()
    {
        $file = self::createTempPng(self::minimalPng(self::acTl(1, 0)) . self::pngChunk('IEND', ''));
        try {
            $this->assertFalse(PngInfo::isAnimated($file));
        } finally {
            @unlink($file);
        }
    }

    public function testAcTlAfterIdatIsNotAnimated()
    {
        // acTL must appear before IDAT to be valid APNG; a late acTL is ignored
        $file = self::createTempPng(
            self::minimalPng(self::pngChunk('IDAT', "\x78\x9c\x63\x00\x00\x00\x02\x00\x01"))
            . self::acTl(2, 0) . self::pngChunk('IEND', '')
        );
        try {
            $this->assertFalse(PngInfo::isAnimated($file));
        } finally {
            @unlink($file);
        }
    }

    public function testNonPngIsNotAnimated()
    {
        $this->assertFalse(PngInfo::isAnimated(self::imageDir() . '/test.jpg'));
        $this->assertFalse(PngInfo::isAnimated(self::imageDir() . '/animated.gif'));
    }

    public function testMissingFileThrows()
    {
        $this->expectException(TargetNotFoundException::class);
        PngInfo::isAnimated(self::imageDir() . '/i-dont-exist.png');
    }

    public function testTruncatedPngThrows()
    {
        $file = self::createTempPng("\x89PNG\r\n\x1a\n" . "\x00\x00\x00");
        try {
            $this->expectException(InvalidInputException::class);
            PngInfo::isAnimated($file);
        } finally {
            @unlink($file);
        }
    }

    public function testBadChunkCrcThrows()
    {
        $chunk = self::pngChunk('tEXt', 'abcd');
        $chunk[strlen($chunk) - 1] = "\x00";
        $chunk[strlen($chunk) - 2] = "\x00";
        $chunk[strlen($chunk) - 3] = "\x00";
        $chunk[strlen($chunk) - 4] = "\x00";
        $file = self::createTempPng(self::minimalPng($chunk) . self::pngChunk('IEND', ''));
        try {
            $this->expectException(InvalidInputException::class);
            PngInfo::isAnimated($file);
        } finally {
            @unlink($file);
        }
    }

    public function testGetLoopCount()
    {
        $this->assertSame(0, PngInfo::getLoopCount(self::imageDir() . '/animated-two-colors.png'));

        $file = self::createTempPng(self::minimalPng(self::acTl(3, 5)) . self::pngChunk('IEND', ''));
        try {
            $this->assertSame(5, PngInfo::getLoopCount($file));
        } finally {
            @unlink($file);
        }
    }

    public function testGetLoopCountReturnsNullForStaticPngAndNonPng()
    {
        $this->assertNull(PngInfo::getLoopCount(self::imageDir() . '/test.png'));
        $this->assertNull(PngInfo::getLoopCount(self::imageDir() . '/test.jpg'));
    }

    public function testGetLoopCountMissingFileThrows()
    {
        $this->expectException(TargetNotFoundException::class);
        PngInfo::getLoopCount(self::imageDir() . '/i-dont-exist.png');
    }

    public function testGetLoopCountThrowsForTruncatedPng()
    {
        $file = self::createTempPng("\x89PNG\r\n\x1a\n" . "\x00\x00\x00");
        try {
            $this->expectException(InvalidInputException::class);
            PngInfo::getLoopCount($file);
        } finally {
            @unlink($file);
        }
    }

    public function testAllFramesIdenticalReturnsTrueForIdenticalFrames()
    {
        $this->assertTrue(PngInfo::allFramesIdentical(self::imageDir() . '/animated-identical.png'));
    }

    public function testAllFramesIdenticalReturnsFalseForDistinctFrames()
    {
        $this->assertFalse(PngInfo::allFramesIdentical(self::imageDir() . '/animated-two-colors.png'));
    }

    public function testAllFramesIdenticalReturnsFalseForSingleFrame()
    {
        $this->assertFalse(PngInfo::allFramesIdentical(self::imageDir() . '/test.png'));
    }

    public function testAllFramesIdenticalReturnsFalseForNonPng()
    {
        $this->assertFalse(PngInfo::allFramesIdentical(self::imageDir() . '/test.jpg'));
        $this->assertFalse(PngInfo::allFramesIdentical(self::imageDir() . '/animated.gif'));
    }

    public function testAllFramesIdenticalIgnoresDelays()
    {
        // Same frame data, different delay in second fcTL
        $fctl = function ($seq, $delayNum) {
            return self::pngChunk('fcTL', pack('N', $seq) . pack('NNNN', 1, 1, 0, 0)
                . pack('nn', $delayNum, 10) . "\x00\x00");
        };
        $data = gzcompress("\x00\xff\x00\x00");
        $bytes = self::minimalPng(self::acTl(2, 0))
            . $fctl(0, 1)
            . self::pngChunk('IDAT', $data)
            . $fctl(2, 9)
            . self::pngChunk('fdAT', pack('N', 3) . $data)
            . self::pngChunk('IEND', '');
        $file = self::createTempPng($bytes);
        try {
            $this->assertTrue(PngInfo::allFramesIdentical($file));
        } finally {
            @unlink($file);
        }
    }

    public function testAllFramesIdenticalReturnsFalseWhenDisposeOpDiffers()
    {
        $fctl = function ($seq, $dispose) {
            return self::pngChunk('fcTL', pack('N', $seq) . pack('NNNN', 1, 1, 0, 0)
                . pack('nn', 1, 10) . chr(0) . chr($dispose));
        };
        $data = gzcompress("\x00\xff\x00\x00");
        $bytes = self::minimalPng(self::acTl(2, 0))
            . $fctl(0, 0)
            . self::pngChunk('IDAT', $data)
            . $fctl(2, 1)
            . self::pngChunk('fdAT', pack('N', 3) . $data)
            . self::pngChunk('IEND', '');
        $file = self::createTempPng($bytes);
        try {
            $this->assertFalse(PngInfo::allFramesIdentical($file));
        } finally {
            @unlink($file);
        }
    }

    public function testAllFramesIdenticalThrowsForTruncatedPng()
    {
        $file = self::createTempPng("\x89PNG\r\n\x1a\n" . "\x00\x00\x00");
        try {
            $this->expectException(InvalidInputException::class);
            PngInfo::allFramesIdentical($file);
        } finally {
            @unlink($file);
        }
    }

    public function testAllFramesIdenticalMissingFileThrows()
    {
        $this->expectException(TargetNotFoundException::class);
        PngInfo::allFramesIdentical(self::imageDir() . '/i-dont-exist.png');
    }
}
