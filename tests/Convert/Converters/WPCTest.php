<?php
/**
 * WebPConvert - Convert JPEG & PNG to WebP with PHP
 *
 * @link https://github.com/rosell-dk/webp-convert
 * @license MIT
 */

namespace WebPConvert\Tests\Convert\Converters;

use WebPConvert\Convert\Converters\Wpc;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperationalException;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperational\SystemRequirementsNotMetException;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperational\InvalidApiKeyException;
use WebPConvert\Loggers\BufferLogger;

use WebPConvert\Tests\CompatibleTestCase;
use WebPConvert\Tests\Convert\Exposers\WpcExposer;

use PHPUnit\Framework\TestCase;

/**
 * @coversDefaultClass WebPConvert\Convert\Converters\Wpc
 * @covers WebPConvert\Convert\Converters\Wpc
 */
class WPCTest extends CompatibleTestCase
{

    public function getImageFolder()
    {
        return realpath(__DIR__ . '/../../images');
    }

    public function getImagePath($image)
    {
        return $this->getImageFolder() . '/' . $image;
    }

    public function testGifIsRejected()
    {
        // The WPC cloud service is built on webp-convert, and no released version
        // of it supports GIF yet. The converter must reject GIFs locally (before
        // any request is sent), so the Stack can fall through to another converter.
        // A dummy api-url is supplied so the operationality check (which runs
        // before convertability) passes - it only validates the url format and
        // the availability of curl, it does not contact the service.
        $source = $this->getImagePath('test.gif');

        try {
            Wpc::convert($source, $source . '.webp', ['api-url' => 'https://example.com/wpc']);
            $this->fail('Expected ConversionFailedException was not thrown');
        } catch (ConversionFailedException $e) {
            $this->assertTrue(strpos($e->getMessage(), 'does not support converting GIF') !== false);
        }
    }

/*    public function testApi0()
    {
        if (!empty(getenv('WEBPCONVERT_WPC_API_URL_API0'))) {
            $source = $this->imageDir . '/test.png';
            Wpc::convert($source, $source . '.webp', [
                'api-version' => 0,
                'api-url' => getenv('WEBPCONVERT_WPC_API_URL_API0')
            ]);
        }
    }
*/

    private static function tryThis($test, $source, $options)
    {
        $bufferLogger = new BufferLogger();

        try {
            Wpc::convert($source, $source . '.webp', $options, $bufferLogger);
        } catch (ConversionFailedException $e) {

            // we accept this failure that seems to happen when WPC gets stressed:
            if (strpos($e->getMessage(), 'unable to open image') !== false) {
                return true;
            }

            // we also accept this failure that also seems to happen when WPC gets stressed:
            if (strpos($e->getMessage(), 'We got nothing back') !== false) {
                return true;
            }

            if ($e->getMessage() == 'Error saving file. Check file permissions') {
                throw new ConversionFailedException(
                    'Failed saving file. Here is the log:' . $bufferLogger->getText()
                );
            }

            throw $e;
        }
        return true;
    }

    public function testWarnIfNotOperational()
    {
        ConverterTestHelper::warnIfNotOperational('Wpc');
        $this->addToAssertionCount(1);
    }

    /*
    Disabled - api v.0 is no longer supported
    public function testApi0()
    {
        if (empty(getenv('WEBPCONVERT_WPC_API_URL'))) {
            echo "\n" . 'NOTICE: WPC is not operational. It needs api-key and api-url. ';
            echo 'You can set this up by setting environment varibles WEBPCONVERT_WPC_API_URL_API and WEBPCONVERT_WPC_API_KEY. ';
            echo 'To also test old api=0, use WEBPCONVERT_WPC_API_URL_API0.';
            echo "\n";
        } else {
            if (empty(getenv('WEBPCONVERT_WPC_API_URL_API0'))) {
                echo "\n" . 'NOTICE: WPC is not tested with api-version=0. To test this, you must set environment varibles WEBPCONVERT_WPC_API_URL_API0 and WEBPCONVERT_WPC_API_KEY' . "\n";
            }
        }
        if (empty(getenv('WEBPCONVERT_WPC_API_URL_API0'))) {
            $this->addToAssertionCount(1);
            return;
        }

        $source = $this->getImagePath('test.png');
        $options = [
            'api-version' => 0,
            'api-url' => getenv('WEBPCONVERT_WPC_API_URL_API0'),
            'lossless' => true,
        ];

        $this->assertTrue(self::tryThis($this, $source, $options));
    }
    */

    public function testApi1()
    {
        if (empty(getenv('WEBPCONVERT_WPC_API_URL'))) {
            $this->addToAssertionCount(1);
            return;
        }

        $source = $this->getImagePath('test.png');
        $options = [
            'api-version' => 1,
            'crypt-api-key-in-transfer' => true,
            'lossless' => true,
        ];

        $this->assertTrue(self::tryThis($this, $source, $options));
    }

    public function testApi2()
    {
        if (empty(getenv('WEBPCONVERT_WPC_API_URL'))) {
            $this->addToAssertionCount(1);
            return;
        }

        $source = $this->getImagePath('test.png');
        $options = [
            'api-version' => 2,
            'crypt-api-key-in-transfer' => true,
            'lossless' => true,
        ];

        $this->assertTrue(self::tryThis($this, $source, $options));
    }

    public function testWrongSecretButRightUrl()
    {
        if (empty(getenv('WEBPCONVERT_WPC_API_URL'))) {
            return;
        }

        $source = $this->getImagePath('test.png');
        $options = [
            'api-version' => 1,
            'crypt-api-key-in-transfer' => true,
            'api-key' => 'wrong!',
        ];

        $this->expectException(InvalidApiKeyException::class);
        $this->assertTrue(self::tryThis($this, $source, $options));
    }

    public function testBadURL()
    {
        $this->expectException(ConverterNotOperationalException::class);

        Wpc::convert(
            $this->getImagePath('test.png'),
            $this->getImagePath('test.webp'),
            [
                'api-url' => 'badurl!',
                'secret' => 'bad dog!',
            ]
        );
    }

    public function test404()
    {
        //$this->expectException(ConversionFailedException::class);

        try {
            Wpc::convert(
                $this->getImagePath('test.png'),
                $this->getImagePath('test.webp'),
                [
                    'api-url' => 'https://google.com/hello',
                    'secret' => 'bad dog!',
                ]
            );
            $this->fail('Expected an exception');

        } catch (ConversionFailedException $e) {
            // this is expected!
            $this->addToAssertionCount(1);

            $this->assertMatchesRegularExpression2('#we got a 404 response#', $e->getMessage());
        }

    }

    public function testUnexpectedResponse()
    {
        //$this->expectException(ConversionFailedException::class);

        try {
            Wpc::convert(
                $this->getImagePath('test.png'),
                $this->getImagePath('test.webp'),
                [
                    'api-url' => 'https://www.google.com/',
                    'secret' => 'bad dog!',
                ]
            );
            $this->fail('Expected an exception');

        } catch (ConversionFailedException $e) {
            // this is expected!
            $this->addToAssertionCount(1);

            $this->assertMatchesRegularExpression2('#We did not receive an image#', $e->getMessage());
        }
    }

    public function testPublicIpCheck()
    {
        $wpcExposer = new WpcExposer(Wpc::createInstance(
            $this->getImagePath('test.png'),
            $this->getImagePath('test.webp')
        ));

        // Urls that hold an IP require no lookup, so they can be checked without touching dns
        $this->assertEquals(['8.8.8.8'], $wpcExposer->getPublicIpsOfUrl('https://8.8.8.8/wpc.php'));
        $this->assertEquals(
            ['2606:4700::1111'],
            $wpcExposer->getPublicIpsOfUrl('https://[2606:4700::1111]/wpc.php')
        );
        $this->assertEquals([], $wpcExposer->getPublicIpsOfUrl('https://127.0.0.1/wpc.php'));
        $this->assertEquals([], $wpcExposer->getPublicIpsOfUrl('https://192.168.0.1/wpc.php'));
        $this->assertEquals([], $wpcExposer->getPublicIpsOfUrl('https://[::1]/wpc.php'));
        $this->assertEquals([], $wpcExposer->getPublicIpsOfUrl('https://localhost/wpc.php'));

        // Ranges that PHP accepts, but which are not globally routable
        $this->assertEquals([], $wpcExposer->getPublicIpsOfUrl('https://100.64.0.1/wpc.php'));
        $this->assertEquals([], $wpcExposer->getPublicIpsOfUrl('https://198.18.0.1/wpc.php'));
        $this->assertEquals([], $wpcExposer->getPublicIpsOfUrl('https://192.0.0.1/wpc.php'));
        $this->assertEquals([], $wpcExposer->getPublicIpsOfUrl('https://203.0.113.10/wpc.php'));
        $this->assertEquals([], $wpcExposer->getPublicIpsOfUrl('https://[2001:db8::1]/wpc.php'));
        $this->assertEquals([], $wpcExposer->getPublicIpsOfUrl('https://[2002::1]/wpc.php'));
        $this->assertEquals([], $wpcExposer->getPublicIpsOfUrl('https://[64:ff9b::1]/wpc.php'));
    }

    public function testPublicIpClassification()
    {
        $wpcExposer = new WpcExposer(Wpc::createInstance(
            $this->getImagePath('test.png'),
            $this->getImagePath('test.webp')
        ));

        $nonPublicIps = [
            '0.0.0.0',
            '10.0.0.1',
            '100.64.0.1',
            '127.0.0.1',
            '169.254.169.254',
            '172.16.0.1',
            '192.0.0.1',
            '192.0.2.1',
            '192.88.99.1',
            '192.168.0.1',
            '198.18.0.1',
            '198.51.100.1',
            '203.0.113.10',
            '224.0.0.1',
            '240.0.0.1',
            '::',
            '::1',
            '::ffff:127.0.0.1',
            '64:ff9b::1',
            '100::1',
            '2001::1',
            '2001:1::1',
            '2001:2::1',
            '2001:10::1',
            '2001:20::1',
            '2001:db8::1',
            '2002::1',
            '3fff::1',
            'fc00::1',
            'fd00::1',
            'fe80::1',
            'fec0::1',
            'ff02::1',
        ];

        foreach ($nonPublicIps as $ip) {
            $host = (strpos($ip, ':') !== false) ? '[' . $ip . ']' : $ip;
            $this->assertEquals(
                [],
                $wpcExposer->getPublicIpsOfUrl('https://' . $host . '/wpc.php'),
                $ip . ' should be rejected'
            );
        }

        $publicIps = [
            '1.1.1.1',
            '8.8.8.8',
            '93.184.216.34',
            '2606:4700::1111',
            '2001:4860:4860::8888',
        ];

        foreach ($publicIps as $ip) {
            $host = (strpos($ip, ':') !== false) ? '[' . $ip . ']' : $ip;
            $this->assertEquals(
                [$ip],
                $wpcExposer->getPublicIpsOfUrl('https://' . $host . '/wpc.php'),
                $ip . ' should be accepted'
            );
        }
    }

    public function testDnsPinning()
    {
        $wpcExposer = new WpcExposer(Wpc::createInstance(
            $this->getImagePath('test.png'),
            $this->getImagePath('test.webp')
        ));

        // The host is pinned to the checked IPs, on the port that the request will use
        $this->assertEquals(
            ['example.com:443:8.8.8.8'],
            $wpcExposer->createResolveOption('https://example.com/wpc.php', ['8.8.8.8'])
        );
        $this->assertEquals(
            ['example.com:80:8.8.8.8'],
            $wpcExposer->createResolveOption('http://example.com/wpc.php', ['8.8.8.8'])
        );
        $this->assertEquals(
            ['example.com:8080:8.8.8.8'],
            $wpcExposer->createResolveOption('https://example.com:8080/wpc.php', ['8.8.8.8'])
        );

        // All the checked IPs are pinned, so curl can move on to the next, if one is unreachable
        $this->assertEquals(
            ['example.com:443:8.8.8.8,2606:4700::1111'],
            $wpcExposer->createResolveOption(
                'https://example.com/wpc.php',
                ['8.8.8.8', '2606:4700::1111']
            )
        );

        // There is nothing to pin, when there are no IPs, or when the url requires no lookup
        $this->assertEquals([], $wpcExposer->createResolveOption('https://example.com/wpc.php', []));
        $this->assertEquals(
            [],
            $wpcExposer->createResolveOption('https://8.8.8.8/wpc.php', ['8.8.8.8'])
        );

        // That includes IPv6 literals, which parse_url() keeps within [brackets]
        $this->assertEquals(
            [],
            $wpcExposer->createResolveOption('https://[2606:4700::1111]/wpc.php', ['2606:4700::1111'])
        );
    }

    public function testPinningRequiresResolveOption()
    {
        // An url that holds an IP requires no lookup, so these need no dns. The IPv6 literal
        // checks that the brackets from parse_url() are stripped before the public check.
        $urls = [
            'https://8.8.8.8/wpc.php',
            'https://[2606:4700::1111]/wpc.php',
        ];

        foreach ($urls as $url) {
            $wpc = Wpc::createInstance(
                $this->getImagePath('test.png'),
                $this->getImagePath('test.webp'),
                [
                    'api-url' => $url,
                    'require-public-ip' => true,
                ]
            );

            // Without CURLOPT_RESOLVE there is no way to pin, so the converter must report itself
            // as not operational, rather than sending an unpinned request
            if (!defined('CURLOPT_RESOLVE')) {
                try {
                    $wpc->checkOperationality();
                    $this->fail('Expected ConverterNotOperationalException for ' . $url);
                } catch (ConverterNotOperationalException $e) {
                    $this->addToAssertionCount(1);
                }
                continue;
            }

            // Here it is available, so the option must not stand in the way
            $wpc->checkOperationality();
            $this->addToAssertionCount(1);
        }
    }

    public function testIpsToPin()
    {
        $wpcExposer = new WpcExposer(Wpc::createInstance(
            $this->getImagePath('test.png'),
            $this->getImagePath('test.webp')
        ));

        $modern = ['version' => '8.5.0', 'features' => CURL_VERSION_IPV6];
        $modernWithoutIpv6 = ['version' => '8.5.0', 'features' => 0];
        $old = ['version' => '7.58.0', 'features' => CURL_VERSION_IPV6];
        $oldWithoutIpv6 = ['version' => '7.58.0', 'features' => 0];

        // Modern libcurl pins all the checked IPs
        $this->assertEquals(
            ['8.8.8.8', '2606:4700::1111'],
            $wpcExposer->getIpsToPin(['8.8.8.8', '2606:4700::1111'], $modern)
        );

        // libcurl built without IPv6 cannot pin an AAAA address
        $this->assertEquals(
            ['8.8.8.8'],
            $wpcExposer->getIpsToPin(['8.8.8.8', '2606:4700::1111'], $modernWithoutIpv6)
        );
        $this->assertEquals(
            [],
            $wpcExposer->getIpsToPin(['2606:4700::1111'], $modernWithoutIpv6)
        );

        // Before 7.59.0 only one address can be pinned, and IPv4 is preferred
        $this->assertEquals(
            ['8.8.8.8'],
            $wpcExposer->getIpsToPin(['2606:4700::1111', '8.8.8.8'], $old)
        );
        $this->assertEquals(
            ['8.8.8.8'],
            $wpcExposer->getIpsToPin(['2606:4700::1111', '8.8.8.8'], $oldWithoutIpv6)
        );

        // Nothing usable remains when the only address is an AAAA on a build without IPv6
        $this->assertEquals(
            [],
            $wpcExposer->getIpsToPin(['2606:4700::1111'], $oldWithoutIpv6)
        );
    }

    public function testCheckOperationalityRejectsNonPublicIp()
    {
        $urls = [
            'https://127.0.0.1/wpc.php',
            'https://192.168.0.1/wpc.php',
            'https://100.64.0.1/wpc.php',
            'https://203.0.113.10/wpc.php',
            'https://[::1]/wpc.php',
            'https://[2002::1]/wpc.php',
        ];

        foreach ($urls as $url) {
            $wpc = Wpc::createInstance(
                $this->getImagePath('test.png'),
                $this->getImagePath('test.webp'),
                [
                    'api-url' => $url,
                    'require-public-ip' => true,
                ]
            );

            try {
                $wpc->checkOperationality();
                $this->fail('Expected ConverterNotOperationalException for ' . $url);
            } catch (ConverterNotOperationalException $e) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testPinningWithoutUsableIpFailsClosed()
    {
        if (!extension_loaded('curl')) {
            $this->markTestSkipped('The curl extension is not available');
        }

        $wpc = Wpc::createInstance(
            $this->getImagePath('test.png'),
            $this->getImagePath('test.webp'),
            [
                'api-url' => 'https://example.com/wpc.php',
                'require-public-ip' => true,
            ]
        );

        // checkOperationality() has not stored any IPs. Without a pin, the request must not be sent.
        $wpcExposer = new WpcExposer($wpc);
        $this->expectException(ConverterNotOperationalException::class);
        $wpcExposer->doActualConvert();
    }


/*
    HMM.. Apparently wpc can't handle much stress.
    The runAllConvertTests often results in an error like this:

    'WPC failed converting image: "unable to open image '../conversions/80c80b20834edd62456fe9e6da4d24d64be51dc1.jpg': No such file or directory @ error/blob.c/OpenBlob/3489"'

    public function testApi0()
    {
        if (!empty(getenv('WEBPCONVERT_WPC_API_URL_API0'))) {
            ConverterTestHelper::runAllConvertTests($this, 'Wpc', [
                'api-version' => 0,
                'api-url' => getenv('WEBPCONVERT_WPC_API_URL_API0')
            ]);
        }
    }

    public function testApi1()
    {
        if (empty(getenv('WEBPCONVERT_WPC_API_URL')) || empty(getenv('WEBPCONVERT_WPC_API_KEY'))) {
            return;
        }

        ConverterTestHelper::runAllConvertTests($this, 'Wpc', [
            'api-version' => 1,
            'crypt-api-key-in-transfer' => true
        ]);

        // TODO: Also test without crypt
    }
*/

/*
    public function testMissingURL()
    {
        $this->expectException(ConverterNotOperationalException::class);

        Wpc::convert($this->imageDir . '/test.png', $this->imageDir . '/test.webp', [
            'api-url' => '',
            'secret' => 'bad dog!',
        ]);
    }*/


/*
    public function testWrongSecretButRightUrl()
    {
        if (empty(getenv('WEBPCONVERT_WPC_API_URL'))) {
            return;
        }

        $this->expectException(InvalidApiKeyException::class);

        Wpc::convert($this->imageDir . '/test.png', $this->imageDir . '/test.webp', [
            'api-version' => 0,
            'api-url' => getenv('WEBPCONVERT_WPC_API_URL'),
            'secret' => 'purposely-wrong-secret!'
        ]);
    }

    public function testBadURL()
    {
        $this->expectException(ConverterNotOperationalException::class);

        Wpc::convert($this->imageDir . '/test.png', $this->imageDir . '/test.webp', [
            'api-url' => 'badurl!',
            'secret' => 'bad dog!',
        ]);
    }*/

}
