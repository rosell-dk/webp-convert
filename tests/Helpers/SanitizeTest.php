<?php

namespace WebPConvert\Tests\Helpers;

use WebPConvert\Helpers\Sanitize;

use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass WebPConvert\Helpers\Sanitize
 * @covers WebPConvert\Helpers\Sanitize
 */
class SanitizeTest extends TestCase
{
    // ---- removeNUL ----

    /**
     * @dataProvider removeNULProvider
     * @covers ::removeNUL
     */
    public function testRemoveNUL($input, $expected)
    {
        $this->assertSame($expected, Sanitize::removeNUL($input));
    }

    public function removeNULProvider()
    {
        $nul = chr(0);
        return [
            'no NUL'                 => ['image.jpg', 'image.jpg'],
            'empty string'           => ['', ''],
            'NUL in the middle'      => ['ima' . $nul . 'ge.jpg', 'image.jpg'],
            'NUL at start and end'   => [$nul . 'image.jpg' . $nul, 'image.jpg'],
            'multiple NULs'          => ['a' . $nul . $nul . 'b' . $nul . 'c', 'abc'],
            'only NULs'              => [$nul . $nul, ''],
            'NUL hiding extension'   => ['evil.php' . $nul . '.jpg', 'evil.php.jpg'],
        ];
    }

    // ---- removeStreamWrappers ----

    /**
     * @dataProvider removeStreamWrappersProvider
     * @covers ::removeStreamWrappers
     */
    public function testRemoveStreamWrappers($input, $expected)
    {
        $this->assertSame($expected, Sanitize::removeStreamWrappers($input));
    }

    public function removeStreamWrappersProvider()
    {
        return [
            'plain relative path'      => ['wp-content/uploads/a.jpg', 'wp-content/uploads/a.jpg'],
            'plain absolute path'      => ['/var/www/a.jpg', '/var/www/a.jpg'],
            'empty string'             => ['', ''],
            'php filter wrapper'       => ['php://filter/resource=x', 'filter/resource=x'],
            'phar wrapper'             => ['phar://archive.phar/a.jpg', 'archive.phar/a.jpg'],
            'file wrapper'             => ['file:///etc/passwd', '/etc/passwd'],
            'http wrapper'             => ['http://example.com/a.jpg', 'example.com/a.jpg'],
            'wrapper not at start'     => ['dir/php://x', 'dir/php://x'],
            'single slash is no wrapper' => ['http:/example.com', 'http:/example.com'],
            'dotted wrapper'            => ['compress.zlib:///etc/hostname', '/etc/hostname'],
            'dotted wrapper with host'  => ['ssh2.sftp://user@host/x', 'user@host/x'],
            'wrapper with dash'         => ['a-b://x', 'x'],
            'wrapper with plus'         => ['a+b://x', 'x'],
            'dotted wrapper nested'     => ['compress.zlib://phar://x.phar/a', 'x.phar/a'],
            'data without slashes'     => ['data:text/plain,hello', 'text/plain,hello'],
            'data with slashes'        => ['data://text/plain,hello', 'text/plain,hello'],
            'data uppercase'           => ['DATA:text/plain,x', 'text/plain,x'],
            'data nested'              => ['data:phar://x.phar', 'x.phar'],
            'data not at start'        => ['/var/www/data:x', '/var/www/data:x'],
            'data/ is no wrapper'      => ['data/a.jpg', 'data/a.jpg'],
            'database is no wrapper'   => ['database.php', 'database.php'],
            'no scheme before ://'     => ['://x', '://x'],
            'windows path untouched'   => ['C:\\Users\\a.jpg', 'C:\\Users\\a.jpg'],
        ];
    }

    public function testRemoveStreamWrappersHandlesNestedWrappers()
    {
        $this->assertSame('x', Sanitize::removeStreamWrappers('phar://phar://x'));
    }

    public function testRemoveStreamWrappersLeavesNoWrapperAtStart()
    {
        $inputs = ['phar://phar://x', 'ph://ar://php://x', 'a://b://c://d', 'compress.zlib://phar://x'];
        foreach ($inputs as $input) {
            $out = Sanitize::removeStreamWrappers($input);
            $this->assertSame(0, preg_match('#^[\\w.+-]+://#', $out), $input);
        }
    }
    // ---- path ----

    /**
     * @dataProvider pathProvider
     */
    public function testPath($input, $expected)
    {
        $this->assertSame($expected, Sanitize::path($input));
    }

    public function pathProvider()
    {
        $nul = chr(0);
        return [
            'clean path unchanged'        => ['/var/www/a.jpg', '/var/www/a.jpg'],
            'removes NUL'                 => ['/var/www/a' . $nul . '.jpg', '/var/www/a.jpg'],
            'removes wrapper'             => ['phar://a.phar/x.jpg', 'a.phar/x.jpg'],
            // NUL must go first, otherwise the wrapper check is bypassed:
            'NUL splitting the wrapper'   => ['ph' . $nul . 'ar://a.phar/x.jpg', 'a.phar/x.jpg'],
            'NUL right before wrapper'    => [$nul . 'php://filter/x', 'filter/x'],
        ];
    }

}
