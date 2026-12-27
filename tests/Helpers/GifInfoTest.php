<?php

namespace WebPConvert\Tests\Helpers;

use WebPConvert\Helpers\GifInfo;
use WebPConvert\Exceptions\InvalidInputException;
use WebPConvert\Exceptions\InvalidInput\TargetNotFoundException;

use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass WebPConvert\Helpers\GifInfo
 * @covers WebPConvert\Helpers\GifInfo
 */
class GifInfoTest extends TestCase
{
    private static function imageDir()
    {
        return realpath(__DIR__ . '/../images');
    }

    private static function minimalGif()
    {
        // GIF89a header + 1x1 logical screen descriptor, no global color table
        return 'GIF89a' . "\x01\x00\x01\x00\x00\x00\x00";
    }

    private static function netscapeApplicationExtension($subBlocks)
    {
        return "\x21\xFF\x0BNETSCAPE2.0" . $subBlocks;
    }

    private static function createTempGif($bytes)
    {
        $file = tempnam(sys_get_temp_dir(), 'wpc-gif');
        file_put_contents($file, $bytes);
        return $file;
    }

    public function testStaticGifIsNotAnimated()
    {
        $this->assertFalse(GifInfo::isAnimated(self::imageDir() . '/test.gif'));
    }

    public function testAnimatedGifIsAnimated()
    {
        $this->assertTrue(GifInfo::isAnimated(self::imageDir() . '/animated.gif'));
    }

    public function testNetscapeLoopExtensionDoesNotMakeAGifAnimated()
    {
        $this->assertFalse(
            GifInfo::isAnimated(self::imageDir() . '/static-with-netscape-extension.gif')
        );
    }

    public function testAnimatedGifWithoutNetscapeLoopExtensionIsStillAnimated()
    {
        $this->assertTrue(
            GifInfo::isAnimated(self::imageDir() . '/animated-without-netscape-extension.gif')
        );
    }

    public function testNonGifIsNotAnimated()
    {
        $this->assertFalse(GifInfo::isAnimated(self::imageDir() . '/test.jpg'));
    }

    public function testMissingFileThrows()
    {
        $this->expectException(TargetNotFoundException::class);
        GifInfo::isAnimated(self::imageDir() . '/i-dont-exist.gif');
    }

    public function testTruncatedGifThrows()
    {
        $file = tempnam(sys_get_temp_dir(), 'wpc-gif');
        file_put_contents($file, 'GIF89a' . "\x01\x00\x01\x00\x80\x00\x00" . "\x00\x00\x00\xff\xff\xff");

        try {
            $this->expectException(InvalidInputException::class);
            GifInfo::isAnimated($file);
        } finally {
            @unlink($file);
        }
    }

    public function testUnknownBlockIntroducerThrows()
    {
        $file = tempnam(sys_get_temp_dir(), 'wpc-gif');
        file_put_contents(
            $file,
            'GIF89a' . "\x01\x00\x01\x00\x80\x00\x00" . "\x00\x00\x00\xff\xff\xff" . "\x99"
        );

        try {
            $this->expectException(InvalidInputException::class);
            GifInfo::isAnimated($file);
        } finally {
            @unlink($file);
        }
    }

    public function testGetLoopCountReturnsZeroForInfiniteLoop()
    {
        $this->assertSame(0, GifInfo::getLoopCount(self::imageDir() . '/animated.gif'));
        $this->assertSame(0, GifInfo::getLoopCount(self::imageDir() . '/animated-two-colors.gif'));
    }

    public function testGetLoopCountReturnsNullWhenNoNetscapeExtension()
    {
        $this->assertNull(GifInfo::getLoopCount(self::imageDir() . '/animated-without-netscape-extension.gif'));
        $this->assertNull(GifInfo::getLoopCount(self::imageDir() . '/test.gif'));
    }

    public function testGetLoopCountReadsLoopExtensionOnStaticGif()
    {
        $this->assertSame(0, GifInfo::getLoopCount(self::imageDir() . '/static-with-netscape-extension.gif'));
    }

    public function testGetLoopCountReturnsNullForNonGif()
    {
        $this->assertNull(GifInfo::getLoopCount(self::imageDir() . '/test.jpg'));
    }

    public function testGetLoopCountMissingFileThrows()
    {
        $this->expectException(TargetNotFoundException::class);
        GifInfo::getLoopCount(self::imageDir() . '/i-dont-exist.gif');
    }

    public function testGetLoopCountReturnsNullWhenNetscapeLoopSubBlockIsEmpty()
    {
        $file = self::createTempGif(
            self::minimalGif()
            . self::netscapeApplicationExtension("\x00")
            . "\x3B"
        );

        try {
            $this->assertNull(GifInfo::getLoopCount($file));
        } finally {
            @unlink($file);
        }
    }

    public function testGetLoopCountReturnsNullWhenNetscapeLoopSubBlockHasWrongSize()
    {
        $file = self::createTempGif(
            self::minimalGif()
            . self::netscapeApplicationExtension("\x02\x01\x02\x00")
            . "\x3B"
        );

        try {
            $this->assertNull(GifInfo::getLoopCount($file));
        } finally {
            @unlink($file);
        }
    }

    public function testGetLoopCountReturnsNullWhenNetscapeLoopMarkerIsNotOne()
    {
        $file = self::createTempGif(
            self::minimalGif()
            . self::netscapeApplicationExtension("\x03\x02\x05\x00\x00")
            . "\x3B"
        );

        try {
            $this->assertNull(GifInfo::getLoopCount($file));
        } finally {
            @unlink($file);
        }
    }

    public function testGetLoopCountReadsFiniteLoopCount()
    {
        $file = self::createTempGif(
            self::minimalGif()
            . self::netscapeApplicationExtension("\x03\x01\x2C\x01\x00")
            . "\x3B"
        );

        try {
            $this->assertSame(300, GifInfo::getLoopCount($file));
        } finally {
            @unlink($file);
        }
    }

    public function testGetLoopCountSkipsOtherApplicationExtensions()
    {
        $file = self::createTempGif(
            self::minimalGif()
            . "\x21\xFF\x0BXMP DataXMP\x04ABCD\x00"
            . self::netscapeApplicationExtension("\x03\x01\x05\x00\x00")
            . "\x3B"
        );

        try {
            $this->assertSame(5, GifInfo::getLoopCount($file));
        } finally {
            @unlink($file);
        }
    }

    public function testGetLoopCountSkipsEmptyApplicationExtension()
    {
        $file = self::createTempGif(self::minimalGif() . "\x21\xFF\x00\x3B");

        try {
            $this->assertNull(GifInfo::getLoopCount($file));
        } finally {
            @unlink($file);
        }
    }

    public function testGetLoopCountThrowsForTruncatedGif()
    {
        $file = self::createTempGif(self::minimalGif());

        try {
            $this->expectException(InvalidInputException::class);
            GifInfo::getLoopCount($file);
        } finally {
            @unlink($file);
        }
    }

    public function testGetLoopCountThrowsForUnknownBlockIntroducer()
    {
        $file = self::createTempGif(self::minimalGif() . "\x99");

        try {
            $this->expectException(InvalidInputException::class);
            GifInfo::getLoopCount($file);
        } finally {
            @unlink($file);
        }
    }

    public function testAllFramesIdenticalReturnsTrueForIdenticalFrames()
    {
        $this->assertTrue(GifInfo::allFramesIdentical(self::imageDir() . '/animated.gif'));
        $this->assertTrue(
            GifInfo::allFramesIdentical(self::imageDir() . '/animated-without-netscape-extension.gif')
        );
    }

    public function testAllFramesIdenticalIgnoresFrameDelays()
    {
        $this->assertTrue(
            GifInfo::allFramesIdentical(self::imageDir() . '/animated-identical-frames-different-delays.gif')
        );
    }

    public function testAllFramesIdenticalReturnsFalseForDistinctFrames()
    {
        $this->assertFalse(GifInfo::allFramesIdentical(self::imageDir() . '/animated-two-colors.gif'));
    }

    public function testAllFramesIdenticalReturnsFalseForSingleFrame()
    {
        $this->assertFalse(GifInfo::allFramesIdentical(self::imageDir() . '/test.gif'));
        $this->assertFalse(
            GifInfo::allFramesIdentical(self::imageDir() . '/static-with-netscape-extension.gif')
        );
    }

    public function testAllFramesIdenticalReturnsFalseWhenDisposalIsNotNoneOrUnspecified()
    {
        // Identical frame blocks, but with disposal method "restore to background":
        // the composited frames can differ, so identity cannot be proven
        $this->assertFalse(
            GifInfo::allFramesIdentical(self::imageDir() . '/animated-identical-frames-dispose-background.gif')
        );
    }

    public function testAllFramesIdenticalReturnsFalseForNonGif()
    {
        $this->assertFalse(GifInfo::allFramesIdentical(self::imageDir() . '/test.jpg'));
    }

    public function testAllFramesIdenticalThrowsForTruncatedGif()
    {
        $file = self::createTempGif(self::minimalGif());

        try {
            $this->expectException(InvalidInputException::class);
            GifInfo::allFramesIdentical($file);
        } finally {
            @unlink($file);
        }
    }

    public function testAllFramesIdenticalThrowsForUnknownBlockIntroducer()
    {
        $file = self::createTempGif(self::minimalGif() . "\x99");

        try {
            $this->expectException(InvalidInputException::class);
            GifInfo::allFramesIdentical($file);
        } finally {
            @unlink($file);
        }
    }

    public function testAllFramesIdenticalMissingFileThrows()
    {
        $this->expectException(TargetNotFoundException::class);
        GifInfo::allFramesIdentical(self::imageDir() . '/i-dont-exist.gif');
    }
}
