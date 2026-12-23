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
 * Guards src/ against disabling TLS certificate verification on cURL requests.
 *
 * The Wpc and Ewww converters send api keys and image data to remote
 * services. If peer verification is turned off, anyone with an on-path
 * network position can present any certificate, read the request and return
 * a forged response. There is no reason for the library to ever do that, so
 * the source is inspected for the cURL options that would.
 *
 * @coversNothing
 */
class CurlSslVerificationTest extends TestCase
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

    public function testCertificateVerificationIsNotDisabled()
    {
        // Matches both the array form (CURLOPT_SSL_VERIFYPEER => false) and the
        // curl_setopt() form (curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false)),
        // as well as assigning it to an options array.
        $pattern = '/CURLOPT_SSL_VERIFYPEER\s*(?:=>|,|\]\s*=)\s*(?:false|0)\b/i';

        $violations = [];

        foreach (self::getSourceFiles() as $file) {
            $content = file_get_contents($file);
            $code = self::blankCommentsAndStrings($content);

            if (preg_match_all($pattern, $code, $matches, PREG_OFFSET_CAPTURE)) {
                foreach ($matches[0] as $match) {
                    $line = substr_count(substr($content, 0, $match[1]), "\n") + 1;
                    $violations[] = $file . ':' . $line;
                }
            }
        }

        $this->assertSame(
            [],
            $violations,
            "TLS certificate verification must not be disabled. Found at:\n" .
            implode("\n", $violations)
        );
    }
}
