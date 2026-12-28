<?php

namespace WebPConvert\Tests\Convert\Converters;

use WebPConvert\Tests\Convert\Exposers\AbstractConverterExposer;
use WebPConvert\Tests\Convert\TestConverters\ExposedConverter;
use PHPUnit\Framework\TestCase;

/**
 * Tests for the animated-source helpers on AbstractConverter (APNG, #378).
 *
 * @coversDefaultClass \WebPConvert\Convert\Converters\AbstractConverter
 */
class AbstractConverterAnimatedTest extends TestCase
{
    private static function imagePath($name)
    {
        return realpath(__DIR__ . '/../../images') . '/' . $name;
    }

    private function exposer($sourceName, $options = [])
    {
        $source = self::imagePath($sourceName);
        $converter = new ExposedConverter($source, $source . '.webp', $options);
        return new AbstractConverterExposer($converter);
    }

    public function testApngDetection()
    {
        $this->assertTrue($this->exposer('animated-two-colors.png')->isAnimatedPngSource());
        $this->assertTrue($this->exposer('animated-two-colors.png')->isAnimatedSource());
        $this->assertFalse($this->exposer('test.png')->isAnimatedPngSource());
        $this->assertFalse($this->exposer('animated-two-colors.gif')->isAnimatedPngSource());
        $this->assertTrue($this->exposer('animated-two-colors.gif')->isAnimatedSource());
    }

    public function testPngFramesIdentical()
    {
        $this->assertTrue($this->exposer('animated-identical.png')->allPngFramesIdentical());
        $this->assertFalse($this->exposer('animated-two-colors.png')->allPngFramesIdentical());
        $this->assertFalse($this->exposer('test.png')->allPngFramesIdentical());
    }

    public function testEffectivePreserveAnimationDefaultsPerSourceType()
    {
        // GIF: preserve by default (unchanged since #73)
        $this->assertTrue($this->exposer('animated-two-colors.gif')->getEffectivePreserveAnimation());
        // PNG: do not preserve by default yet (announced future flip to true)
        $this->assertFalse($this->exposer('animated-two-colors.png')->getEffectivePreserveAnimation());
        $this->assertFalse($this->exposer('test.png')->getEffectivePreserveAnimation());
    }

    public function testEffectivePreserveAnimationExplicitOptionWins()
    {
        $this->assertTrue(
            $this->exposer('animated-two-colors.png', ['preserve-animation' => true])
                ->getEffectivePreserveAnimation()
        );
        $this->assertFalse(
            $this->exposer('animated-two-colors.gif', ['preserve-animation' => false])
                ->getEffectivePreserveAnimation()
        );
    }

    public function testEffectivePreserveAnimationSourceTypeSubArrayWins()
    {
        $this->assertTrue(
            $this->exposer('animated-two-colors.png', ['png' => ['preserve-animation' => true]])
                ->getEffectivePreserveAnimation()
        );
        $this->assertFalse(
            $this->exposer('animated-two-colors.gif', ['gif' => ['preserve-animation' => false]])
                ->getEffectivePreserveAnimation()
        );
        // A png sub-array must not affect a gif source (and vice versa)
        $this->assertTrue(
            $this->exposer('animated-two-colors.gif', ['png' => ['preserve-animation' => false]])
                ->getEffectivePreserveAnimation()
        );
    }

    public function testPreserveAnimationOptionDefaultsToNull()
    {
        $source = self::imagePath('animated-two-colors.png');
        $converter = new ExposedConverter($source, $source . '.webp');
        $options = $converter->getOptions();
        $this->assertArrayHasKey('preserve-animation', $options);
        $this->assertNull($options['preserve-animation']);
    }

    public function testPreserveAnimationOptionRejectsNonBoolean()
    {
        $source = self::imagePath('animated-two-colors.png');
        $converter = new ExposedConverter($source, $source . '.webp', ['preserve-animation' => 'yes']);
        $this->expectException(\WebPConvert\Options\Exceptions\InvalidOptionValueException::class);
        $converter->doConvert();
    }

    public function testAnimationLossAcceptance()
    {
        // Animated GIF, frames differ, nothing set: not accepted
        $this->assertNull($this->exposer('animated-two-colors.gif')->getAnimationLossAcceptance());
        // Identical frames: accepted without any option
        $this->assertSame(
            'identical-frames',
            $this->exposer('animated.gif')->getAnimationLossAcceptance()
        );
        $this->assertSame(
            'identical-frames',
            $this->exposer('animated-identical.png')->getAnimationLossAcceptance()
        );
        // allow-animation-loss accepts the loss
        $this->assertSame(
            'allow-animation-loss',
            $this->exposer('animated-two-colors.gif', ['allow-animation-loss' => true])
                ->getAnimationLossAcceptance()
        );
        // preserve-animation: false accepts it by deliberate request
        $this->assertSame(
            'preserve-animation-disabled',
            $this->exposer('animated-two-colors.gif', ['preserve-animation' => false])
                ->getAnimationLossAcceptance()
        );
        // APNG with preserve-animation: true and no allow-animation-loss: not accepted
        $this->assertNull(
            $this->exposer('animated-two-colors.png', ['preserve-animation' => true])
                ->getAnimationLossAcceptance()
        );
    }
}
