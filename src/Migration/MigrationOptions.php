<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Migration;

final class MigrationOptions
{
    public const TO_CLOUD = 'to-cloud';
    public const TO_LOCAL = 'to-local';

    public function __construct(
        public readonly string $direction = self::TO_CLOUD,
        public readonly bool $dryRun = false,
        public readonly bool $skipExisting = true,
        public readonly bool $verifyChecksum = false,
        public readonly bool $deleteSource = false,
        public readonly string $path = '',
        public readonly ?int $limit = null,
        public readonly bool $count = true,
        public readonly int $maxErrors = 1000,
        public readonly int $attempts = 3,
    ) {
        if (!\in_array($direction, [self::TO_CLOUD, self::TO_LOCAL], true)) {
            throw new \InvalidArgumentException('Direction must be "to-cloud" or "to-local".');
        }
    }
}
