<?php

namespace WebPConvert\Tests\Convert\Helpers;

use WebPConvert\Convert\Helpers\ItxtWarning;

use PHPUnit\Framework\TestCase;

class ItxtWarningTest extends TestCase
{
    public static function harmlessWarnings()
    {
        return [
            'libpng 1.6' => ['iTXt: bad compression info'],
            'libpng 1.5' => ['Unknown iTXt compression type or method'],
            'with file and line' => ['iTXt: bad compression info in /var/www/image.png, line 42'],
        ];
    }

    /**
     * @dataProvider harmlessWarnings
     */
    public function testIsHarmless($warning)
    {
        $this->assertTrue(ItxtWarning::isHarmless($warning));
    }

    public static function otherWarnings()
    {
        return [
            'no warning' => ['All is good'],
            'crc error' => ['iTXt: CRC error'],
            'out of memory' => ['iTXt: out of memory'],
            'decompression error' => ['iTXt: decompression failed'],
            'compression on another line' => ["iTXt: CRC error\ncompression related text"],
        ];
    }

    /**
     * @dataProvider otherWarnings
     */
    public function testIsNotHarmless($warning)
    {
        $this->assertFalse(ItxtWarning::isHarmless($warning));
    }

    public function testExplanation()
    {
        $this->assertNotFalse(strpos(ItxtWarning::getHarmlessExplanation(), 'nothing to worry about'));
    }
}
