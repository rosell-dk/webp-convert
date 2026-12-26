<?php

/**
 * WebPConvert - Convert JPEG & PNG to WebP with PHP
 *
 * @link https://github.com/rosell-dk/webp-convert
 * @license MIT
 */

namespace WebPConvert\Tests\Convert\Converters;

use WebPConvert\Convert\Converters\Ewww;
use PHPUnit\Framework\TestCase;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperational\InvalidApiKeyException;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use WebPConvert\Loggers\BufferLogger;
use WebPConvert\Tests\Convert\TestConverters\ExtendedConverters\EwwwExtended;

class EwwwTest extends TestCase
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
        ConverterTestHelper::runAllConvertTests($this, 'Ewww', [
            //'api-key' => ''
        ]);
    }

    public function testConvertInvalidKeyLessThan20()
    {
        $this->expectException(InvalidApiKeyException::class);

        $source = self::getImagePath('test.png');
        Ewww::convert($source, $source . '.webp', [
            'api-key' => 'wrong-key!'
        ]);
    }

    public function testConvertInvalidKeyLess32()
    {
        $this->expectException(InvalidApiKeyException::class);

        $wrongKeyRightLength = 'invalid-key-but-hasright-length';

        $source = self::getImagePath('test.png');
        Ewww::convert($source, $source . '.webp', [
            'api-key' => $wrongKeyRightLength
        ]);
    }

    public function testConvertInvalidKeyDuringConversion()
    {
        $this->expectException(InvalidApiKeyException::class);

        $wrongKeyRightLength = 'invalid-key-but-hasright-length';

        $source = self::getImagePath('test.png');

        $ee = EwwwExtended::createInstance($source, $source . '.webp', [
            'api-key' => $wrongKeyRightLength
        ]);

        $ee->callDoActualConvert();
    }


    private function skipIfEwwwUnavailable()
    {
        if (empty(getenv('WEBPCONVERT_EWWW_API_KEY')) && !defined('WEBPCONVERT_EWWW_API_KEY')) {
            $this->markTestSkipped('No EWWW api key available (WEBPCONVERT_EWWW_API_KEY)');
        }
        $converter = new Ewww(self::getImagePath('test.gif'), self::getImagePath('test.gif.webp'));
        try {
            $converter->checkOperationality();
        } catch (\Exception $e) {
            $this->markTestSkipped('Ewww converter is not operational: ' . $e->getMessage());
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
        $this->skipIfEwwwUnavailable();

        $source = self::getImagePath('test.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';

        try {
            Ewww::convert($source, $destination, ['encoding' => 'lossy']);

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

    public function testConvertAnimatedGifPreservesAnimation()
    {
        $this->skipIfEwwwUnavailable();

        $source = self::getImagePath('animated-two-colors.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';

        try {
            Ewww::convert($source, $destination, ['encoding' => 'lossy']);

            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
            $this->assertSame('RIFF', substr($webp, 0, 4));
            $this->assertSame('WEBP', substr($webp, 8, 4));

            // The EWWW service preserves the animation (and loop count)
            $this->assertTrue($this->webpHasChunk($webp, 'ANIM'), 'Resulting WebP is not animated');
            $this->assertSame(0, $this->webpAnimLoopCount($webp));
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

    public function testAnimatedGifWithIdenticalFramesIsAcceptedAsStatic()
    {
        $this->skipIfEwwwUnavailable();

        // animated.gif has two identical frames, which encoders collapse to a
        // static WebP. That is visually equivalent to the animation, so it is
        // accepted (with a note, not a warning) without allow-animation-loss
        $source = self::getImagePath('animated.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $bufferLogger = new BufferLogger();

        try {
            Ewww::convert($source, $destination, ['encoding' => 'lossy'], $bufferLogger);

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

    public function testAnimatedGifWithIdenticalFramesConvertsStaticWhenAnimationLossAllowed()
    {
        $this->skipIfEwwwUnavailable();

        $source = self::getImagePath('animated.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $bufferLogger = new BufferLogger();

        try {
            Ewww::convert(
                $source,
                $destination,
                ['encoding' => 'lossy', 'allow-animation-loss' => true],
                $bufferLogger
            );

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

    public function testIsValidKey()
    {
        $invalidKey = 'notvalidno';
        $this->assertFalse(Ewww::isValidKey($invalidKey));

        $demoKey = 'abc123';
        $this->assertTrue(Ewww::isValidKey($demoKey));


        //InvalidApiKeyException
    }

    public function testIsWorkingKey()
    {
        $invalidKey = 'notvalidno';
        $this->assertFalse(Ewww::isWorkingKey($invalidKey));

        if (!empty(getenv('WEBPCONVERT_EWWW_API_KEY'))) {
            $realWorkingKey = getenv('WEBPCONVERT_EWWW_API_KEY');
            $this->assertTrue(Ewww::isWorkingKey($realWorkingKey));
        }
    }
}
