<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Config;

enum Provider: string
{
    case S3 = 's3';
    case Azure = 'azure';
    case Gcs = 'gcs';

    public function label(): string
    {
        return match ($this) {
            self::S3 => 'Amazon S3',
            self::Azure => 'Azure Blob Storage',
            self::Gcs => 'Google Cloud Storage',
        };
    }

    public function requiredPackage(): string
    {
        return match ($this) {
            self::S3 => 'league/flysystem-aws-s3-v3',
            self::Azure => 'azure-oss/storage-blob-flysystem',
            self::Gcs => 'league/flysystem-google-cloud-storage',
        };
    }

    public function isInstalled(): bool
    {
        return match ($this) {
            self::S3 => class_exists(\League\Flysystem\AwsS3V3\AwsS3V3Adapter::class),
            self::Azure => class_exists(\AzureOss\Storage\BlobFlysystem\AzureBlobStorageAdapter::class),
            self::Gcs => class_exists(\League\Flysystem\GoogleCloudStorage\GoogleCloudStorageAdapter::class),
        };
    }
}
