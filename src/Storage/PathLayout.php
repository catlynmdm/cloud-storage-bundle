<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Storage;

use Catlyn\CloudStorageBundle\Config\Settings;
use Catlyn\CloudStorageBundle\Config\StorageTarget;

/**
 * Where each storage lives inside the bucket: <prefix>/assets, <prefix>/thumbnails, ...
 */
final class PathLayout
{
    public static function folder(StorageTarget $target): string
    {
        return match ($target) {
            StorageTarget::Asset => 'assets',
            StorageTarget::Thumbnail => 'thumbnails',
            StorageTarget::Version => 'versions',
            StorageTarget::RecycleBin => 'recycle-bin',
            StorageTarget::AssetCache => 'asset-cache',
        };
    }

    public static function prefixFor(Settings $settings, StorageTarget $target): string
    {
        return ltrim($settings->prefix() . '/' . self::folder($target), '/');
    }
}
