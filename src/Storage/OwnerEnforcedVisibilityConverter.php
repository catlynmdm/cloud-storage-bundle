<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Storage;

use League\Flysystem\AwsS3V3\VisibilityConverter;
use League\Flysystem\Visibility;

/**
 * For buckets with "Bucket owner enforced" (ACLs disabled, the AWS default since 2023).
 * bucket-owner-full-control is the only canned ACL those buckets accept; access comes from the bucket policy.
 */
final class OwnerEnforcedVisibilityConverter implements VisibilityConverter
{
    public function __construct(private readonly string $assumedVisibility = Visibility::PRIVATE)
    {
    }

    public function visibilityToAcl(string $visibility): string
    {
        return 'bucket-owner-full-control';
    }

    public function aclToVisibility(array $grants): string
    {
        return $this->assumedVisibility;
    }

    public function defaultForDirectories(): string
    {
        return $this->assumedVisibility;
    }
}
