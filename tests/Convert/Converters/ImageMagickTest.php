<?php
/**
 * WebPConvert - Convert JPEG & PNG to WebP with PHP
 *
 * @link https://github.com/rosell-dk/webp-convert
 * @license MIT
 */

namespace WebPConvert\Tests\Convert\Converters;

use WebPConvert\Convert\Converters\ImageMagick;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperationalException;
use WebPConvert\Loggers\BufferLogger;

use PHPUnit\Framework\TestCase;

class ImageMagickTest extends TestCase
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
        ConverterTestHelper::runAllConvertTests($this, 'ImageMagick');
    }

    private static function tryThis($test, $source, $options)
    {
        $bufferLogger = new BufferLogger();

        try {
            ImageMagick::convert($source, $source . '.webp', $options, $bufferLogger);

            $test->addToAssertionCount(1);
        } catch (ConverterNotOperationalException $e) {
            // (SystemRequirementsNotMetException is also a ConverterNotOperationalException,
            // and a ConversionFailedException - so this catch must come first)
            // this is ok.
            return;
        } catch (ConversionFailedException $e) {

            //$bufferLogger->getText()
            throw $e;
        }
    }

    private function skipIfImageMagickUnavailable()
    {
        $converter = new ImageMagick(self::getImagePath('test.gif'), self::getImagePath('test.gif.webp'));
        try {
            $converter->checkOperationality();
        } catch (\Exception $e) {
            $this->markTestSkipped('ImageMagick converter is not operational: ' . $e->getMessage());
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

    private function webpAnimLoopCount($webp)
    {
        $pos = strpos($webp, 'ANIM');
        if ($pos === false) {
            return null;
        }
        // ANIM chunk data: background color (4 bytes), then loop count (uint16 LE)
        $loop = unpack('v', substr($webp, $pos + 12, 2));
        return $loop[1];
    }

    public function testConvertStaticGif()
    {
        $this->skipIfImageMagickUnavailable();

        $source = self::getImagePath('test.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $bufferLogger = new BufferLogger();

        try {
            ImageMagick::convert($source, $destination, ['encoding' => 'lossy'], $bufferLogger);

            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
            $this->assertSame('RIFF', substr($webp, 0, 4));
            $this->assertSame('WEBP', substr($webp, 8, 4));
            $this->assertFalse($this->webpHasChunk($webp, 'ANIM'));
            $this->assertFalse(strpos($bufferLogger->getText("\n"), '-coalesce'));
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

    /**
     * @dataProvider animatedGifEncodingProvider
     */
    public function testConvertAnimatedGifPreservesAnimation($encodingOptions)
    {
        $this->skipIfImageMagickUnavailable();

        $source = self::getImagePath('animated-two-colors.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $bufferLogger = new BufferLogger();

        try {
            ImageMagick::convert($source, $destination, $encodingOptions, $bufferLogger);

            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
            $this->assertSame('RIFF', substr($webp, 0, 4));
            $this->assertSame('WEBP', substr($webp, 8, 4));

            // The animation must be preserved in the resulting WebP
            $this->assertTrue($this->webpHasChunk($webp, 'ANIM'), 'Resulting WebP is not animated');

            // The GIF loop count (0 = infinite) must be preserved
            $this->assertSame(0, $this->webpAnimLoopCount($webp));

            // The GIF frames must be composited before writing the animated WebP
            $this->assertTrue(strpos($bufferLogger->getText("\n"), '-coalesce') !== false);
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

    public function testAnimatedGifWithIdenticalFramesIsAcceptedAsStatic()
    {
        $this->skipIfImageMagickUnavailable();

        // animated.gif has two identical frames - encoders collapse them to a
        // static WebP, which is visually equivalent and must be accepted
        // without the allow-animation-loss option
        $source = self::getImagePath('animated.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $bufferLogger = new BufferLogger();

        try {
            ImageMagick::convert($source, $destination, ['encoding' => 'lossy'], $bufferLogger);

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

    public function animatedGifEncodingProvider()
    {
        return [
            'lossy' => [['encoding' => 'lossy']],
            'lossless' => [['encoding' => 'lossless']],
            'auto' => [['encoding' => 'auto']],
        ];
    }

    public function testWithNice() {
        $source = self::getImagePath('test.png');
        $options = [
            'use-nice' => true,
            'encoding' => 'lossless',
        ];
        self::tryThis($this, $source, $options);
    }

}
