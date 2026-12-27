<?php

namespace WebPConvert\Tests\Convert\Converters;

use WebPConvert\Convert\Converters\Imagick;
use WebPConvert\Loggers\BufferLogger;
use WebPConvert\Tests\Convert\Exposers\ImagickExposer;

use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass WebPConvert\Convert\Converters\Imagick
 * @covers WebPConvert\Convert\Converters\Imagick
 */
class ImagickTest extends TestCase
{

    public static $imageDir = __DIR__ . '/../../images/';

    public function testConvert()
    {
        ConverterTestHelper::runAllConvertTests($this, 'Imagick');
    }

    /**
     * @coversNothing
     */
    public function testQueryFormats()
    {
        if (!extension_loaded('imagick')) {
            $this->markTestSkipped(
              'The imagick extension is not available.'
            );
            return;
        }
        //if (!class_exists('\\Imagick')) {}

        $im = new \Imagick();

        $this->assertEquals(1, count($im->queryFormats('JPEG')));
        $this->assertGreaterThan(2, count($im->queryFormats('*')));
        $this->assertGreaterThan(2, count($im->queryFormats()));
        $this->assertEquals(count($im->queryFormats('*')), count($im->queryFormats()));
    }

    private function skipIfImagickGifWebpUnavailable()
    {
        if (!extension_loaded('imagick') || !class_exists('\\Imagick')) {
            $this->markTestSkipped('The imagick extension is not available.');
        }
        $im = new \Imagick();
        if (!in_array('WEBP', $im->queryFormats('WEBP')) || !in_array('GIF', $im->queryFormats('GIF'))) {
            $this->markTestSkipped('Imagick was compiled without WebP or GIF support.');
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

    public function testMultiFrameGifSourceClassification()
    {
        $pngSource = self::$imageDir . 'test.png';
        $pngExposer = new ImagickExposer(new Imagick(
            $pngSource,
            $pngSource . '.' . uniqid('', true) . '.webp'
        ));
        $this->assertFalse($pngExposer->isMultiFrameGifSource(1));
        $this->assertFalse($pngExposer->isMultiFrameGifSource(2));

        $gifSource = self::$imageDir . 'animated-two-colors.gif';
        $gifExposer = new ImagickExposer(new Imagick(
            $gifSource,
            $gifSource . '.' . uniqid('', true) . '.webp'
        ));
        $this->assertFalse($gifExposer->isMultiFrameGifSource(1));
        $this->assertTrue($gifExposer->isMultiFrameGifSource(2));
    }

    public function testConvertStaticGif()
    {
        $this->skipIfImagickGifWebpUnavailable();

        $source = self::$imageDir . 'test.gif';
        $destination = $source . '.' . uniqid('', true) . '.webp';

        try {
            Imagick::convert($source, $destination, ['encoding' => 'lossy']);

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

    /**
     * @dataProvider animatedGifEncodingProvider
     */
    public function testConvertAnimatedGifPreservesAnimation($encodingOptions)
    {
        $this->skipIfImagickGifWebpUnavailable();

        $source = self::$imageDir . 'animated-two-colors.gif';
        $destination = $source . '.' . uniqid('', true) . '.webp';

        try {
            Imagick::convert($source, $destination, $encodingOptions);

            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
            $this->assertSame('RIFF', substr($webp, 0, 4));
            $this->assertSame('WEBP', substr($webp, 8, 4));

            // The animation must be preserved in the resulting WebP
            $this->assertTrue($this->webpHasChunk($webp, 'ANIM'), 'Resulting WebP is not animated');

            // The GIF loop count (0 = infinite) must be preserved
            $this->assertSame(0, $this->webpAnimLoopCount($webp));
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

    public function testAnimatedGifWithIdenticalFramesIsAcceptedAsStatic()
    {
        $this->skipIfImagickGifWebpUnavailable();

        // animated.gif has two identical frames - encoders collapse them to a
        // static WebP, which is visually equivalent and must be accepted
        // without the allow-animation-loss option
        $source = self::$imageDir . 'animated.gif';
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $bufferLogger = new BufferLogger();

        try {
            Imagick::convert($source, $destination, ['encoding' => 'lossy'], $bufferLogger);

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

    /**
     * @coversNothing
     */
    public function testThatImagickFunctionsUsedDoesNotThrow()
    {
        if (!extension_loaded('imagick')) {
            $this->markTestSkipped(
              'The imagick extension is not available.'
            );
            return;
        }
        $im = new \Imagick(self::$imageDir . '/test.jpg');
        $im->setImageFormat('JPEG');
        $im->stripImage();
        $im->setImageCompressionQuality(100);
        $imageBlob = $im->getImageBlob();

        $this->addToAssertionCount(1);
    }
}
