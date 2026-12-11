<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Tests\Support;

use League\Flysystem\Config;
use League\Flysystem\UrlGeneration\PublicUrlGenerator;
use League\Flysystem\UrlGeneration\TemporaryUrlGenerator;

final class FakeUrls implements PublicUrlGenerator, TemporaryUrlGenerator
{
    public function publicUrl(string $path, Config $config): string
    {
        return 'https://bucket.example.test/' . $path;
    }

    public function temporaryUrl(string $path, \DateTimeInterface $expiresAt, Config $config): string
    {
        return 'https://bucket.example.test/' . $path . '?expires=' . $expiresAt->getTimestamp();
    }
}
