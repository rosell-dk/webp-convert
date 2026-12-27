<?php
/**
 * WebPConvert - Convert JPEG & PNG to WebP with PHP
 *
 * @link https://github.com/rosell-dk/webp-convert
 * @license MIT
 */

namespace WebPConvert\Tests\Convert\Converters;

use WebPConvert\Convert\Converters\GraphicsMagick;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperationalException;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use WebPConvert\Loggers\BufferLogger;

use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass WebPConvert\Convert\Converters\GraphicsMagick
 * @covers WebPConvert\Convert\Converters\GraphicsMagick
 */
class GraphicsMagickTest extends TestCase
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
        ConverterTestHelper::runAllConvertTests($this, 'GraphicsMagick');
    }

    /**
     * Try converting.
     * It is ok if converter is not operational.
     * It is not ok if converter thinks it is operational, but fails
     *
     * @return $ok
     * @throws ConversionFailedException if convert throws it
     */
    private static function tryThis($test, $source, $options)
    {
        $bufferLogger = new BufferLogger();

        try {
            GraphicsMagick::convert($source, $source . '.webp', $options, $bufferLogger);
        } catch (ConverterNotOperationalException $e) {
            // (SystemRequirementsNotMetException is also a ConverterNotOperationalException,
            // and a ConversionFailedException - so this catch must come first)
            // this is ok.
            return true;
        } catch (ConversionFailedException $e) {

            //$bufferLogger->getText()
            throw $e;
        }
        return true;
    }

    private function skipIfGraphicsMagickUnavailable()
    {
        $converter = new GraphicsMagick(self::getImagePath('test.gif'), self::getImagePath('test.gif.webp'));
        try {
            $converter->checkOperationality();
        } catch (\Exception $e) {
            $this->markTestSkipped('GraphicsMagick converter is not operational: ' . $e->getMessage());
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
        $this->skipIfGraphicsMagickUnavailable();

        $source = self::getImagePath('test.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';

        try {
            GraphicsMagick::convert($source, $destination, ['encoding' => 'lossy']);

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
        $this->skipIfGraphicsMagickUnavailable();

        $source = self::getImagePath('animated-two-colors.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';

        try {
            GraphicsMagick::convert($source, $destination, ['encoding' => 'lossy']);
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
        $this->skipIfGraphicsMagickUnavailable();

        $source = self::getImagePath('animated-two-colors.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $bufferLogger = new BufferLogger();

        try {
            GraphicsMagick::convert(
                $source,
                $destination,
                ['encoding' => 'lossy', 'allow-animation-loss' => true],
                $bufferLogger
            );

            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
            $this->assertSame('RIFF', substr($webp, 0, 4));
            $this->assertSame('WEBP', substr($webp, 8, 4));

            // GraphicsMagick writes a static WebP (first frame only) - no ANIM chunk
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
        $this->skipIfGraphicsMagickUnavailable();

        // animated.gif has two identical frames - a static WebP is visually
        // equivalent, so no allow-animation-loss option is needed
        $source = self::getImagePath('animated.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $bufferLogger = new BufferLogger();

        try {
            GraphicsMagick::convert($source, $destination, ['encoding' => 'lossy'], $bufferLogger);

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

    public function testWithNice() {
        $this->skipIfGraphicsMagickUnavailable();

        $source = self::getImagePath('test.png');
        $options = [
            'use-nice' => true,
            'lossless' => true,
        ];
        $this->assertTrue(self::tryThis($this, $source, $options));
    }

}
