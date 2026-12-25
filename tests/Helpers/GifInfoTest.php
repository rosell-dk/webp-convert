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
}
