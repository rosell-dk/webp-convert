<?php

namespace WebPConvert\Tests\Helpers;

use WebPConvert\Helpers\WebpInfo;

use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass WebPConvert\Helpers\WebpInfo
 * @covers WebPConvert\Helpers\WebpInfo
 */
class WebpInfoTest extends TestCase
{
    private static function imageDir()
    {
        return realpath(__DIR__ . '/../images');
    }

    public function testAnimatedWebpIsAnimated()
    {
        $this->assertTrue(WebpInfo::isAnimated(self::imageDir() . '/pre-converted/animated-two-colors.webp'));
    }

    public function testStaticWebpIsNotAnimated()
    {
        $this->assertFalse(WebpInfo::isAnimated(self::imageDir() . '/pre-converted/test.webp'));
    }

    public function testNonWebpIsNotAnimated()
    {
        $this->assertFalse(WebpInfo::isAnimated(self::imageDir() . '/test.jpg'));
    }

    public function testMissingFileIsNotAnimated()
    {
        $this->assertFalse(WebpInfo::isAnimated(self::imageDir() . '/i-dont-exist.webp'));
    }
}
