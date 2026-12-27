<?php

namespace WebPConvert\Convert\Helpers;

use ExecWithFallback\ExecWithFallback;
use LocateBinaries\LocateBinaries;

use WebPConvert\Convert\Exceptions\ConversionFailedException;
use WebPConvert\Loggers\BaseLogger;

/**
 * Locates libwebp binaries (cwebp and gif2webp) for the Cwebp converter.
 *
 * Encapsulates everything that is the same for both binaries: discovery via a
 * configured path (constant/environment variable), a plain command call, PATH
 * discovery, common system paths and the precompiled binaries supplied with
 * the library, as well as version detection and supplied-binary checks.
 *
 * @package    WebPConvert
 * @author     Bjørn Rosell <it@rosell.dk>
 */
class LibwebpBinaryLocator
{
    /** @var BaseLogger|null */
    private $logger;

    /** @var array Merged converter options */
    private $options;

    /**
     * @param BaseLogger|null $logger  Logger to write to (optional)
     * @param array           $options Merged converter options (discovery toggles etc.)
     */
    public function __construct($logger = null, $options = [])
    {
        $this->logger = $logger;
        $this->options = $options;
    }

    private function log($msg, $style = '')
    {
        if (isset($this->logger)) {
            $this->logger->log($msg, $style);
        }
    }

    private function logLn($msg, $style = '')
    {
        if (isset($this->logger)) {
            $this->logger->logLn($msg, $style);
        }
    }

    public static function startTimer()
    {
        if (function_exists('microtime')) {
            return microtime(true);
        } else {
            return 0;
        }
    }

    public static function readTimer($startTime)
    {
        if (function_exists('microtime')) {
            return microtime(true) - $startTime;
        } else {
            return 0;
        }
    }

    public static function getTimeStr($startTime, $pre = ' (spent ', $post = ')')
    {
        if (function_exists('microtime')) {
            $ms = round(self::readTimer($startTime) * 1000);
            return $pre . $ms . ' ms' . $post;
        } else {
            return '';
        }
    }

    public function logTimeSpent($startTime, $pre = 'Spent: ')
    {
        if (function_exists('microtime')) {
            $ms = round(self::readTimer($startTime) * 1000);
            $this->logLn($pre . $ms . ' ms');
        }
    }

    /**
     * Use "escapeshellarg()" on all arguments in a commandline string of options.
     *
     * For example, passing '-sharpness 5 -crop 10 10 40 40 -low_memory' will result in:
     *  [
     *    "-sharpness '5'"
     *    "-crop '10' '10' '40' '40'"
     *    "-low_memory"
     *  ]
     *
     * @param  string $commandLineOptions  string which can contain multiple commandline options
     * @return array  Array of command options
     */
    public static function escapeShellArgOnCommandLineOptions($commandLineOptions)
    {
        if (!ctype_print($commandLineOptions)) {
            throw new ConversionFailedException(
                'Non-printable characters are not allowed in the extra command line options'
            );
        }

        if (preg_match('#[^a-zA-Z0-9_\s\-]#', $commandLineOptions)) {
            throw new ConversionFailedException('The extra command line options contains inacceptable characters');
        }

        $cmdOptions = [];
        $arr = explode(' -', ' ' . $commandLineOptions);
        foreach ($arr as $cmdOption) {
            $pos = strpos($cmdOption, ' ');
            $cName = '';
            if (!$pos) {
                $cName = $cmdOption;
                if ($cName == '') {
                    continue;
                }
                $cmdOptions[] = '-' . $cName;
            } else {
                $cName = substr($cmdOption, 0, $pos);
                $cValues = substr($cmdOption, $pos + 1);
                $cValuesArr = explode(' ', $cValues);
                foreach ($cValuesArr as &$cArg) {
                    $cArg = escapeshellarg($cArg);
                }
                $cValues = implode(' ', $cValuesArr);
                $cmdOptions[] = '-' . $cName . ' ' . $cValues;
            }
        }
        return $cmdOptions;
    }

    /**
     * Check the checksum of a supplied binary.
     *
     * @param  string  $binaryFile  Absolute path to the binary
     * @param  string  $hash        Expected sha256 hash
     * @return boolean  True if the checksum matches (or cannot be checked)
     */
    public function checkHashForSuppliedBinary($binaryFile, $hash)
    {
        // File exists, now generate its hash
        // hash_file() is normally available, but it is not always
        // - https://stackoverflow.com/questions/17382712/php-5-3-20-undefined-function-hash
        // If available, validate that hash is correct.

        if (function_exists('hash_file')) {
            $this->logLn(
                'Checking checksum for supplied binary: ' . $binaryFile
            );
            $startHashCheckTime = self::startTimer();

            $binaryHash = hash_file('sha256', $binaryFile);

            if ($binaryHash != $hash) {
                $this->logLn(
                    'Binary checksum of supplied binary is invalid! ' .
                    'Did you transfer with FTP, but not in binary mode? ' .
                    'File:' . $binaryFile . '. ' .
                    'Expected checksum: ' . $hash . '. ' .
                    'Actual checksum:' . $binaryHash . '.',
                    'bold'
                );
                return false;
            }

            $this->logTimeSpent($startHashCheckTime, 'Checksum test took: ');
        }
        return true;
    }

    /**
     * Ensure a supplied binary is executable.
     *
     * The executable bit can get lost on the way to the host: Composer extracts dist zips
     * without restoring unix permissions, copies made on Windows have no exec bit, and
     * FTP uploads often lose permissions too. Repair the bit when possible, so the
     * converter is self-healing regardless of how the files arrived (see #368).
     *
     * @param  string  $binary  Absolute path to a supplied binary
     */
    public function ensureSuppliedBinaryIsExecutable($binary)
    {
        if (@is_executable($binary)) {
            return;
        }

        if (@is_writable($binary) && @chmod($binary, 0755)) {
            clearstatcache(true, $binary);
            $permissions = @fileperms($binary);
            if (($permissions !== false) && (($permissions & 0111) !== 0)) {
                $this->logLn(
                    'The supplied binary was not executable. ' .
                    'Repaired it by setting permissions to 0755: ' . $binary
                );
                return;
            }
        }

        // Best-effort only: still attempt the execution. is_executable() can be misleading
        // (ie due to open_basedir), and the return code handling will report the failure.
        $this->logLn(
            'Warning: The supplied binary is not executable, and it could not be repaired: ' . $binary . '. ' .
            'Try setting the permissions to 0755 manually. ' .
            'Executing it will probably fail with "Permission denied" (return code 126).',
            'bold'
        );
    }

    /**
     * Get supplied binary info for current OS.
     *
     * @param  array|null  $suppliedBinariesInfo  Entries for this OS (file, hash, version), or null if none
     * @return array  Two arrays.
     *                  First array:  array of files (absolute paths)
     *                  Second array: array of info objects (absolute path, hash and version, filename)
     */
    public function getSuppliedBinaryInfoForCurrentOS($suppliedBinariesInfo)
    {
        $this->log('Checking if we have a supplied precompiled binary for your OS (' . PHP_OS . ')... ');

        if (!isset($suppliedBinariesInfo) || !is_array($suppliedBinariesInfo) || (count($suppliedBinariesInfo) == 0)) {
            $this->logLn('No we dont - not for that OS');
            return [[], []];
        }

        $filesFound = [];
        $info = [];
        $files = $suppliedBinariesInfo;
        if (count($files) == 1) {
            $this->logLn('We do.');
        } else {
            $this->logLn('We do. We in fact have ' . count($files));
        }

        $skipThese = explode(',', $this->options['skip-these-precompiled-binaries']);

        foreach ($files as $i => list($file, $hash, $version)) {
            // The relative path option is resolved relative to the Converters folder,
            // right next to the Binaries folder (as it was when this lived in Cwebp)
            $binaryFile = __DIR__ . '/../Converters/' .
                $this->options['rel-path-to-precompiled-binaries'] . '/' . $file;

            if (in_array($file, $skipThese)) {
                $this->logLn('Skipped: ' . $file . ' (was told to in the "skip-these-precompiled-binaries" option)');
                continue;
            }

            $realPathResult = realpath($binaryFile);
            if ($realPathResult === false) {
                $this->logLn('Supplied binary not found! It ought to be here:' . $binaryFile, 'italic');
                continue;
            }
            $binaryFile = $realPathResult;
            $filesFound[] = $realPathResult;
            $info[] = [$realPathResult, $hash, $version, $file];
        }
        return [$filesFound, $info];
    }

    private function logExecOutput($output)
    {
        if (is_array($output) && count($output) > 0) {
            $this->logLn('');
            $this->logLn('Output:', 'italic');
            foreach ($output as $line) {
                $this->logLn(print_r($line, true));
            }
        }
    }

    private function who()
    {
        ExecWithFallback::exec('whoami 2>&1', $whoOutput, $whoReturnCode);
        if (($whoReturnCode == 0) && (isset($whoOutput[0]))) {
            return 'user: "' . $whoOutput[0] . '"';
        } else {
            return 'the user that the command was run with';
        }
    }

    /**
     * Detect the version of a libwebp binary.
     *
     * @param string $binary  The binary to detect version for (path to the binary or simply its name)
     *
     * @return  string|int  Version string (ie "1.0.2") OR return code, in case of failure
     */
    public function detectVersion($binary)
    {
        $command = $binary . ' -version 2>&1';
        $this->log('- Executing: ' . $command);
        ExecWithFallback::exec($command, $output, $returnCode);

        if ($returnCode == 0) {
            if (isset($output[0])) {
                $this->logLn('. Result: version: *' . $output[0] . '*');
                // cwebp prints just the version number ("1.6.0"), while gif2webp prints
                // "WebP Encoder version: 1.6.0" - extract the version number either way
                if (preg_match('#(\d+\.\d+(?:\.\d+)?)#', $output[0], $matches)) {
                    return $matches[1];
                }
                return $output[0];
            }
        } else {
            $this->log('. Result: ');
            if ($returnCode == 127) {
                $this->logLn(
                    '*Exec failed* (the binary was not found at path: ' . $binary .
                    ', or it had missing library dependencies)'
                );
            } else {
                if ($returnCode == 126) {
                    $this->logLn(
                        '*Exec failed*. ' .
                        'Permission denied (' . $this->who() . ' does not have permission to execute that binary)'
                    );
                } else {
                    $this->logLn(
                        '*Exec failed* (return code: ' . $returnCode . ')'
                    );
                    $this->logExecOutput($output);
                }
            }
            return $returnCode;
        }
        return ''; // Will not happen. Just so phpstan doesn't complain
    }

    /**
     * Check versions for an array of binaries.
     *
     * @param  array  $binaries  array of binaries to detect the version of
     *
     * @return  array  the "detected" key holds working binaries and their version numbers, the
     *                  the "failed" key holds failed binaries and their error codes.
     */
    public function detectVersions($binaries)
    {
        $binariesWithVersions = [];
        $binariesWithFailCodes = [];

        foreach ($binaries as $binary) {
            $versionStringOrFailCode = $this->detectVersion($binary);
            if (gettype($versionStringOrFailCode) == 'string') {
                $binariesWithVersions[$binary] = $versionStringOrFailCode;
            } else {
                $binariesWithFailCodes[$binary] = $versionStringOrFailCode;
            }
        }
        return ['detected' => $binariesWithVersions, 'failed' => $binariesWithFailCodes];
    }

    private function logBinariesFound($binaries, $startTime)
    {
        if (count($binaries) == 0) {
            $this->logLn('Found 0 binaries' . self::getTimeStr($startTime));
        } else {
            $this->logLn('Found ' . count($binaries) . ' binaries' . self::getTimeStr($startTime));
            foreach ($binaries as $binary) {
                $this->logLn('- ' . $binary);
            }
        }
    }

    private function logDiscoverAction($optionName, $description)
    {
        if ($this->options[$optionName]) {
            $this->logLn(
                'Discovering binaries ' . $description . ' ' .
                '(to skip this step, disable the "' . $optionName . '" option)'
            );
        } else {
            $this->logLn(
                'Skipped discovering binaries ' . $description . ' ' .
                '(enable "' . $optionName . '" option if you do not want to skip that step)'
            );
        }
    }

    /**
     * Discover binaries with a given name (ie "cwebp" or "gif2webp").
     *
     * Uses the shared discovery options of the Cwebp converter
     * ("try-cwebp", "try-discovering-cwebp", "try-common-system-paths" and
     * "try-supplied-binary-for-os"), which govern discovery of both binaries.
     *
     * @param  string      $binaryName               Binary name (ie "cwebp")
     * @param  string      $pathConstantName         Constant/environment variable that, when set, overrides discovery
     *                                                 (ie "WEBPCONVERT_CWEBP_PATH")
     * @param  array|null  $suppliedBinariesInfo     Supplied-binary entries for this OS, or null if none
     * @return array  Two arrays: found binaries, and supplied binaries info (see getSuppliedBinaryInfoForCurrentOS)
     */
    public function discoverBinaries($binaryName, $pathConstantName, $suppliedBinariesInfo = null)
    {
        $this->logLn(
            'Looking for ' . $binaryName . ' binaries.'
        );

        $startDiscoveryTime = self::startTimer();

        $binaries = [];

        if (defined($pathConstantName)) {
            $this->logLn($pathConstantName . ' was defined, so using that path and ignoring any other');
            return [[constant($pathConstantName)], [[], []]];
        }
        if (!empty(getenv($pathConstantName))) {
            $this->logLn(
                $pathConstantName . ' environment variable was set, so using that path and ignoring any other'
            );
            return [[getenv($pathConstantName)], [[], []]];
        }

        if ($this->options['try-cwebp']) {
            $startTime = self::startTimer();
            $this->logLn(
                'Discovering if a plain ' . $binaryName . ' call works ' .
                '(to skip this step, disable the "try-cwebp" option)'
            );
            $result = $this->detectVersion($binaryName);
            if (gettype($result) == 'string') {
                $this->logLn('We could get the version, so yes, a plain ' . $binaryName . ' call works ' .
                '(spent ' . round(self::readTimer($startTime) * 1000) . ' ms)');
                $binaries[] = $binaryName;
            } else {
                $this->logLn('Nope a plain ' . $binaryName . ' call does not work' . self::getTimeStr($startTime));
            }
        } else {
            $this->logLn(
                'Skipped discovering if a plain ' . $binaryName . ' call works' .
                ' (enable the "try-cwebp" option if you do not want to skip that step)'
            );
        }

        // try-discovering-cwebp
        $startTime = self::startTimer();
        $this->logDiscoverAction('try-discovering-cwebp', 'using "which -a ' . $binaryName . '" command.');
        if ($this->options['try-discovering-cwebp']) {
            $moreBinaries = LocateBinaries::locateInstalledBinaries($binaryName);
            $this->logBinariesFound($moreBinaries, $startTime);
            $binaries = array_merge($binaries, $moreBinaries);
        }

        // 'try-common-system-paths'
        $startTime = self::startTimer();
        $this->logDiscoverAction('try-common-system-paths', 'by peeking in common system paths');
        if ($this->options['try-common-system-paths']) {
            $moreBinaries = LocateBinaries::locateInCommonSystemPaths($binaryName);
            $this->logBinariesFound($moreBinaries, $startTime);
            $binaries = array_merge($binaries, $moreBinaries);
        }

        // try-supplied-binary-for-os
        $suppliedBinariesInfoResult = [[], []];
        $startTime = self::startTimer();
        $this->logDiscoverAction('try-supplied-binary-for-os', 'which are distributed with the webp-convert library');
        if ($this->options['try-supplied-binary-for-os']) {
            $suppliedBinariesInfoResult = $this->getSuppliedBinaryInfoForCurrentOS($suppliedBinariesInfo);
            $moreBinaries = $suppliedBinariesInfoResult[0];
            $this->logBinariesFound($moreBinaries, $startTime);
        }

        $this->logTimeSpent($startDiscoveryTime, 'Discovering ' . $binaryName . ' binaries took: ');
        $this->logLn('');

        return [array_values(array_unique($binaries)), $suppliedBinariesInfoResult];
    }
}
