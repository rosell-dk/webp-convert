<?php

namespace WebPConvert\Tests\Convert\Converters;

use WebPConvert\Convert\Converters\Vips;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperational\SystemRequirementsNotMetException;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use WebPConvert\Loggers\BufferLogger;
use WebPConvert\Exceptions\InvalidInput\TargetNotFoundException;
use WebPConvert\Tests\Convert\Exposers\VipsExposer;

use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass WebPConvert\Convert\Converters\Vips
 * @covers WebPConvert\Convert\Converters\Vips
 */
class VipsTest extends TestCase
{

    public function getImageFolder()
    {
        return realpath(__DIR__ . '/../../images');
    }

    public function getImagePath($image)
    {
        return $this->getImageFolder() . '/' . $image;
    }

    public function testConvert()
    {
        $options = [];
        ConverterTestHelper::runAllConvertTests($this, 'Vips', $options);

        $options = [
            'smart-subsample' => true,
            'preset' => 'text',
        ];
        ConverterTestHelper::runAllConvertTests($this, 'Vips', $options);
    }


    private function createVips($src, $options = [])
    {
        $source = $this->getImagePath($src);
        $this->assertTrue(file_exists($source), 'source does not exist:' . $source);

        return new Vips($source, $source . '.webp', $options);
    }

    private function createVipsExposer($src, $options = [])
    {
        return new VipsExposer($this->createVips($src, $options));
    }

    private function isVipsOperational()
    {
        try {
            $vips = $this->createVips('test.png');
            $vips->checkOperationality();
            $vips->checkConvertability();
        } catch (\Exception $e) {
            return false;
        }
        return true;
    }

    private function skipIfVipsUnavailable()
    {
        reset_pretending();
        $converter = new Vips($this->getImagePath('test.gif'), $this->getImagePath('test.gif.webp'));
        try {
            $converter->checkOperationality();
        } catch (\Exception $e) {
            $this->markTestSkipped('Vips converter is not operational: ' . $e->getMessage());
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
        $this->skipIfVipsUnavailable();

        $source = $this->getImagePath('test.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';

        try {
            Vips::convert($source, $destination, ['encoding' => 'lossy']);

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
        $this->skipIfVipsUnavailable();

        $source = $this->getImagePath('animated-two-colors.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';

        try {
            Vips::convert($source, $destination, $encodingOptions);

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

    public function testAnimatedGifWithEncodingAutoUsesMixedEncoding()
    {
        $this->skipIfVipsUnavailable();

        // Mixed encoding is only available in libvips >= 8.13. On older builds
        // encoding=auto runs the usual two-pass selection instead
        if (function_exists('vips_version')) {
            $version = vips_version();
            if (is_string($version) && preg_match('#\d+\.\d+(?:\.\d+)?#', $version, $matches)
                && version_compare($matches[0], '8.13', '<')
            ) {
                $this->markTestSkipped('Mixed encoding requires libvips >= 8.13.');
            }
        }

        $source = $this->getImagePath('animated-two-colors.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $bufferLogger = new BufferLogger();

        try {
            // encoding=auto is the default, and so is encoding-auto-mixed:
            // a single mixed conversion must run (no two-pass selection),
            // and the animation must be preserved. kmin/kmax are passed
            // along (available since libvips 8.13, guarded by the skip above)
            Vips::convert(
                $source,
                $destination,
                ['encoding' => 'auto', 'kmin' => 3, 'kmax' => 30],
                $bufferLogger
            );

            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
            $this->assertTrue($this->webpHasChunk($webp, 'ANIM'), 'Resulting WebP is not animated');

            $log = $bufferLogger->getText("\n");
            $this->assertTrue(strpos($log, 'mixed lossy/lossless encoding per frame') !== false);
            $this->assertTrue(strpos($log, 'converting to both lossless and lossy') === false);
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

    public function testAnimatedGifPreservesAnimationWhenAnimationLossAllowed()
    {
        $this->skipIfVipsUnavailable();

        $source = $this->getImagePath('animated-two-colors.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';

        try {
            // allow-animation-loss only accepts loss when preservation is not
            // possible - a capable build must still preserve the animation
            Vips::convert(
                $source,
                $destination,
                ['encoding' => 'lossy', 'allow-animation-loss' => true]
            );

            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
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
        $this->skipIfVipsUnavailable();

        // animated.gif has two identical frames, which encoders collapse to a
        // static WebP. That is visually equivalent to the animation, so it is
        // accepted (with a note, not a warning) without allow-animation-loss
        $source = $this->getImagePath('animated.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $bufferLogger = new BufferLogger();

        try {
            Vips::convert(
                $source,
                $destination,
                ['encoding' => 'lossy'],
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

    public function testCreateParamsForVipsWebPSave1()
    {
        $options = [
            'method' => 3,
            'encoding' => 'lossless',
            'smart-subsample' => true,  // note: deprecated
            'near-lossless' => 90,
            'preset' => 'picture',      // In vips, this has the constant: 1
        ];
        $vipsExposer = $this->createVipsExposer('test.png', $options);

        $vipsParams = $vipsExposer->createParamsForVipsWebPSave();

        // Check some options that are straightforwardly copied

        $this->assertSame($options['method'], $vipsParams['reduction_effort']);
        $this->assertSame(true, $vipsParams['lossless']);
        $this->assertSame($options['smart-subsample'], $vipsParams['smart_subsample']);
        $this->assertSame(1, $vipsParams['preset']);

        // When near-lossless is set, the value should be copied to Q
        $this->assertSame($options['near-lossless'], $vipsParams['Q']);
    }

    public function testCreateParamsForVipsWebPSave2()
    {
        $options = [
            'alpha-quality' => 100,
            'sharp-yuv' => true,
        ];
        $vipsExposer = $this->createVipsExposer('test.png', $options);

        $vipsParams = $vipsExposer->createParamsForVipsWebPSave();

        $this->assertSame($options['sharp-yuv'], isset($vipsParams['smart_subsample']));

        // Some options are only set if they differ from default
        $this->assertFalse(isset($vipsParams['alpha_q']));
    }


    public function testCreateImageResource1()
    {

        $source = $this->getImagePath('non-existing');

        // Next must fail with a TargetNotFoundException
        $this->expectException(TargetNotFoundException::class);

        $vips = new Vips($source, $source . '.webp', []);

        // Exit if vips is not operational
        if (!$this->isVipsOperational()) {
            return;
        }

        /*
        $vipsExposer = new VipsExposer($vips);

        // It must fail because it should not be able to create resource when file does not exist
        $this->expectException(ConversionFailedException::class);

        $vipsExposer->createImageResource();*/
    }

    public function testNotOperational1()
    {
        global $pretend;

        $vips = $this->createVips('test.png');
        reset_pretending();

        // pretend vips_image_new_from_file
        $pretend['functionsNotExisting'] = ['vips_image_new_from_file'];
        $this->expectException(SystemRequirementsNotMetException::class);
        $vips->checkOperationality();
    }

    public function testNotOperational2()
    {
        global $pretend;

        $vips = $this->createVips('test.png');
        reset_pretending();

        // pretend vips_image_new_from_file
        $pretend['extensionsNotExisting'] = ['vips'];
        $this->expectException(SystemRequirementsNotMetException::class);
        $vips->checkOperationality();
    }

    /*
    Commented out because it is no good anymore, after the checkOperationality actually
    itself relies on the function_exists, because it now calls "vips_call" in order to
    detect if webp is supported

    public function testOperational1()
    {
        global $pretend;

        $vips = $this->createVips('test.png');
        reset_pretending();

        // pretend vips_image_new_from_file
        $pretend['functionsExisting'] = ['vips_image_new_from_file', 'vips_call', 'vips_error_buffer'];
        $pretend['extensionsExisting'] = ['vips'];
        $vips->checkOperationality();

        $this->addToAssertionCount(1);
    }
    */

    /**
     * @covers ::webpsave
     */
    public function testUnknownLibvipsVersionDoesNotUseMixedEncoding()
    {
        global $pretend;
        reset_pretending();
        $pretend['functionsNotExisting'] = ['vips_version'];

        try {
            $vips = $this->createVips('animated-two-colors.gif', ['encoding' => 'auto']);
            $this->assertFalse($vips->supportsMixedEncoding());

            $vipsExposer = new VipsExposer($vips);
            $this->assertFalse($vipsExposer->isMixedEncodingActive());

            $params = $vipsExposer->createParamsForVipsWebPSave();
            $this->assertArrayNotHasKey('mixed', $params);
            $this->assertArrayNotHasKey('kmin', $params);
            $this->assertArrayNotHasKey('kmax', $params);
            $this->assertFalse($params['lossless']);
        } finally {
            reset_pretending();
        }
    }

    public function testWebpsave()
    {
        reset_pretending();

        $vips = $this->createVips('test.png', []);
        $vipsExposer = new VipsExposer($vips);

        // Exit if vips is not operational
        if (!$this->isVipsOperational()) {
            $this->markTestSkipped('vips is not operational');
            return;
        }

        $im = $vipsExposer->createImageResource();
        $options = $vipsExposer->createParamsForVipsWebPSave();

        // Create non-existing vips option.
        // - The converter must be able to ignore this without failing
        $options['non-existing-vips-option'] = true;
        $vipsExposer->webpsave($im, $options);
    }

    /**
     * @covers ::createImageResource
     */
    public function testCreateImageResourceWhenFileNotFound()
    {
        //
        reset_pretending();

        $source = $this->getImagePath('i-do-not-exist.jpg');

        $this->assertFalse(file_exists($source));

        $options = [];

        // Next must fail with a TargetNotFoundException
        $this->expectException(TargetNotFoundException::class);

        $vips = new Vips($source, $source . '.webp', $options);

        // Exit if vips is not operational
        /*
        if (!$this->isVipsOperational()) {
            $this->markTestSkipped('vips is not operational');
            return;
        }*/

        /*
        $vipsExposer = new VipsExposer($vips);

        // this should fail!
        try {
            $im = $vipsExposer->createImageResource();
            $this->fail('exception was expected');
        } catch (ConversionFailedException $e) {
            $this->assertRegExp('#not found#', $e->getMessage());
        }*/

    }
/*
    public function testDoActualConvert()
    {

        $options = [
            'alpha-quality' => 100
        ];
        $vipsExposer = $this->createVipsExposer('test.png', $options);

        $vips = $this->createVips('not-existing.png');

        $this->addToAssertionCount(1);
    }*/
}

require_once('pretend.inc');
