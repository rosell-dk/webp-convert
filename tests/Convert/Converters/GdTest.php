<?php
namespace WebPConvert\Tests\Convert\Converters;


use WebPConvert\Tests\Convert\Exposers\GdExposer;
use WebPConvert\Convert\Converters\Gd;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperational\SystemRequirementsNotMetException;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use WebPConvert\Loggers\BufferLogger;
use WebPConvert\WebPConvert;

use WebPConvert\Tests\CompatibleTestCase;

class GdTest extends CompatibleTestCase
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
        ConverterTestHelper::runAllConvertTests($this, 'Gd');
    }

    private function createGd($src)
    {
        $source = self::getImagePath($src);
        $this->assertTrue(file_exists($source), 'source does not exist:' . $source);

        return new Gd($source, $source . '.webp');
    }

    private function createGdExposer($src)
    {
        $gd = $this->createGd($src);
        return new GdExposer($gd);
    }

    private static function resetPretending()
    {
        reset_pretending();
    }

    public function testSupportsLossless()
    {
        $gd = $this->createGd('test.png');
        $expected = function_exists('imagewebp') && defined('IMG_WEBP_LOSSLESS');

        $this->assertSame($expected, $gd->supportsLossless());
    }

    public function testDoesNotWarnForBundledGdVersionStringOnPhp7OrLater()
    {
        if (PHP_VERSION_ID < 70000 || !extension_loaded('gd') || !function_exists('imagewebp') ||
            !function_exists('imagecreatefrompng')) {
            $this->markTestSkipped('This test requires PHP 7+ with GD and WebP support.');
        }

        $gdVersion = gd_info()['GD Version'];
        if (strpos($gdVersion, 'bundled') !== 0) {
            $this->markTestSkipped('This test requires PHP 7+ with a bundled GD version label.');
        }

        $source = self::getImagePath('test.png');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $logger = new BufferLogger();

        try {
            Gd::convert($source, $destination, ['encoding' => 'lossy'], $logger);
            $this->assertSame(false, strpos($logger->getText("\n"), 'BEWARE:'));
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

    public function testLosslessEncodingProducesLosslessWebP()
    {
        if (!extension_loaded('gd') || !function_exists('imagewebp') ||
            !function_exists('imagecreatefrompng') || !defined('IMG_WEBP_LOSSLESS')) {
            $this->markTestSkipped('GD lossless WebP encoding is not supported.');
        }

        $source = self::getImagePath('test.png');
        $destination = $source . '.' . uniqid('', true) . '.webp';

        try {
            Gd::convert($source, $destination, ['encoding' => 'lossless']);

            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
            $this->assertTrue($this->webpHasChunk($webp, 'VP8L'));
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

    public function testAutoEncodingProducesUsableWebP()
    {
        if (!extension_loaded('gd') || !function_exists('imagewebp') ||
            !function_exists('imagecreatefrompng') || !defined('IMG_WEBP_LOSSLESS')) {
            $this->markTestSkipped('GD lossless WebP encoding is not supported.');
        }

        $source = self::getImagePath('test.png');
        $destination = $source . '.' . uniqid('', true) . '.webp';

        try {
            Gd::convert($source, $destination, ['encoding' => 'auto']);

            $this->assertTrue(file_exists($destination));
            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
            $this->assertSame('RIFF', substr($webp, 0, 4));
            $this->assertSame('WEBP', substr($webp, 8, 4));
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

    public function testAutoEncodingFallsBackToLossyWhenLosslessNotSupported()
    {
        if (!extension_loaded('gd') || !function_exists('imagewebp') || !function_exists('imagecreatefrompng')) {
            $this->markTestSkipped('GD WebP is not available.');
        }

        $source = self::getImagePath('test.png');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $gd = new GdNoLossless($source, $destination, ['encoding' => 'auto']);

        try {
            $gd->doConvert();

            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
            $this->assertSame('RIFF', substr($webp, 0, 4));
            $this->assertSame('WEBP', substr($webp, 8, 4));
            $this->assertFalse($this->webpHasChunk($webp, 'VP8L'));
            $this->assertTrue($this->webpHasChunk($webp, 'VP8 '));
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

    public function testExplicitLosslessFallsBackToLossyWhenNotSupportedByDefault()
    {
        if (!extension_loaded('gd') || !function_exists('imagewebp') || !function_exists('imagecreatefrompng')) {
            $this->markTestSkipped('GD WebP is not available.');
        }

        $source = self::getImagePath('test.png');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $bufferLogger = new BufferLogger();
        $gd = new GdNoLossless($source, $destination, ['encoding' => 'lossless'], $bufferLogger);

        try {
            $gd->doConvert();
            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
            $this->assertFalse($this->webpHasChunk($webp, 'VP8L'));
            $this->assertTrue($this->webpHasChunk($webp, 'VP8 '));
            $this->assertTrue(strpos($bufferLogger->getText("\n"), 'Falling back to lossy encoding') !== false);
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

    public function testExplicitLosslessThrowsWhenFallbackDisabled()
    {
        if (!extension_loaded('gd') || !function_exists('imagewebp') || !function_exists('imagecreatefrompng')) {
            $this->markTestSkipped('GD WebP is not available.');
        }

        $source = self::getImagePath('test.png');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $gd = new GdNoLossless($source, $destination, ['encoding' => 'lossless', 'allow-lossy-fallback' => false]);

        try {
            $gd->doConvert();
            $this->fail('Expected ConversionFailedException was not thrown');
        } catch (ConversionFailedException $e) {
            $this->assertTrue(strpos($e->getMessage(), 'IMG_WEBP_LOSSLESS') !== false);
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

    public function testConvertStaticGif()
    {
        if (!extension_loaded('gd') || !function_exists('imagewebp') || !function_exists('imagecreatefromgif')) {
            $this->markTestSkipped('GD GIF/WebP is not available.');
        }

        $source = self::getImagePath('test.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';

        try {
            Gd::convert($source, $destination, ['encoding' => 'lossy']);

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
        if (!extension_loaded('gd') || !function_exists('imagewebp') || !function_exists('imagecreatefromgif')) {
            $this->markTestSkipped('GD GIF/WebP is not available.');
        }

        $source = self::getImagePath('animated-two-colors.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';

        try {
            Gd::convert($source, $destination, ['encoding' => 'lossy']);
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
        if (!extension_loaded('gd') || !function_exists('imagewebp') || !function_exists('imagecreatefromgif')) {
            $this->markTestSkipped('GD GIF/WebP is not available.');
        }

        $source = self::getImagePath('animated-two-colors.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $bufferLogger = new BufferLogger();

        try {
            Gd::convert(
                $source,
                $destination,
                ['encoding' => 'lossy', 'allow-animation-loss' => true],
                $bufferLogger
            );

            $webp = file_get_contents($destination);
            $this->assertNotFalse($webp);
            $this->assertSame('RIFF', substr($webp, 0, 4));
            $this->assertSame('WEBP', substr($webp, 8, 4));

            // The result is a static WebP (first frame only) - no ANIM chunk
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
        if (!extension_loaded('gd') || !function_exists('imagewebp') || !function_exists('imagecreatefromgif')) {
            $this->markTestSkipped('GD GIF/WebP is not available.');
        }

        // animated.gif has two identical frames - a static WebP is visually
        // equivalent, so no allow-animation-loss option is needed
        $source = self::getImagePath('animated.gif');
        $destination = $source . '.' . uniqid('', true) . '.webp';
        $bufferLogger = new BufferLogger();

        try {
            Gd::convert($source, $destination, ['encoding' => 'lossy'], $bufferLogger);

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

    // pretend imagecreatefromgif is missing
    public function testCheckConvertabilityGifWithoutGifSupport()
    {
        global $pretend;

        $gd = $this->createGd('test.gif');
        self::resetPretending();

        $pretend['functionsNotExisting'] = ['imagecreatefromgif'];
        $this->expectException(SystemRequirementsNotMetException::class);
        $gd->checkConvertability();
        $pretend['functionsNotExisting'] = [];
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

    // pretend imagewebp is missing
    public function testNotOperational1()
    {
        global $pretend;

        $gd = $this->createGd('test.png');
        self::resetPretending();

        $pretend['functionsNotExisting'] = ['imagewebp'];
        $this->expectException(SystemRequirementsNotMetException::class);
        $gd->checkOperationality();
    }


    // pretend gd is not loaded
    public function testNotOperational2()
    {
        global $pretend;

        $gd = $this->createGd('test.png');
        self::resetPretending();

        $pretend['extensionsNotExisting'] = ['gd'];
        $this->expectException(SystemRequirementsNotMetException::class);
        $gd->checkOperationality();
        $pretend['extensionsNotExisting'] = [];
    }

    // pretend imagecreatefrompng is missing
    public function testCheckConvertability1()
    {
        global $pretend;

        $gd = $this->createGd('test.png');
        self::resetPretending();

        $pretend['functionsNotExisting'] = ['imagecreatefrompng'];
        $this->expectException(SystemRequirementsNotMetException::class);
        $gd->checkConvertability();
        $pretend['functionsNotExisting'] = [];
    }

    // pretend imagecreatefrompng is working
    public function testCheckConvertability2()
    {
        global $pretend;

        $gd = $this->createGd('test.png');
        self::resetPretending();

        $pretend['functionsExisting'] = ['imagecreatefrompng'];
        $gd->checkConvertability();
        $pretend['functionsExisting'] = [];
    }

    // pretend imagecreatefromjpeg is missing
    public function testCheckConvertability3()
    {
        global $pretend;

        $gd = $this->createGd('test.jpg');
        self::resetPretending();

        $pretend['functionsNotExisting'] = ['imagecreatefromjpeg'];
        $this->expectException(SystemRequirementsNotMetException::class);
        $gd->checkConvertability();
        $pretend['functionsNotExisting'] = [];
    }

    public function testSource()
    {

        $source = self::getImagePath('test.png');
        $gd = new Gd($source, $source . '.webp');

        self::resetPretending();

        $gdExposer = new GdExposer($gd);

        $this->assertEquals($source, $gdExposer->getSource());
        $this->assertTrue(file_exists($source), 'source does not exist');
    }

    public function testCreateImageResource()
    {
        $gd = $this->createGd('test.png');
        self::resetPretending();

        $gdExposer = new GdExposer($gd);

        if (!$gdExposer->isOperating()) {
            //$this->assertTrue(false);
            return;
        }

        // It is operating and image should be ok.
        // - so it should be able to create image resource (or, for PHP 8, an \GdImage object)
        $image = $gdExposer->createImageResource();
        $isResourceOrObject = ((gettype($image) == 'resource') || (gettype($image) == 'object'));
        $this->assertTrue($isResourceOrObject, 'Expected createImageResource to return a resource or an object but got:' . gettype($image));

/*
        // Try the workaround method.
        $result = $gdExposer->makeTrueColorUsingWorkaround($image);

        // As the workaround is pretty sturdy, let us assert that it simply works.
        // It would be good to find out if it doesn't, anyway!
        $this->assertTrue($result);            */

        //$gdExposer->tryToMakeTrueColorIfNot($image);
        $this->assertTrue(imageistruecolor($image), 'image is not true color');

        $result = $gdExposer->trySettingAlphaBlending($image);
        $this->assertTrue($result, 'failed setting alpha blending');
    }

    public function testStuffOnNotTrueColor()
    {
        $gd = $this->createGd('not-true-color.png');
        self::resetPretending();

        $gdExposer = new GdExposer($gd);

        if (!$gdExposer->isOperating()) {
            return;
        }

        // It is operating and image should be ok.
        // - so it should be able to create image resource
        $image = $gdExposer->createImageResource();
        $isResourceOrObject = ((gettype($image) == 'resource') || (gettype($image) == 'object'));
        $this->assertTrue($isResourceOrObject, 'Expected createImageResource to return a resource or an object but got:' . gettype($image));

        $this->assertFalse(imageistruecolor($image), 'image is already true color');
        $gdExposer->tryToMakeTrueColorIfNot($image);
        $this->assertTrue(imageistruecolor($image), 'image is not true color after trying to make it');
        $result = $gdExposer->trySettingAlphaBlending($image);
        $this->assertTrue($result, 'failed setting alpha blending');

        // Test the workaround method.
        $gd = $this->createGd('not-true-color.png');
        $gdExposer = new GdExposer($gd);
        $image = $gdExposer->createImageResource();
        $this->assertFalse(imageistruecolor($image), 'image is already true color');

        //$image = imagecreatetruecolor(imagesx($image), imagesy($image));
        $result = $gdExposer->makeTrueColorUsingWorkaround($image);
        //$result = $gd->makeTrueColorUsingWorkaround($image);
        $this->assertTrue($result);
        $this->assertTrue(imageistruecolor($image), 'image is not true color after trying to make it (with workaround method)');
        $result = $gdExposer->trySettingAlphaBlending($image);
        $this->assertTrue($result, 'failed setting alpha blending');
    }

    public function testConvertFailure()
    {
        echo 'OS: ' . PHP_OS;
        $gdExposer = $this->createGdExposer('not-true-color.png');

        self::resetPretending();

        // The next requires imagewebp...
        if (!function_exists('imagewebp')) {
            return;
        }

        $image = $gdExposer->createImageResource();

        // This image is not true color.
        // Trying to convert it fails (empty string is generated)
        // Assert that I am right!

        // In most cases the following triggers a warning:
        // Warning: imagewebp(): Palette image not supported by webp in /var/www/wc/wc0/webp-convert/tests/Convert/Converters/GdTest.php on line 215
        //
        // However, in Windows-2022 (PHP 8), it throws A FATAL!
        // Error: PHP Fatal error:  Paletter image not supported by webp in D:\a\webp-convert\webp-convert\tests\Convert\Converters\GdTest.php on line 222
        //
        // And its worse and Mac (PHP 7.1 and 7.3, not 7.4 and 8.0)
        // It just halts execution - see ##322
        //
        // In Ubuntu, PHP 8.1 it throws fatal too. I think this behaviour starts from PHP 8.0.0.

        $isWindows = preg_match('/^win/i', PHP_OS);
        $isMacDarwin = preg_match('/^darwin/i', PHP_OS);
        $isPHP8orAbove = (version_compare(PHP_VERSION, '8.0.0') >= 0);

        if (!$isWindows && !$isMacDarwin && !$isPHP8orAbove) {
            ob_start();

            try {
                @imagewebp($image, null, 80);
            } catch (\Exception $e) {
            } catch (\Throwable $e) {
            }
            $output = ob_get_clean();

            // The failure results in no output:
            $this->assertEquals($output, '');

            // similarly, we should get an exception when calling tryConverting
            //$this->expectException(ConversionFailedException::class);
            $gotExpectedException = false;
            try {
                $gdExposer->tryConverting($image);
            } catch (ConversionFailedException $e) {
                $gotExpectedException = true;
            }
            $this->assertTrue(
                $gotExpectedException,
                'did not get expected exception when converting palette image with Gd, ' .
                'bypassing the code that converts to true color'
            );

        }

          //$gdExposer->tryToMakeTrueColorIfNot($image);

          //$pretend['functionsNotExisting'] = ['imagewebp'];

    }

    // Test that a source that Gd cannot load (an empty file, #343) results in a
    // ConversionFailedException - and that the warning emitted by the failing
    // imagecreatefromjpeg() call does not escape unhandled to the surrounding error
    // handler (some frameworks - ie Magento - turns warnings into exceptions, which
    // made the warning escape as a raw and puzzling exception, #343)
    public function testCreateImageResourceOnEmptySource()
    {
        self::resetPretending();

        if (!function_exists('imagecreatefromjpeg')) {
            // Gd is not available on this system
            return;
        }

        // Create an empty jpeg. The file exists, but there is nothing in it.
        // It will even pass input validation, as mime detection falls back to using
        // the file extension when the content cannot be recognized as an image (#343)
        $source = sys_get_temp_dir() . '/empty.jpg';
        file_put_contents($source, '');

        try {
            $gd = new Gd($source, $source . '.webp');
            $gdExposer = new GdExposer($gd);

            // Install an error handler that records the warnings it receives - it must not
            // receive any, the converter must take care of them itself
            $warnings = [];
            set_error_handler(function ($errno, $errstr) use (&$warnings) {
                $warnings[] = $errstr;
                return true;   // do not let the warning propagate
            });

            try {
                $gdExposer->createImageResource();
                $this->fail('Expected createImageResource to throw an exception on an empty source');
            } catch (ConversionFailedException $e) {
                // The warning must not have escaped unhandled to the surrounding error handler (#343)
                $this->assertEquals(
                    [],
                    $warnings,
                    'The Gd warning escaped unhandled to the surrounding error handler'
                );

                // The short message must stay as before (it is a de facto API)
                $this->assertMatchesRegularExpression2(
                    '/imagecreatefromjpeg\(\) failed/',
                    $e->getShortMessage()
                );

                // The detailed message must quote what Gd reported, so that the user gets to
                // know *why* the load failed. The exact warning text varies between GD/libjpeg
                // builds, so do not depend on a particular phrase (#343)
                $this->assertMatchesRegularExpression2(
                    '/source file could not be loaded as an image/',
                    $e->getDetailedMessage()
                );
                $this->assertMatchesRegularExpression2('/Gd reported: "[^"]+"/', $e->getDetailedMessage());
            } finally {
                restore_error_handler();
            }
        } finally {
            unlink($source);
        }
    }

    // Test that a source that Gd cannot load (an empty file, #343) is handled well
    // through the whole conversion machinery: No warning must escape the conversion -
    // it must end in our own ConversionFailedException (beware that some frameworks -
    // ie Magento - turns PHP warnings into exceptions, which before the fix made the
    // conversion abort with a raw and puzzling exception) - and the reason that Gd
    // reported (the wording varies between GD/libjpeg builds) must make it to the
    // conversion log
    public function testConvertOnEmptySource()
    {
        self::resetPretending();

        if (!function_exists('imagecreatefromjpeg')) {
            // Gd is not available on this system
            return;
        }

        // Create an empty jpeg. The file exists, but there is nothing in it.
        // It will even pass input validation, as mime detection falls back to using
        // the file extension when the content cannot be recognized as an image (#343)
        $source = sys_get_temp_dir() . '/empty.jpg';
        file_put_contents($source, '');

        try {
            $logger = new BufferLogger();

            // Install an error handler that records the warnings it receives - it must not
            // receive any, the conversion machinery must take care of them itself
            $warnings = [];
            set_error_handler(function ($errno, $errstr) use (&$warnings) {
                $warnings[] = $errstr;
                return true;   // do not let the warning propagate
            });

            $gotExpectedException = false;
            try {
                WebPConvert::convert($source, $source . '.webp', ['converters' => ['gd']], $logger);
            } catch (ConversionFailedException $e) {
                $gotExpectedException = true;
            } finally {
                restore_error_handler();
            }

            // No warning must have escaped the conversion unhandled (#343)
            $this->assertEquals(
                [],
                $warnings,
                'The Gd warning escaped unhandled to the surrounding error handler'
            );

            $this->assertTrue(
                $gotExpectedException,
                'did not get expected ConversionFailedException when converting an empty source'
            );

            // The reason that Gd reported must have made it to the conversion log
            $this->assertMatchesRegularExpression2('/Gd reported: "[^"]+"/', $logger->getText("\n"));
        } finally {
            unlink($source);
        }
    }

    // Test that a PNG containing an iTXt chunk that libpng cannot read is handled
    // gracefully (#344). It is a scenario that must not fail at all: libpng skips the
    // chunk and carries on, so the conversion must succeed. But the load produces a
    // warning, which must not escape unhandled to the surrounding error handler
    // (beware that some frameworks - ie Magento - turns PHP warnings into exceptions),
    // but be captured, logged - and, as it is known to be harmless, explained as such
    public function testConvertOnPngWithUnreadableItxt()
    {
        self::resetPretending();

        if (!function_exists('imagecreatefrompng')) {
            // Gd is not available on this system
            return;
        }

        // The next requires imagewebp...
        if (!function_exists('imagewebp')) {
            return;
        }

        // Create a PNG with an iTXt chunk that libpng cannot read: the chunk claims that
        // its text is compressed, but with an invalid compression flag/method. libpng
        // versions that reject it emit a warning and skip it ("iTXt: bad compression info"
        // on libpng 1.6, "Unknown iTXt compression type or method" on libpng 1.5, ie the
        // one shipped with CentOS 7) - but the load still succeeds. Real-world images with
        // such chunks exist (and, beware, libpng 1.5 even warns about completely standard
        // compressed metadata chunks). Some libpng/GD builds do not warn for this chunk at
        // all; the assertions below account for that.
        $source = sys_get_temp_dir() . '/test-with-unreadable-itxt.png';
        file_put_contents(
            $source,
            ConverterTestHelper::createPngWithUnreadableItxtChunk(self::getImagePath('test.png'))
        );

        try {
            $logger = new BufferLogger();

            // Install an error handler that records the warnings it receives - it must not
            // receive any, the conversion machinery must take care of them itself
            $warnings = [];
            set_error_handler(function ($errno, $errstr) use (&$warnings) {
                $warnings[] = $errstr;
                return true;   // do not let the warning propagate
            });

            try {
                // The conversion must succeed - an unreadable metadata chunk must not
                // prevent it (#344)
                WebPConvert::convert($source, $source . '.webp', ['converters' => ['gd']], $logger);
            } finally {
                restore_error_handler();
            }

            // No warning must have escaped the conversion unhandled (#343)
            $this->assertEquals(
                [],
                $warnings,
                'The libpng warning escaped unhandled to the surrounding error handler'
            );

            $log = $logger->getText("\n");

            $warningWasCaptured = strpos($log, 'A warning was produced while loading the image') !== false;
            $libpngWarnedAboutItxt = false;
            foreach ($warnings as $warning) {
                if (stripos($warning, 'iTXt') !== false) {
                    $libpngWarnedAboutItxt = true;
                    break;
                }
            }

            // Some libpng/GD builds do not warn at all for this chunk (as on the
            // codecov runner), but the conversion must still succeed. When a warning
            // *is* produced, it must be captured in the log (not swallowed) and
            // explained as harmless (#344). If libpng emitted an iTXt warning but
            // the image still loaded, our handler must have captured it.
            if ($warningWasCaptured) {
                $this->assertMatchesRegularExpression2('/iTXt/', $log);
                $this->assertMatchesRegularExpression2('/nothing to worry about/', $log);
                $this->assertMatchesRegularExpression2(
                    '/no effect on the image, nor on the conversion result/',
                    $log
                );
            } else {
                $this->assertFalse(
                    $libpngWarnedAboutItxt,
                    'libpng warned about iTXt, but the warning was not captured in the log'
                );
            }
        } finally {
            unlink($source);
            if (file_exists($source . '.webp')) {
                unlink($source . '.webp');
            }
        }
    }

    // Test that an image exceeding the maximum dimensions supported by the WebP format
    // is rejected before imagewebp() is called (#342, #369)
    public function testConvertFailureOversizedImage()
    {
        $gdExposer = $this->createGdExposer('test.png');
        self::resetPretending();

        // The next requires Gd with WebP support...
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagepng') ||
            !function_exists('imagewebp')) {
            return;
        }
        if (!$gdExposer->isOperating()) {
            return;
        }

        // Create a source image whose width exceeds the WebP format limit
        $source = sys_get_temp_dir() . '/webpconvert-oversized-' . uniqid('', true) . '.png';
        $destination = $source . '.webp';
        $image = imagecreatetruecolor(Gd::WEBP_MAX_DIMENSION + 1, 10);
        imagepng($image, $source);
        imagedestroy($image);

        try {
            $oversizedGdExposer = new GdExposer(new Gd($source, $destination));

            $gotExpectedException = false;
            try {
                $oversizedGdExposer->doActualConvert();
            } catch (ConversionFailedException $e) {
                $gotExpectedException = true;

                // The error message must tell that the dimensions exceeds what the WebP
                // format supports - and what the actual dimensions are
                $this->assertMatchesRegularExpression2('/16384 x 10 pixels/', $e->getDetailedMessage());
                $this->assertMatchesRegularExpression2('/16383 x 16383 pixels/', $e->getDetailedMessage());

                // The pre-check in doActualConvert() must reject the image before calling
                // imagewebp(). On old GD builds, that call would raise an uncatchable E_ERROR (#369)
                $this->assertDoesNotMatchRegularExpression2('/gd-webp encoding failed/', $e->getDetailedMessage());
            }
            $this->assertTrue(
                $gotExpectedException,
                'did not get expected exception when converting an image exceeding webp max dimensions'
            );
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
            if (file_exists($source)) {
                unlink($source);
            }
        }
    }

    // Test that the error messages for a failed encoding states correctly whether the
    // image dimensions are the cause of the failure or not (#342)
    public function testErrorMessagesForFailedEncoding()
    {
        $gdExposer = $this->createGdExposer('test.png');
        self::resetPretending();

        if (!function_exists('imagecreatetruecolor')) {
            return;
        }

        // PS: We are calling the method that creates the messages directly rather than
        // trying to provoke a failed conversion, as the encoding cannot be made to fail
        // on purpose for images within the limits.

        // An image that exceeds webp max dimensions
        $image = imagecreatetruecolor(16384, 10);
        list($shortMsg, $detailedMsg) = $gdExposer->getErrorMessagesForFailedEncoding(
            'imagewebp(): gd-webp encoding failed in some-file.php, line 361, PHP 8.1.0 (Linux)',
            $image
        );

        // The short message must state the problem (but no dynamic content, such as the dimensions)
        $this->assertMatchesRegularExpression2('/exceed what the WebP format supports/', $shortMsg);
        $this->assertMatchesRegularExpression2('/cannot be converted to webp without being resized/', $shortMsg);

        // The detailed message must tell the actual dimensions and quote Gd
        $this->assertMatchesRegularExpression2('/16384 x 10 pixels/', $detailedMsg);
        $this->assertMatchesRegularExpression2('/16383 x 16383 pixels/', $detailedMsg);
        $this->assertMatchesRegularExpression2('/gd-webp encoding failed/', $detailedMsg);

        // The request to report the problem is only for failures that we cannot explain
        $this->assertDoesNotMatchRegularExpression2('/please create an issue/', $detailedMsg);

        // An image within webp max dimensions
        $image = imagecreatetruecolor(100, 100);
        list($shortMsg, $detailedMsg) = $gdExposer->getErrorMessagesForFailedEncoding(
            'imagewebp(): gd-webp encoding failed in some-file.php, line 361, PHP 8.1.0 (Linux)',
            $image
        );

        // The messages must state that the dimensions are NOT the cause of the failure
        $this->assertMatchesRegularExpression2('/do not exceed what the WebP format supports/', $shortMsg);
        $this->assertMatchesRegularExpression2('/100 x 100 pixels/', $detailedMsg);
        $this->assertMatchesRegularExpression2('/not the cause/', $detailedMsg);

        // ... hint at possible causes, quote Gd, and ask kindly for reporting the problem
        $this->assertMatchesRegularExpression2('/memory ran out during encoding/', $detailedMsg);
        $this->assertMatchesRegularExpression2('/gd-webp encoding failed/', $detailedMsg);
        $this->assertMatchesRegularExpression2('/Please create an issue/', $detailedMsg);
        $this->assertMatchesRegularExpression2('/rosell-dk\/webp-convert\/issues/', $detailedMsg);
        $this->assertMatchesRegularExpression2(
            '/especially the error message that Gd reported below/',
            $detailedMsg
        );

        // When nothing was captured, the message must adapt instead of pointing at
        // an error message that is not there
        list($shortMsg, $detailedMsg) = $gdExposer->getErrorMessagesForFailedEncoding('', $image);
        $this->assertMatchesRegularExpression2('/Please create an issue/', $detailedMsg);
        $this->assertMatchesRegularExpression2('/or, even better, the complete conversion log/', $detailedMsg);
        $this->assertDoesNotMatchRegularExpression2('/Gd reported/', $detailedMsg);
    }
  /*
      public function testMakeTrueColorUsingWorkaround()
      {
          $gd = $this->createGd('test.png');
          self::resetPretending();

          $gdExposer = new GdExposer($gd);

          if (!$gdExposer->isOperating()) {
              return;
          }

      }*/
}

require_once('pretend.inc');

class GdNoLossless extends Gd
{
    public function supportsLossless()
    {
        return false;
    }
}
