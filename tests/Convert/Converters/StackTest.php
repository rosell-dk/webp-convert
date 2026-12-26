<?php

namespace WebPConvert\Tests\Convert\Converters;

use WebPConvert\Convert\Converters\Stack;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperationalException;
use WebPConvert\Convert\Exceptions\ConversionFailed\InvalidInput\ConverterNotFoundException;
use WebPConvert\Tests\Convert\TestConverters\AnimatedPreservingConverter;
use WebPConvert\Tests\Convert\TestConverters\StaticOnlyAnimatedGifConverter;

use PHPUnit\Framework\TestCase;

class StackTest extends TestCase
{

    public static function getImageFolder()
    {
        return realpath(__DIR__ . '/../../images');
    }

    public static function getImagePath($image)
    {
        return self::getImageFolder() . '/' . $image;
    }

    /*
    public function testConvert()
    {
        //ConverterTestHelper::runAllConvertTests($this, 'Stack');
    }*/

    public function testConverterNotFound()
    {
        $this->expectException(ConverterNotFoundException::class);

        Stack::convert(
            self::getImagePath('test.jpg'),
            self::getImagePath('test.webp'),
            [
                'converters' => ['invalid-id']
            ]
        );
    }

    public function testCustomConverter()
    {
        Stack::convert(
            self::getImagePath('test.jpg'),
            self::getImagePath('test.webp'),
            [
                'converters' => [
                    '\\WebPConvert\\Tests\\Convert\\TestConverters\\SuccessGuaranteedConverter'
                ]
            ]
        );
        $this->addToAssertionCount(1);
    }

    private function animatedGifDestination()
    {
        $source = self::getImagePath('animated-two-colors.gif');
        return [$source, $source . '.' . uniqid('', true) . '.webp'];
    }

    public function testAnimatedGifPreservationIsTriedBeforeAcceptingAnimationLoss()
    {
        // With allow-animation-loss=true, the contract is "preserve first,
        // accept loss only when preservation is not possible". A static-only
        // converter early in the stack must not grab the conversion just
        // because animation loss is allowed somewhere later in the stack a
        // preserving converter could succeed.
        StaticOnlyAnimatedGifConverter::$attempts = 0;
        AnimatedPreservingConverter::$attempts = 0;
        list($source, $destination) = $this->animatedGifDestination();

        try {
            Stack::convert($source, $destination, [
                'converters' => [
                    '\\WebPConvert\\Tests\\Convert\\TestConverters\\StaticOnlyAnimatedGifConverter',
                    '\\WebPConvert\\Tests\\Convert\\TestConverters\\AnimatedPreservingConverter',
                ],
                'allow-animation-loss' => true,
            ]);

            $this->assertSame('ANIMATED-WEBP', file_get_contents($destination));
            $this->assertSame(0, StaticOnlyAnimatedGifConverter::$attempts);
            $this->assertSame(1, AnimatedPreservingConverter::$attempts);
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

    public function testAnimatedGifFallsBackToStaticOnlyConverterWhenPreservationIsImpossible()
    {
        // When no converter in the stack can preserve animation, a second
        // pass with allow-animation-loss honoured must let the static-only
        // converter produce the (static) result.
        StaticOnlyAnimatedGifConverter::$attempts = 0;
        list($source, $destination) = $this->animatedGifDestination();

        try {
            Stack::convert($source, $destination, [
                'converters' => [
                    '\\WebPConvert\\Tests\\Convert\\TestConverters\\StaticOnlyAnimatedGifConverter',
                ],
                'allow-animation-loss' => true,
            ]);

            $this->assertSame('STATIC-WEBP', file_get_contents($destination));
            $this->assertSame(1, StaticOnlyAnimatedGifConverter::$attempts);
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

    public function testAnimatedGifWithAnimationLossNotAllowedUsesPreservingConverter()
    {
        StaticOnlyAnimatedGifConverter::$attempts = 0;
        AnimatedPreservingConverter::$attempts = 0;
        list($source, $destination) = $this->animatedGifDestination();

        try {
            Stack::convert($source, $destination, [
                'converters' => [
                    '\\WebPConvert\\Tests\\Convert\\TestConverters\\StaticOnlyAnimatedGifConverter',
                    '\\WebPConvert\\Tests\\Convert\\TestConverters\\AnimatedPreservingConverter',
                ],
                'allow-animation-loss' => false,
            ]);

            $this->assertSame('ANIMATED-WEBP', file_get_contents($destination));
        } finally {
            if (file_exists($destination)) {
                unlink($destination);
            }
        }
    }

}
