<?php

namespace WebPConvert\Tests\Helpers;

use WebPConvert\Helpers\InputValidator;
use WebPConvert\Exceptions\InvalidInput\InvalidImageTypeException;
use WebPConvert\Exceptions\InvalidInput\TargetNotFoundException;

use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass WebPConvert\Helpers\InputValidator
 * @covers WebPConvert\Helpers\InputValidator
 */
class InputValidatorTest extends TestCase
{
    private static function imageDir()
    {
        return realpath(__DIR__ . '/../images');
    }

    /**
     * @dataProvider acceptedImageProvider
     */
    public function testAcceptedImageTypes($fileName)
    {
        InputValidator::checkMimeType(self::imageDir() . '/' . $fileName);
        $this->addToAssertionCount(1);
    }

    public function acceptedImageProvider()
    {
        return [
            'jpeg' => ['test.jpg'],
            'png' => ['test.png'],
            'gif' => ['test.gif'],
        ];
    }

    public function testGifIsAcceptedAsSource()
    {
        InputValidator::checkSource(self::imageDir() . '/test.gif');
        $this->addToAssertionCount(1);
    }

    public function testWebpIsNotAnAcceptedSourceByDefault()
    {
        $this->expectException(InvalidImageTypeException::class);
        InputValidator::checkMimeType(self::imageDir() . '/pre-converted/test.webp');
    }

    public function testCustomAllowedMimeTypes()
    {
        InputValidator::checkMimeType(self::imageDir() . '/pre-converted/test.webp', ['image/webp']);
        $this->addToAssertionCount(1);
    }

    public function testNonImageIsRejected()
    {
        $this->expectException(InvalidImageTypeException::class);
        InputValidator::checkMimeType(self::imageDir() . '/text.txt');
    }

    public function testMissingFileThrows()
    {
        $this->expectException(TargetNotFoundException::class);
        InputValidator::checkMimeType(self::imageDir() . '/i-dont-exist.jpg');
    }
}
