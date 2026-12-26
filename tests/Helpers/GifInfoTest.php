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

    public function testAllFramesIdenticalMissingFileThrows()
    {
        $this->expectException(TargetNotFoundException::class);
        GifInfo::allFramesIdentical(self::imageDir() . '/i-dont-exist.gif');
    }
}
