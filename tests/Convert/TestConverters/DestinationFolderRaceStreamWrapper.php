<?php

namespace WebPConvert\Tests\Convert\TestConverters;

/**
 * Stream wrapper that can simulate another process creating the destination folder
 * between the "is_dir" check and the "mkdir" call.
 */
class DestinationFolderRaceStreamWrapper
{
    public static $folderExists = false;
    public static $simulateConcurrentCreation = true;

    public $context;

    public static function reset()
    {
        self::$folderExists = false;
        self::$simulateConcurrentCreation = true;
    }

    public function url_stat($path, $flags)
    {
        if (!self::$folderExists) {
            return false;
        }

        return array(
            'dev' => 0,
            'ino' => 0,
            'mode' => 040755,
            'nlink' => 1,
            'uid' => 0,
            'gid' => 0,
            'rdev' => 0,
            'size' => 0,
            'atime' => 0,
            'mtime' => 0,
            'ctime' => 0,
            'blksize' => -1,
            'blocks' => -1,
        );
    }

    public function mkdir($path, $mode, $options)
    {
        if (self::$simulateConcurrentCreation) {
            // Pretend another request created the folder just before this mkdir call.
            self::$folderExists = true;
            clearstatcache(true, $path);
        }

        return false;
    }
}
