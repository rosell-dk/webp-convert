<?php

namespace WebPConvert\Tests\Convert\Converters;

use WebPConvert\Convert\Converters\Gmagick;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use WebPConvert\Loggers\BufferLogger;

use PHPUnit\Framework\TestCase;

class GmagickTest extends TestCase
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
        ConverterTestHelper::runAllConvertTests($this, 'Gmagick');
    }

    private function skipIfGmagickUnavailable()
    {
        $converter = new Gmagick(self::getImagePath('test.gif'), self::getImagePath('test.gif.webp'));
        try {
            $converter->checkOperationality();
        } catch (\Exception $e) {
            $this->markTestSkipped('Gmagick converter is not operational: ' . $e->getMessage());
        }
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

    public function testConvertStaticGif()
    {
        $this->skipIfGmagickUnavailable();

        $source = self::getImagePath('test.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';

        try {
            Gmagick::convert($source, $destination, ['encoding' => 'lossy']);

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

    public function testAnimatedGifThrowsWhenAnimationLossNotAllowed()
    {
        $this->skipIfGmagickUnavailable();

        $source = self::getImagePath('animated-two-colors.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';

        try {
            Gmagick::convert($source, $destination, ['encoding' => 'lossy']);
            $this->fail('Expected ConversionFailedException was not thrown');
        } catch (ConversionFailedException $e) {
            $this->assertTrue(strpos($e->getMessage(), 'allow-animation-loss') !== false);
            $this->assertTrue(stripos($e->getMessage(), 'animation') !== false);
            $this->assertFalse(file_exists($destination));
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

    public function testAnimatedGifConvertsFirstFrameWhenAnimationLossAllowed()
    {
        $this->skipIfGmagickUnavailable();

        $source = self::getImagePath('animated-two-colors.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $bufferLogger = new BufferLogger();

        try {
            Gmagick::convert(
                $source,
                $destination,
                ['encoding' => 'lossy', 'allow-animation-loss' => true],
                $bufferLogger
            );

            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
            $this->assertSame('RIFF', substr($webp, 0, 4));
            $this->assertSame('WEBP', substr($webp, 8, 4));

            // GraphicsMagick writes a static WebP (first frame only) - no ANIM chunk.
            // (Regression guard: writing the multi-frame image used to produce
            // GIF bytes in the destination instead of a WebP at all)
            $this->assertFalse($this->webpHasChunk($webp, 'ANIM'));

            // The loss of animation must be logged as a warning
            $this->assertTrue(strpos($bufferLogger->getText("\n"), 'allow-animation-loss') !== false);
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

    public function testAnimatedGifWithIdenticalFramesIsAcceptedAsStatic()
    {
        $this->skipIfGmagickUnavailable();

        // animated.gif has two identical frames - a static WebP is visually
        // equivalent, so no allow-animation-loss option is needed
        $source = self::getImagePath('animated.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $bufferLogger = new BufferLogger();

        try {
            Gmagick::convert($source, $destination, ['encoding' => 'lossy'], $bufferLogger);

            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
            $this->assertSame('RIFF', substr($webp, 0, 4));
            $this->assertSame('WEBP', substr($webp, 8, 4));
            $this->assertFalse($this->webpHasChunk($webp, 'ANIM'));
            $this->assertTrue(strpos($bufferLogger->getText("\n"), 'identical') !== false);
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

/*
    public function testSupported()
    {
        if (!extension_loaded('Gmagick')) {
            return;
        }
        if (!class_exists('Gmagick')) {
            return;
        }
        $im = new \Gmagick();
        $this->assertSame([], $im->queryformats());

    }
*/
}
