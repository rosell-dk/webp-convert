<?php

namespace WebPConvert\Tests\Convert\Converters;

use WebPConvert\Convert\Converters\AbstractConverter;
use WebPConvert\Tests\Convert\Exposers\AbstractConverterExposer;
use WebPConvert\Tests\Convert\TestConverters\ExposedConverter;
use WebPConvert\Tests\Convert\TestConverters\SuccessGuaranteedConverter;

use PHPUnit\Framework\TestCase;

class AbstractConverterTest extends TestCase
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
        SuccessGuaranteedConverter::convert(
            self::getImagePath('test.jpg'),
            self::getImagePath('test.webp')
        );
        $this->addToAssertionCount(1);
    }

    public function testMimeTypeGuesser()
    {

        //$this->assertEquals('image/jpeg', ExposedConverter::exposedGetMimeType(self::$imgDir . '/test.jpg'));
        //$this->assertEquals('image/png', ExposedConverter::exposedGetMimeType(self::$imgDir . '/test.png'));
        //$mimeTypeMaybeDetected = ExposedConverter::exposedGetMimeType(self::$imgDir . '/png-without-extension');

        $successConverterJpeg = SuccessGuaranteedConverter::createInstance(
            self::getImagePath('test.jpg'),
            self::getImagePath('test.jpg.webp')
        );
        $this->assertEquals('image/jpeg', $successConverterJpeg->getMimeTypeOfSource());

        $successConverterPng = SuccessGuaranteedConverter::createInstance(
            self::getImagePath('test.png'),
            self::getImagePath('test.png.webp')
        );
        $this->assertEquals('image/png', $successConverterPng->getMimeTypeOfSource());

        $successConverterPngMaybeDetected = SuccessGuaranteedConverter::createInstance(
            self::getImagePath('png-without-extension'),
            self::getImagePath('png-without-extension.webp')
        );

        $mimeTypeMaybeDetected = $successConverterPngMaybeDetected->getMimeTypeOfSource();

        if ($mimeTypeMaybeDetected === false) {
            // It was not detected, and that is ok!
            // - it is not possible to detect mime type on all platforms. In case it could not be detected,
            // - and file extension could not be mapped either, the method returns false.
            $this->addToAssertionCount(1);
        } else {
            $this->assertEquals('image/png', $mimeTypeMaybeDetected);
        }
    }

    public function testDefaultOptions()
    {
        $converter = new SuccessGuaranteedConverter(
            self::getImagePath('test.jpg'),
            self::getImagePath('test.jpg.webp')
        );

        $exposer = new AbstractConverterExposer($converter);

        $defaultOptions = $exposer->getOptions();

        //$this->assertSame('auto', $defaultOptions['quality']);
        $this->assertSame(75, $defaultOptions['quality']);
        $this->assertSame(85, $defaultOptions['max-quality']);
        $this->assertSame(75, $defaultOptions['default-quality']);
        $this->assertSame('none', $defaultOptions['metadata']);
    }


    public function testOptionMerging()
    {
        $converter = new SuccessGuaranteedConverter(
            self::getImagePath('test.jpg'),
            self::getImagePath('test.webp'),
            [
                'quality' => 80
            ]
        );

        $exposer = new AbstractConverterExposer($converter);

        //$exposer->prepareOptions();

        $mergedOptions = $exposer->getOptions();

        $this->assertSame(80, $mergedOptions['quality']);
    }

    /**
     * @dataProvider imageTypeProvider
     */
    public function testAllowAnimationLossDefaultsToFalse($image)
    {
        $converter = new SuccessGuaranteedConverter(
            self::getImagePath($image),
            self::getImagePath($image . '.webp')
        );

        $options = (new AbstractConverterExposer($converter))->getOptions();

        $this->assertSame(false, $options['allow-animation-loss']);
    }

    public function imageTypeProvider()
    {
        return [
            'jpeg' => ['test.jpg'],
            'png' => ['test.png'],
            'gif' => ['test.gif'],
        ];
    }

    public function testAllowAnimationLossCanBeSet()
    {
        $converter = new SuccessGuaranteedConverter(
            self::getImagePath('test.gif'),
            self::getImagePath('test.gif.webp'),
            ['allow-animation-loss' => true]
        );

        $options = (new AbstractConverterExposer($converter))->getOptions();

        $this->assertSame(true, $options['allow-animation-loss']);
    }

    public function testGifDefaultQualityIsLikePng()
    {
        $converter = new SuccessGuaranteedConverter(
            self::getImagePath('test.gif'),
            self::getImagePath('test.gif.webp')
        );

        $options = (new AbstractConverterExposer($converter))->getOptions();

        $this->assertSame(85, $options['quality']);
        $this->assertSame(85, $options['default-quality']);
    }

    public function testGifOptionsAreMergedForGifSource()
    {
        $converter = new SuccessGuaranteedConverter(
            self::getImagePath('test.gif'),
            self::getImagePath('test.gif.webp'),
            [
                'gif' => [
                    'quality' => 66,
                    'allow-animation-loss' => true,
                ],
            ]
        );

        $options = (new AbstractConverterExposer($converter))->getOptions();

        $this->assertSame(66, $options['quality']);
        $this->assertSame(true, $options['allow-animation-loss']);
    }

    public function testGifOptionsAreNotMergedForJpegSource()
    {
        $converter = new SuccessGuaranteedConverter(
            self::getImagePath('test.jpg'),
            self::getImagePath('test.jpg.webp'),
            [
                'gif' => [
                    'quality' => 66,
                ],
            ]
        );

        $options = (new AbstractConverterExposer($converter))->getOptions();

        $this->assertSame(75, $options['quality']);
    }
}
