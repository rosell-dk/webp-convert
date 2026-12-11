<?php
/**
 * WebPConvert - Convert JPEG & PNG to WebP with PHP
 *
 * @link https://github.com/rosell-dk/webp-convert
 * @license MIT
 */

namespace WebPConvert\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Guards src/ against syntax that requires PHP 7 or newer.
 *
 * webp-convert still supports PHP 5.6 at runtime, but the test suite runs on
 * a newer PHP version, so a PHP 5.6 parse error cannot be triggered directly.
 * This test inspects the source tokens instead.
 *
 * @coversNothing
 */
class Php56CompatibilityTest extends TestCase
{
    private static function getSourceFiles()
    {
        $srcDir = realpath(__DIR__ . '/../src');
        $files = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($srcDir)
        );

        foreach ($iterator as $fileInfo) {
            if ($fileInfo->isFile() && $fileInfo->getExtension() == 'php') {
                $files[] = $fileInfo->getPathname();
            }
        }

        sort($files);
        return $files;
    }

    /**
     * Returns the code with comments and string contents blanked out, while
     * preserving line numbers and byte offsets.
     */
    private static function blankCommentsAndStrings($content)
    {
        $blankTokenTypes = [
            T_COMMENT,
            T_DOC_COMMENT,
            T_CONSTANT_ENCAPSED_STRING,
            T_ENCAPSED_AND_WHITESPACE,
        ];

        $result = '';
        foreach (token_get_all($content) as $token) {
            if (is_array($token)) {
                if (in_array($token[0], $blankTokenTypes, true)) {
                    $result .= preg_replace('/[^\r\n]/', ' ', $token[1]);
                } else {
                    $result .= $token[1];
                }
            } else {
                $result .= $token;
            }
        }
        return $result;
    }

    private static function getForbiddenSyntax()
    {
        return [
            'scalar parameter type (PHP 7.0)' =>
                '/\bfunction\s+&?\s*\w*\s*\([^)]*\b(?:string|int|float|bool)\s+\$/',
            'return type declaration (PHP 7.0)' =>
                '/\bfunction\s+&?\s*\w*\s*\([^)]*\)\s*:\s*/',
            'null coalescing operator (PHP 7.0)' =>
                '/\?\?/',
            'spaceship operator (PHP 7.0)' =>
                '/<=>/',
            'anonymous class (PHP 7.0)' =>
                '/\bnew\s+class\b/',
            'nullable type declaration (PHP 7.1)' =>
                '/\bfunction\s+&?\s*\w*\s*\([^)]*[,(]\s*\?\s*[A-Za-z_\\\\][A-Za-z0-9_\\\\]*\s+\$/',
            'arrow function (PHP 7.4)' =>
                '/(?<![\$\w])fn\s*\(/',
            'typed property (PHP 7.4)' =>
                '/\b(?:public|protected|private)\s+(?:static\s+)?(?:string|int|float|bool|array|iterable|object)\s+\$/',
        ];
    }

    public function testSourceIsCompatibleWithPhp56()
    {
        $violations = [];

        foreach (self::getSourceFiles() as $file) {
            $content = file_get_contents($file);
            $code = self::blankCommentsAndStrings($content);

            foreach (self::getForbiddenSyntax() as $description => $pattern) {
                if (preg_match_all($pattern, $code, $matches, PREG_OFFSET_CAPTURE)) {
                    foreach ($matches[0] as $match) {
                        $line = substr_count(substr($content, 0, $match[1]), "\n") + 1;
                        $violations[] = $file . ':' . $line . ' - ' . $description;
                    }
                }
            }
        }

        $this->assertSame(
            [],
            $violations,
            "src/ must stay compatible with PHP 5.6. Found:\n" . implode("\n", $violations)
        );
    }
}
