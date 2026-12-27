<?php

namespace WebPConvert\Tests\Convert\Helpers;

use WebPConvert\Convert\Helpers\JpegQualityDetector;

use PHPUnit\Framework\TestCase;

class JpegQualityDetectorTest extends TestCase
{

    private static $imgDir = __DIR__ . '/../images';

    public function testDetectQualityOfJpg()
    {
        $result = JpegQualityDetector::detectQualityOfJpg(self::$imgDir . '/small-q61.jpg');
        if (is_null($result)) {
            $this->addToAssertionCount(1);
        } else {
            $this->assertSame(61, $result);
        }
    }


    public function testDetectQualityOfJpgNonExistantFile()
    {
        $result = JpegQualityDetector::detectQualityOfJpg('i dont exist');

        $this->assertNull($result);
    }

    /**
     * Test that a failed identify attempt does not pollute the output array
     * used by the next attempt. exec() appends to an existing output array, so
     * reusing $output across attempts used to make the fallback fail (#377).
     */
    public function testIdentifyCommandsDoNotAccumulateOutput()
    {
        if (!\ExecWithFallback\ExecWithFallback::anyAvailable()) {
            $this->addToAssertionCount(1);
            return;
        }

        $script = tempnam(sys_get_temp_dir(), 'webpconvert-quality-');
        file_put_contents($script, '<?php echo 85;');
        try {
            $command = '"' . PHP_BINARY . '" "' . $script . '"';
            $method = new \ReflectionMethod(
                JpegQualityDetector::class,
                'detectQualityOfJpgUsingIdentifyCommands'
            );
            $method->setAccessible(true);

            // The first command fails and emits shell error output; the second
            // one succeeds and must still be parsed as a single-line 85.
            $result = $method->invoke(null, self::$imgDir . '/small-q61.jpg', [
                'definitely_missing_magick_command_377',
                $command,
            ]);
            $this->assertSame(85, $result);
        } finally {
            @unlink($script);
        }
    }

    /**
     * Test that the output of the identify commands is parsed robustly.
     *
     * On Windows, the command is executed through cmd.exe, which does not strip
     * single quotes. identify therefore used to receive the format argument with
     * the quotes included and output the quality wrapped in quotes (ie "'92'").
     * intval() converts that to 0, which caused quality-0 conversions (#338).
     */
    public function testExtractQualityFromOutput()
    {
        $method = new \ReflectionMethod(JpegQualityDetector::class, 'extractQualityFromOutput');
        $method->setAccessible(true);

        // Plain integers are accepted (the normal output)
        $this->assertSame(92, $method->invoke(null, '92'));
        $this->assertSame(61, $method->invoke(null, '61'));

        // A trailing line ending (windows style) must not break parsing
        $this->assertSame(92, $method->invoke(null, "92\r"));

        // Output with quotes leaked in must be rejected (#338)
        $this->assertNull($method->invoke(null, "'92'"));

        // So must non-numeric output, empty output and out-of-range values
        $this->assertNull($method->invoke(null, 'not-a-number'));
        $this->assertNull($method->invoke(null, ''));
        $this->assertNull($method->invoke(null, '0'));
        $this->assertNull($method->invoke(null, '101'));
        $this->assertNull($method->invoke(null, '92 92'));
    }

    /**
     * Guard against quoting that breaks quality detection on Windows (#338).
     *
     * The runtime bug cannot be reproduced in CI (it requires Windows and the
     * ImageMagick binary), so we inspect the source instead. The format argument
     * must be quoted with double quotes, as cmd.exe does not strip single quotes.
     */
    public function testIdentifyCommandsUseDoubleQuotesAroundFormatArgument()
    {
        $source = file_get_contents(
            __DIR__ . '/../../../src/Convert/Helpers/JpegQualityDetector.php'
        );

        $this->assertTrue(
            strpos($source, '-format "%Q"') !== false,
            'Expected the identify commands to use double quotes around the format argument'
        );
        $this->assertFalse(
            strpos($source, "-format '%Q'") !== false,
            'Single quotes around the format argument break quality detection on Windows (#338)'
        );
    }

    // TODO: Test when PNG is supplied
}
