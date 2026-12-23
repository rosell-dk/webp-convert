<?php

namespace {
    $pretend = [
        'functionsNotExisting' => [],
        'functionsExisting' => [],
        'extensionsNotExisting' => [],
        'extensionsExisting' => []
    ];
    $hasDeclaredMockFunctions = false;

    function reset_pretending()
    {
        global $pretend;
        $pretend = [
            'functionsNotExisting' => [],
            'functionsExisting' => [],
            'extensionsNotExisting' => [],
            'extensionsExisting' => []
        ];

    }
}

namespace WebPConvert\Convert\Converters {


    global $hasDeclaredMockFunctions;

    if(!$hasDeclaredMockFunctions)  {
        $hasDeclaredMockFunctions = true;
        function function_exists($function) {

            global $pretend;
            if (in_array($function, $pretend['functionsNotExisting'])) {
                return false;
            }
            if (in_array($function, $pretend['functionsExisting'])) {
                return true;
            }
            return \function_exists($function);
        }

        function extension_loaded($extension) {
            global $pretend;
            if (in_array($extension, $pretend['extensionsNotExisting'])) {
                return false;
            }
            if (in_array($extension, $pretend['extensionsExisting'])) {
                return true;
            }
            return \extension_loaded($extension);
        }
    }
}

// Code in this namespace (such as the EncodingAutoTrait) resolves unqualified
// calls to functions declared here, which lets tests pretend that getmypid()
// is unavailable - as it is on hosts that disable it (Kinsta does).
namespace WebPConvert\Convert\Converters\ConverterTraits {

    global $hasDeclaredMockFunctionsInConverterTraits;

    if (!$hasDeclaredMockFunctionsInConverterTraits) {
        $hasDeclaredMockFunctionsInConverterTraits = true;

        function function_exists($function)
        {
            global $pretend;
            if (in_array($function, $pretend['functionsNotExisting'])) {
                return false;
            }
            if (in_array($function, $pretend['functionsExisting'])) {
                return true;
            }
            return \function_exists($function);
        }

        function getmypid()
        {
            global $pretend;
            if (in_array('getmypid', $pretend['functionsNotExisting'])) {
                if (class_exists('Error')) {
                    // PHP 8: functions disabled via disable_functions no longer exist.
                    throw new \Error('Call to undefined function ' . __NAMESPACE__ . '\\getmypid()');
                }
                // PHP 5.6 / 7: calling a disabled function emits a warning and returns null.
                trigger_error('getmypid() has been disabled for security reasons', E_USER_WARNING);
                return null;
            }
            return \getmypid();
        }
    }
}
