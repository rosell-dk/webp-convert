<?php

namespace WebPConvert\Tests\Convert\Exposers;

use WebPConvert\Convert\Helpers\LibwebpBinaryLocator;

/**
 * Class for exposing otherwise unaccessible methods of AbstractConverter,
 * - so they can be tested
 *
 * TODO: expose and test more methods! (and make more methods private/protected in AbstractConverter)
 */
class CwebpExposer extends AbstractConverterExposer {

    public function __construct($gd)
    {
        parent::__construct($gd);
    }

    public function createCommandLineOptions($version = '0.6.1')
    {
        return $this->callPrivateFunction('createCommandLineOptions', null, $version);
    }

    public function createGif2WebpCommandLineOptions($version = '1.6.0')
    {
        return $this->callPrivateFunction('createGif2WebpCommandLineOptions', null, $version);
    }

    public function getSuppliedBinariesInfo()
    {
        return $this->getPrivateStaticProperty('suppliedBinariesInfo');
    }

    public function getSuppliedGif2WebpBinariesInfo()
    {
        return $this->getPrivateStaticProperty('suppliedGif2WebpBinariesInfo');
    }

    public function ensureSuppliedBinaryIsExecutable($binary)
    {
        // The implementation moved from the Cwebp converter to the LibwebpBinaryLocator helper
        $locator = new LibwebpBinaryLocator();
        return $locator->ensureSuppliedBinaryIsExecutable($binary);
    }

}
