<?php

namespace WebPConvert\Convert\Converters;

use WebPConvert\Convert\Converters\AbstractConverter;
use WebPConvert\Convert\Converters\ConverterTraits\CloudConverterTrait;
use WebPConvert\Convert\Converters\ConverterTraits\CurlTrait;
use WebPConvert\Convert\Converters\ConverterTraits\EncodingAutoTrait;
use WebPConvert\Convert\Exceptions\ConversionFailedException;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperationalException;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperational\SystemRequirementsNotMetException;
use WebPConvert\Convert\Exceptions\ConversionFailed\ConverterNotOperational\InvalidApiKeyException;
use WebPConvert\Options\BooleanOption;
use WebPConvert\Options\IntegerOption;
use WebPConvert\Options\SensitiveStringOption;
use WebPConvert\Options\OptionFactory;

/**
 * Convert images to webp using Wpc (a cloud converter based on WebP Convert).
 *
 * @package    WebPConvert
 * @author     Bjørn Rosell <it@rosell.dk>
 * @since      Class available since Release 2.0.0
 */
class Wpc extends AbstractConverter
{
    use CloudConverterTrait;
    use CurlTrait;
    use EncodingAutoTrait;

    /**
     * IPs that the api url resolved to, back when it was validated in ::checkOperationality()
     *
     * Only used when the "require-public-ip" option is enabled.
     *
     * @var string[]
     */
    private $publicIpsOfApiUrl = [];

    /**
     * IPv4 ranges that are not globally routable
     *
     * This is not the same as "private or reserved according to PHP". For example, CGNAT
     * (100.64.0.0/10) and the benchmarking range (198.18.0.0/15) are accepted by
     * FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE.
     *
     * @var array
     */
    private static $nonPublicIpv4Ranges = [
        ['0.0.0.0', 8],
        ['10.0.0.0', 8],
        ['100.64.0.0', 10],
        ['127.0.0.0', 8],
        ['169.254.0.0', 16],
        ['172.16.0.0', 12],
        ['192.0.0.0', 24],
        ['192.0.2.0', 24],
        ['192.88.99.0', 24],
        ['192.168.0.0', 16],
        ['198.18.0.0', 15],
        ['198.51.100.0', 24],
        ['203.0.113.0', 24],
        ['224.0.0.0', 4],
        ['240.0.0.0', 4],
    ];

    /**
     * IPv6 ranges that are not globally routable
     *
     * @var array
     */
    private static $nonPublicIpv6Ranges = [
        ['::', 128],
        ['::1', 128],
        ['::ffff:0:0', 96],
        ['64:ff9b::', 96],
        ['64:ff9b:1::', 48],
        ['100::', 64],
        ['2001::', 23],
        ['2001:db8::', 32],
        ['2002::', 16],
        ['3fff::', 20],
        ['fc00::', 7],
        ['fe80::', 10],
        ['fec0::', 10],
        ['ff00::', 8],
    ];

    protected function getUnsupportedDefaultOptions()
    {
        return [];
    }

    public function getUniqueOptions($imageType)
    {
        return OptionFactory::createOptions([
            ['api-key', 'string', [
               'title' => 'API key',
               'description' => 'The API key is set up on the remote. Copy that.',
               'default' => '',
               'sensitive' => true,
               'ui' => [
                   'component' => 'password',
                   'advanced' => false,
                   'display' => "option('wpc-api-version') != 0"
               ]
            ]],
            ['secret', 'string', [
               'title' => 'Secret',
               'description' => '',
               'default' => '',
               'sensitive' => true,
               'ui' => [
                   'component' => 'password',
                   'advanced' => false,
                   'display' => "option('wpc-api-version') == 0"
               ]
            ]],
            ['api-url', 'string', [
               'title' => 'API url',
               'description' => 'The endpoint of the web service. Copy it from the remote setup',
               'default' => '',
               'sensitive' => true,
               'ui' => [
                   'component' => 'password',
                   'advanced' => false,
               ]
            ]],
            ['api-version', 'int', [
               'title' => 'API version',
               'description' =>
                    'Refers to the major version of Wpc. ' .
                    'It is probably 2, as it is a long time since 2.0 was released',
               'default' => 2,
               'minimum' => 0,
               'maximum' => 2,
               'ui' => [
                   'component' => 'select',
                   'advanced' => false,
                   'options' => [0, 1, 2],
               ]
            ]],
            ['crypt-api-key-in-transfer', 'boolean', [
               'title' => 'Crypt API key in transfer',
               'description' =>
                  'If checked, the api key will be crypted in requests. ' .
                  'Crypting the api-key protects it from being stolen during transfer',
               'default' => false,
               'ui' => [
                   'component' => 'checkbox',
                   'advanced' => true,
                   'display' => "option('wpc-api-version') >= 1"
               ]
            ]],
            ['require-public-ip', 'boolean', [
              'title' => 'Require public IP',
              'description' =>
                 'If enabled, private IPs will be rejected. A DNS lookup is performed to ' .
                 'get the IP, in order to settle if its public. So it brings some overhead, ' .
                 'although it is small compared to an image conversion',
              'default' => false,
              'ui' => [
                  'component' => 'checkbox',
                  'advanced' => true,
              ]
            ]],
        ]);

        /*return [
            new SensitiveStringOption('api-key', ''),
            new SensitiveStringOption('secret', ''),
            new SensitiveStringOption('api-url', ''),
            new SensitiveStringOption('url', ''),       // DO NOT USE. Only here to keep the protection
            new IntegerOption('api-version', 2, 0, 2),
            new BooleanOption('crypt-api-key-in-transfer', false)  // new in api v.1
        ];*/
    }

    public function supportsLossless()
    {
        return ($this->options['api-version'] >= 2);
    }

    public function passOnEncodingAuto()
    {
        // We could make this configurable. But I guess passing it on is always to be preferred
        // for api >= 2.
        return ($this->options['api-version'] >= 2);
    }

    private static function createRandomSaltForBlowfish()
    {
        $salt = '';
        $validCharsForSalt = array_merge(
            range('A', 'Z'),
            range('a', 'z'),
            range('0', '9'),
            ['.', '/']
        );

        for ($i = 0; $i < 22; $i++) {
            $salt .= $validCharsForSalt[array_rand($validCharsForSalt)];
        }
        return $salt;
    }

    /**
     * Get api key from options or environment variable
     *
     * @return string  api key or empty string if none is set
     */
    private function getApiKey()
    {
        if ($this->options['api-version'] == 0) {
            if (!empty($this->options['secret'])) {
                return $this->options['secret'];
            }
        } elseif ($this->options['api-version'] >= 1) {
            if (!empty($this->options['api-key'])) {
                return $this->options['api-key'];
            }
        }
        if (defined('WEBPCONVERT_WPC_API_KEY')) {
            return constant('WEBPCONVERT_WPC_API_KEY');
        }
        if (!empty(getenv('WEBPCONVERT_WPC_API_KEY'))) {
            return getenv('WEBPCONVERT_WPC_API_KEY');
        }
        return '';
    }

    /**
     * Get url from options or environment variable
     *
     * @return string  URL to WPC or empty string if none is set
     */
    private function getApiUrl()
    {
        if (!empty($this->options['api-url'])) {
            return $this->options['api-url'];
        }
        if (defined('WEBPCONVERT_WPC_API_URL')) {
            return constant('WEBPCONVERT_WPC_API_URL');
        }
        if (!empty(getenv('WEBPCONVERT_WPC_API_URL'))) {
            return getenv('WEBPCONVERT_WPC_API_URL');
        }
        return '';
    }

    /**
     * Check if an IP is globally routable
     *
     * filter_var() with FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE is not enough for
     * an option named "require-public-ip": it accepts for example CGNAT (100.64.0.0/10), the
     * benchmarking range (198.18.0.0/15) and the 6to4 and NAT64 IPv6 ranges.
     *
     * @param string $ip
     * @return bool
     */
    private static function isPublicIp($ip)
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            $ranges = self::$nonPublicIpv4Ranges;
        } elseif (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $ranges = self::$nonPublicIpv6Ranges;
        } else {
            return false;
        }

        foreach ($ranges as $range) {
            if (self::isIpInRange($ip, $range[0], $range[1])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Check if an IP is inside a CIDR range
     *
     * The comparison is done on the binary form, so it also works on 32 bit PHP and does not
     * depend on ip2long()'s sign handling.
     *
     * @param string $ip
     * @param string $range
     * @param int    $prefixLength
     * @return bool
     */
    private static function isIpInRange($ip, $range, $prefixLength)
    {
        $ipBinary = inet_pton($ip);
        $rangeBinary = inet_pton($range);

        if ($ipBinary === false || $rangeBinary === false || strlen($ipBinary) !== strlen($rangeBinary)) {
            return false;
        }

        $wholeBytes = (int) floor($prefixLength / 8);
        $remainingBits = $prefixLength % 8;

        if ($wholeBytes > 0 && substr($ipBinary, 0, $wholeBytes) !== substr($rangeBinary, 0, $wholeBytes)) {
            return false;
        }

        if ($remainingBits === 0) {
            return true;
        }

        $mask = (0xff << (8 - $remainingBits)) & 0xff;

        return (ord($ipBinary[$wholeBytes]) & $mask) === (ord($rangeBinary[$wholeBytes]) & $mask);
    }

    /**
     * Remove the brackets that parse_url() keeps around IPv6 literals
     *
     * @param string $host
     * @return string
     */
    private static function normalizeHost($host)
    {
        if (substr($host, 0, 1) === '[' && substr($host, -1) === ']') {
            return substr($host, 1, -1);
        }

        return $host;
    }

    /**
     * Get the host of an url, without the brackets around IPv6 literals
     *
     * @param string $url
     * @return string|null
     */
    private static function getHostOfUrl($url)
    {
        $host = parse_url($url, PHP_URL_HOST);

        if ($host === false || $host === null || $host === '') {
            return null;
        }

        return self::normalizeHost($host);
    }

    /**
     * Check if an url needs a DNS lookup (ie it does not hold an IP)
     *
     * @param string $url
     * @return bool
     */
    private static function urlNeedsLookup($url)
    {
        $host = self::getHostOfUrl($url);

        return ($host !== null) && (filter_var($host, FILTER_VALIDATE_IP) === false);
    }

    /**
     * Resolve a URL to its IP addresses
     *
     * @param string $url
     * @return array
     */
    private static function urlToIps($url)
    {
        $host = self::getHostOfUrl($url);

        if ($host === null) {
            return [];
        }

        // URL already contains an IP
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }

        $records = dns_get_record($host, DNS_A | DNS_AAAA);

        if ($records === false) {
            return [];
        }

        $ips = [];

        foreach ($records as $record) {
            if (isset($record['ip'])) {
                $ips[] = $record['ip'];
            }

            if (isset($record['ipv6'])) {
                $ips[] = $record['ipv6'];
            }
        }

        return array_unique($ips);
    }

    /**
     * Get the IPs that an url resolves to - but only if they are all public.
     *
     * @param  string  $url
     *
     * @return string[]  the IPs of the url, or an empty array, if the url does not
     *                   exclusively resolve to public IPs
     */
    private static function getPublicIpsOfUrl($url)
    {
        $host = self::getHostOfUrl($url);

        if ($host === null) {
            return [];
        }

        if (strcasecmp($host, 'localhost') === 0) {
            return [];
        }

        $ips = self::urlToIps($url);

        if (empty($ips)) {
            return [];
        }

        foreach ($ips as $ip) {
            if (!self::isPublicIp($ip)) {
                return [];
            }
        }

        return $ips;
    }

    /**
     * Create a CURLOPT_RESOLVE option, which pins the host of an url to a set of IPs.
     *
     * @param  string    $url  the url that the IPs were looked up from
     * @param  string[]  $ips  the IPs to pin the host of the url to
     *
     * @return string[]  value for CURLOPT_RESOLVE - or an empty array, when there is nothing
     *                   to pin (no IPs supplied, or an url that needs no lookup)
     */
    private static function createResolveOption($url, $ips)
    {
        if (empty($ips)) {
            return [];
        }

        $parts = parse_url($url);

        if (!isset($parts['scheme']) || !isset($parts['host'])) {
            return [];
        }

        $host = self::normalizeHost($parts['host']);

        // An url that already holds an IP is not looked up, so there is nothing to pin
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [];
        }

        if (isset($parts['port'])) {
            $port = $parts['port'];
        } else {
            $port = (strtolower($parts['scheme']) === 'https' ? 443 : 80);
        }

        // IPv6 addresses are written bare, not within [brackets]. libcurl accepts both, but the
        // brackets are only accepted from 7.57.0, and an entry it cannot parse is skipped, which
        // would leave the request unpinned on the older versions that we do support here.
        return [$host . ':' . $port . ':' . implode(',', $ips)];
    }

    /**
     * Get the checked IPs that the current libcurl can pin
     *
     * libcurl builds without IPv6 support ignore addresses containing ":". An entry with an
     * unparsable address is skipped (and on libcurl below 7.59.0, the whole entry is), which
     * would leave the request unpinned. Such addresses are therefore left out, and the caller
     * refuses to send the request if nothing usable remains.
     *
     * @param  string[]  $ips          the IPs that were validated
     * @param  array     $curlVersion  result of curl_version()
     *
     * @return string[]  the IPs to pin, or an empty array if none can be pinned
     */
    private static function getIpsToPin($ips, $curlVersion)
    {
        $supportsIpv6 = isset($curlVersion['features']) &&
            ($curlVersion['features'] & CURL_VERSION_IPV6);

        $usableIps = [];

        foreach ($ips as $ip) {
            if (!$supportsIpv6 && (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false)) {
                continue;
            }

            $usableIps[] = $ip;
        }

        // Pinning several IPs in one CURLOPT_RESOLVE entry requires libcurl 7.59.0. Older
        // versions cannot parse such an entry and silently skip it, so pin one IP only.
        if (!isset($curlVersion['version']) || version_compare($curlVersion['version'], '7.59.0', '<')) {
            // Prefer IPv4. dns_get_record() is not guaranteed to return A before AAAA.
            foreach ($usableIps as $ip) {
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
                    return [$ip];
                }
            }

            return empty($usableIps) ? [] : [$usableIps[0]];
        }

        return $usableIps;
    }

    /**
     * Check operationality of Wpc converter.
     *
     * @throws SystemRequirementsNotMetException  if system requirements are not met (curl)
     * @throws ConverterNotOperationalException   if key is missing or invalid, or quota has exceeded
     */
    public function checkOperationality()
    {
        $options = $this->options;

        $apiVersion = $options['api-version'];

        if ($this->getApiUrl() == '') {
            if (isset($this->options['url']) && ($this->options['url'] != '')) {
                throw new ConverterNotOperationalException(
                    'The "url" option has been renamed to "api-url" in webp-convert 2.0. ' .
                    'You must change the configuration accordingly.'
                );
            }
            throw new ConverterNotOperationalException(
                'Missing URL. You must install Webp Convert Cloud Service on a server, ' .
                'or the WebP Express plugin for Wordpress - and supply the url.'
            );
        }

        $parts = parse_url($this->getApiUrl());
        if (!isset($parts['scheme']) || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)) {
            throw new ConverterNotOperationalException('API URL must use HTTP or HTTPS');
        }

        if ($options['require-public-ip']) {
            // The curl checks used to run at the end of this method. Run them first, so a missing
            // curl extension is reported as such, rather than as a missing CURLOPT_RESOLVE.
            $this->checkOperationalityForCurlTrait();

            if (!defined('CURLOPT_RESOLVE')) {
                throw new ConverterNotOperationalException(
                    'Configured to require a public IP. ' .
                    'That requires pinning the connection to the checked IP, ' .
                    'which is not available on your current setup (it needs libcurl 7.21.3).'
                );
            }

            $this->publicIpsOfApiUrl = self::getPublicIpsOfUrl($this->getApiUrl());

            if (empty($this->publicIpsOfApiUrl)) {
                throw new ConverterNotOperationalException(
                    'API URL must resolve to a globally routable IP ' .
                    '(as WPC has been configured to require a public IP)'
                );
            }

            // Fail closed if none of the validated IPs can be pinned on this setup. For example,
            // a host with only AAAA records cannot be pinned by a libcurl built without IPv6.
            if (self::urlNeedsLookup($this->getApiUrl()) &&
                empty(self::getIpsToPin($this->publicIpsOfApiUrl, curl_version()))) {
                throw new ConverterNotOperationalException(
                    'Configured to require a public IP, but the API URL resolves to addresses ' .
                    'that cannot be pinned on your current setup. The request would not be sent ' .
                    'to a checked IP.'
                );
            }
        }

        if ($apiVersion == 0) {
            if (!empty($this->getApiKey())) {
                // if secret is set, we need md5() and md5_file() functions
                if (!function_exists('md5')) {
                    throw new ConverterNotOperationalException(
                        'A secret has been set, which requires us to create a md5 hash from the secret and the file ' .
                        'contents. ' .
                        'But the required md5() PHP function is not available.'
                    );
                }
                if (!function_exists('md5_file')) {
                    throw new ConverterNotOperationalException(
                        'A secret has been set, which requires us to create a md5 hash from the secret and the file ' .
                        'contents. But the required md5_file() PHP function is not available.'
                    );
                }
            }
        } else {
            if ($options['crypt-api-key-in-transfer']) {
                if (!function_exists('crypt')) {
                    throw new ConverterNotOperationalException(
                        'Configured to crypt the api-key, but crypt() function is not available.'
                    );
                }

                if (!defined('CRYPT_BLOWFISH')) {
                    throw new ConverterNotOperationalException(
                        'Configured to crypt the api-key. ' .
                        'That requires Blowfish encryption, which is not available on your current setup.'
                    );
                }
            }
        }

        // Check for curl requirements
        $this->checkOperationalityForCurlTrait();
    }

    /**
     * Check convertability of Wpc converter.
     *
     * GIF and APNG are rejected outright: the WPC cloud service is itself
     * built on webp-convert, and no released version of it supports GIF or
     * preserves APNG animation - sending one would only fail on the remote
     * end (or worse, lose the animation silently). Rejecting here lets the
     * Stack fall through to the next converter instead. Remove these gates
     * once the cloud service adds support (see
     * rosell-dk/webp-convert-cloud-service).
     *
     * @throws ConversionFailedException  if the source is a GIF or APNG, or if the file
     *                                    exceeds the upload limits (cloud trait)
     */
    public function checkConvertability()
    {
        $this->checkConvertabilityCloudConverterTrait();

        if ($this->getMimeTypeOfSource() == 'image/gif') {
            throw new ConversionFailedException(
                'Wpc does not support converting GIF images yet. ' .
                'The WPC cloud service is built on webp-convert, and current releases of the service ' .
                'do not support GIF. Use another converter for GIF images.'
            );
        }

        // Animated PNG is rejected for the same reason: current releases of
        // the cloud service do not preserve APNG animation (they would at
        // best produce a static first frame). Sending one would only fail on
        // the remote end, or worse, lose the animation silently.
        if ($this->isAnimatedPngSource()) {
            throw new ConversionFailedException(
                'Wpc does not support converting animated PNG (APNG) images yet. ' .
                'The WPC cloud service is built on webp-convert, and current releases of the service ' .
                'do not support APNG. Use another converter for APNG images.'
            );
        }
    }

    private function createOptionsToSend()
    {
        $optionsToSend = $this->options;

        if ($this->isQualityDetectionRequiredButFailing()) {
            // quality was set to "auto", but we could not meassure the quality of the jpeg locally
            // Ask the cloud service to do it, rather than using what we came up with.
            $optionsToSend['quality'] = 'auto';
        } else {
            $optionsToSend['quality'] = $this->getCalculatedQuality();
        }

        // The following are unset for security reasons.
        unset($optionsToSend['converters']);
        unset($optionsToSend['secret']);
        unset($optionsToSend['api-key']);
        unset($optionsToSend['api-url']);

        $apiVersion = $optionsToSend['api-version'];

        if ($apiVersion == 1) {
            // Lossless can be "auto" in api 2, but in api 1 "auto" is not supported
            //unset($optionsToSend['lossless']);
        } elseif ($apiVersion == 2) {
            //unset($optionsToSend['png']);
            //unset($optionsToSend['jpeg']);

            // The following are unset for security reasons.
            unset($optionsToSend['cwebp-command-line-options']);
            unset($optionsToSend['command-line-options']);
        }

        return $optionsToSend;
    }

    private function createPostData()
    {
        $options = $this->options;

        $postData = [
            'file' => curl_file_create($this->source),
            'options' => json_encode($this->createOptionsToSend()),
            'servername' => (isset($_SERVER['SERVER_NAME']) ? $_SERVER['SERVER_NAME'] : '')
        ];

        $apiVersion = $options['api-version'];

        $apiKey = $this->getApiKey();

        if ($apiVersion == 0) {
            $postData['hash'] = md5(md5_file($this->source) . $apiKey);
        } else {
            //$this->logLn('api key: ' . $apiKey);

            if ($options['crypt-api-key-in-transfer']) {
                $salt = self::createRandomSaltForBlowfish();
                $postData['salt'] = $salt;

                // Strip off the first 28 characters (the first 6 are always "$2y$10$". The next 22 is the salt)
                $postData['api-key-crypted'] = substr(crypt($apiKey, '$2y$10$' . $salt . '$'), 28);
            } else {
                $postData['api-key'] = $apiKey;
            }
        }
        return $postData;
    }

    protected function doActualConvert()
    {
        $ch = self::initCurl();
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);

        if ($this->options['require-public-ip']) {
            // A proxy resolves the host itself and connects on our behalf, so the request would
            // not go to a checked IP at all, and the pinning below would have no effect. libcurl
            // takes a proxy from the environment (http_proxy and friends) unless it is told not
            // to, and an empty string is how it is told not to.
            curl_setopt($ch, CURLOPT_PROXY, '');

            $apiUrl = $this->getApiUrl();

            // An url that holds an IP is not looked up, so there is nothing to pin.
            if (self::urlNeedsLookup($apiUrl)) {
                $ips = self::getIpsToPin($this->publicIpsOfApiUrl, curl_version());

                // Connect to the IPs that ::checkOperationality() validated, rather than looking
                // the host up again. A second lookup can return a private IP, even though the
                // first did not (dns rebinding). The url is passed on unchanged, so the Host
                // header and the TLS SNI are unaffected.
                $resolve = self::createResolveOption($apiUrl, $ips);

                // Fail closed: if the connection cannot be pinned, do not send the request.
                if (empty($resolve) || !curl_setopt($ch, CURLOPT_RESOLVE, $resolve)) {
                    self::closeCurl($ch);
                    throw new ConverterNotOperationalException(
                        'Configured to require a public IP, but the connection could not be ' .
                        'pinned to the checked IP. The request was not sent.'
                    );
                }
            }
        }

        //$this->logLn('api url: ' . $this->getApiUrl());

        curl_setopt_array($ch, [
            CURLOPT_URL => $this->getApiUrl(),
            CURLOPT_POST => 1,
            CURLOPT_POSTFIELDS => $this->createPostData(),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => false
        ]);

        $response = curl_exec($ch);
        if (curl_errno($ch)) {
            $this->logLn('Curl error: ', 'bold');
            $this->logLn(curl_error($ch));
            throw new ConverterNotOperationalException('Curl error:');
        }

        // Check if we got a 404
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($httpCode == 404) {
            self::closeCurl($ch);
            throw new ConversionFailedException(
                'WPC was not found at the specified URL - we got a 404 response.'
            );
        }

        // Check for empty response
        if (empty($response)) {
            throw new ConversionFailedException(
                'Error: Unexpected result. We got nothing back. ' .
                    'HTTP CODE: ' . $httpCode . '. ' .
                    'Content type:' . curl_getinfo($ch, CURLINFO_CONTENT_TYPE)
            );
        };

        // The WPC cloud service either returns an image or an error message
        // Images has application/octet-stream.
        // Verify that we got an image back.
        if (curl_getinfo($ch, CURLINFO_CONTENT_TYPE) != 'application/octet-stream') {
            self::closeCurl($ch);

            if (substr($response, 0, 1) == '{') {
                $responseObj = json_decode($response, true);
                if (isset($responseObj['errorCode'])) {
                    switch ($responseObj['errorCode']) {
                        case 0:
                            throw new ConverterNotOperationalException(
                                'There are problems with the server setup: "' .
                                $responseObj['errorMessage'] . '"'
                            );
                        case 1:
                            throw new InvalidApiKeyException(
                                'Access denied. ' . $responseObj['errorMessage']
                            );
                        default:
                            throw new ConversionFailedException(
                                'Conversion failed: "' . $responseObj['errorMessage'] . '"'
                            );
                    }
                }
            }

            // WPC 0.1 returns 'failed![error messag]' when conversion fails. Handle that.
            if (substr($response, 0, 7) == 'failed!') {
                throw new ConversionFailedException(
                    'WPC failed converting image: "' . substr($response, 7) . '"'
                );
            }

            $this->logLn('Bummer, we did not receive an image');
            $this->log('What we received starts with: "');
            $this->logLn(
                str_replace("\r", '', str_replace("\n", '', htmlentities(substr($response, 0, 400)))) . '..."'
            );

            throw new ConversionFailedException('Unexpected result. We did not receive an image but something else.');
            //throw new ConverterNotOperationalException($response);
        }

        $success = file_put_contents($this->destination, $response);
        self::closeCurl($ch);

        if (!$success) {
            throw new ConversionFailedException('Error saving file. Check file permissions');
        }
    }
}
