<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Config;

/**
 * The Flysystem storages this bundle is allowed to move to the cloud.
 * Temp, admin and log storages stay local on purpose: they are short-lived and latency sensitive.
 */
enum StorageTarget: string
{
    case Asset = 'asset';
    case Thumbnail = 'thumbnail';
    case Version = 'version';
    case RecycleBin = 'recycle_bin';
    case AssetCache = 'asset_cache';

    public function serviceId(): string
    {
        return 'catlyn.' . $this->value . '.storage';
    }

    public function label(): string
    {
        return match ($this) {
            self::Asset => 'Original asset files',
            self::Thumbnail => 'Image and video thumbnails',
            self::Version => 'Version history',
            self::RecycleBin => 'Recycle bin',
            self::AssetCache => 'Asset preview cache',
        };
    }

    public function help(): string
    {
        return match ($this) {
            self::Asset => 'The uploaded files themselves. Moving these frees most of your disk.',
            self::Thumbnail => 'Generated renditions. Shared by all servers once in the cloud.',
            self::Version => 'Saved copies of earlier versions of assets, objects and documents.',
            self::RecycleBin => 'Deleted items that can still be restored.',
            self::AssetCache => 'Previews made from PDFs, Office files and videos. Usually best kept local.',
        };
    }

    /** @return list<self> */
    public static function defaults(): array
    {
        return [self::Asset, self::Thumbnail];
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $t) => $t->value, self::cases());
    }
}
