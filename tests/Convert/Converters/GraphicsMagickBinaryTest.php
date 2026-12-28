<?php

namespace WebPConvert\Tests\Convert\Converters;

use WebPConvert\Convert\Converters\GraphicsMagick;
use WebPConvert\Tests\Convert\Exposers\GraphicsMagickExposer;
use PHPUnit\Framework\TestCase;

/**
 * Guards #381: only verified GraphicsMagick binaries may be selected.
 *
 * @coversNothing
 */
class GraphicsMagickBinaryTest extends TestCase
{
    private function getExposer()
    {
        $source = ImageMagickTest::getImagePath('test.jpg');
        $destination = ImageMagickTest::getImagePath('test.jpg.webp');
        return new GraphicsMagickExposer(new GraphicsMagick($source, $destination));
    }

    public function testSelectsFirstVerifiedCandidate()
    {
        $exposer = $this->getExposer();
        $onlySecondVerifies = function ($candidate) {
            return $candidate === '/usr/bin/gm';
        };
        $this->assertSame(
            '/usr/bin/gm',
            $exposer->selectGraphicsMagickBinary(['/opt/gm', '/usr/bin/gm', 'gm'], $onlySecondVerifies)
        );
    }

    public function testReturnsNullWhenNoCandidateVerifies()
    {
        $exposer = $this->getExposer();
        $this->assertNull($exposer->selectGraphicsMagickBinary(['gm'], function () {
            return false;
        }));
    }

    public function testVersionOutputMustIdentifyGraphicsMagickAndSucceed()
    {
        $exposer = $this->getExposer();
        $this->assertTrue($exposer->isGraphicsMagickVersionOutput(['GraphicsMagick 1.3.40'], 0));
        $this->assertFalse($exposer->isGraphicsMagickVersionOutput([], 0));
        $this->assertFalse($exposer->isGraphicsMagickVersionOutput(null, 0));
        $this->assertFalse($exposer->isGraphicsMagickVersionOutput(['ImageMagick 7.1.1'], 0));
        $this->assertFalse($exposer->isGraphicsMagickVersionOutput(['GraphicsMagick 1.3.40'], 1));
    }

    public function testGetPathDoesNotReturnBareGmWithoutSelection()
    {
        $source = file_get_contents(realpath(__DIR__ . '/../../../src/Convert/Converters/GraphicsMagick.php'));
        $this->assertTrue(strpos($source, '$this->selectGraphicsMagickBinary($candidates)') !== false);
        $this->assertTrue(strpos($source, '$this->binaryPath = (!is_null($selected) ? $selected : \'gm\');') !== false);
    }

    public function testTryCommonSystemPathsDefaultsToTrue()
    {
        $options = $this->getExposer()->getOptions();
        $this->assertArrayHasKey('try-common-system-paths', $options);
        $this->assertTrue($options['try-common-system-paths']);
    }

    public function testTryCommonSystemPathsCanBeDisabled()
    {
        $source = ImageMagickTest::getImagePath('test.jpg');
        $destination = ImageMagickTest::getImagePath('test.jpg.webp');
        $converter = new GraphicsMagick($source, $destination, [
            'graphicsmagick-try-common-system-paths' => false,
        ]);
        $options = (new GraphicsMagickExposer($converter))->getOptions();
        $this->assertFalse($options['try-common-system-paths']);
    }

    public function testGetPathConsultsTryCommonSystemPathsOption()
    {
        $source = file_get_contents(realpath(__DIR__ . '/../../../src/Convert/Converters/GraphicsMagick.php'));
        $this->assertTrue(
            strpos($source, "if (\$this->options['try-common-system-paths'])") !== false,
            "getPath() must only search common system paths when the option is enabled (#381)"
        );
    }

    public function testGetPathCachesSelectedBinary()
    {
        $exposer = $this->getExposer();
        $this->assertNull($exposer->getBinaryPath());
        $first = $exposer->getPath();
        $this->assertNotEmpty($first);
        $this->assertSame($first, $exposer->getBinaryPath());
        $this->assertSame($first, $exposer->getPath());
    }
}
