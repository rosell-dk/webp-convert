<?php
/**
 * WebPConvert - Convert JPEG & PNG to WebP with PHP
 *
 * @link https://github.com/rosell-dk/webp-convert
 * @license MIT
 */

namespace WebPConvert\Tests\Convert\Converters;

use WebPConvert\Convert\Converters\FFMpeg;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperationalException;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use WebPConvert\Loggers\BufferLogger;

use PHPUnit\Framework\TestCase;

class FFMpegTest extends TestCase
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
        ConverterTestHelper::runAllConvertTests($this, 'FFMpeg');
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
            FFMpeg::convert($source, $source . '.webp', $options, $bufferLogger);
        } catch (ConverterNotOperationalException $e) {
            // (SystemRequirementsNotMetException is also a ConverterNotOperationalException,
            // and a ConversionFailedException - so this catch must come first)
            // this is ok.
            return true;
        } catch (ConversionFailedException $e) {
            // this is not ok

            //$bufferLogger->getText()
            throw $e;
        }
        return true;
    }

    private function skipIfFFMpegUnavailable()
    {
        $converter = new FFMpeg(self::getImagePath('test.gif'), self::getImagePath('test.gif.webp'));
        try {
            $converter->checkOperationality();
        } catch (\Exception $e) {
            $this->markTestSkipped('FFMpeg converter is not operational: ' . $e->getMessage());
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

    private function executingCommand($bufferLogger)
    {
        foreach (explode("\n", $bufferLogger->getText("\n")) as $line) {
            if (strpos($line, 'Executing command:') === 0) {
                return $line;
            }
        }
        return '';
    }

    public function testConvertStaticGif()
    {
        $this->skipIfFFMpegUnavailable();

        $source = self::getImagePath('test.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $bufferLogger = new BufferLogger();

        try {
            FFMpeg::convert($source, $destination, ['encoding' => 'lossy'], $bufferLogger);

            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
            $this->assertSame('RIFF', substr($webp, 0, 4));
            $this->assertSame('WEBP', substr($webp, 8, 4));
            $this->assertFalse($this->webpHasChunk($webp, 'ANIM'));
            $this->assertFalse(strpos($this->executingCommand($bufferLogger), 'libwebp_anim'));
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
        $this->skipIfFFMpegUnavailable();

        $source = self::getImagePath('animated-two-colors.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $bufferLogger = new BufferLogger();

        try {
            FFMpeg::convert($source, $destination, $encodingOptions, $bufferLogger);

            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
            $this->assertSame('RIFF', substr($webp, 0, 4));
            $this->assertSame('WEBP', substr($webp, 8, 4));

            // The animation must be preserved in the resulting WebP
            $this->assertTrue($this->webpHasChunk($webp, 'ANIM'), 'Resulting WebP is not animated');

            // The GIF loop count (0 = infinite) must be preserved
            $this->assertSame(0, $this->webpAnimLoopCount($webp));

            // The anim encoder must be requested explicitly for animated GIFs
            $this->assertTrue(strpos($this->executingCommand($bufferLogger), '-c:v libwebp_anim') !== false);
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

    public function testAnimatedGifWithIdenticalFramesIsAcceptedAsStatic()
    {
        $this->skipIfFFMpegUnavailable();

        // animated.gif has two identical frames - encoders collapse them to a
        // static WebP, which is visually equivalent and must be accepted
        // without the allow-animation-loss option
        $source = self::getImagePath('animated.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $bufferLogger = new BufferLogger();

        try {
            FFMpeg::convert($source, $destination, ['encoding' => 'lossy'], $bufferLogger);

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
        $this->assertTrue(self::tryThis($this, $source, $options));
    }

}
