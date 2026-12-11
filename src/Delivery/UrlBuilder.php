<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Delivery;

use Catlyn\CloudStorageBundle\Config\DeliveryMode;
use Catlyn\CloudStorageBundle\Config\StorageTarget;
use Catlyn\CloudStorageBundle\Storage\PathLayout;
use Catlyn\CloudStorageBundle\Storage\StorageRouter;

/**
 * Builds the address visitors use for a file in the bucket, or null when Catlyn should serve it itself.
 */
class UrlBuilder
{
    public function __construct(private readonly StorageRouter $router)
    {
    }

    /**
     * $version busts CDN and browser caches when an asset is replaced under the same path.
     */
    public function urlFor(StorageTarget $target, string $storagePath, ?int $version = null): ?string
    {
        $settings = $this->router->settings();
        $mode = $settings->deliveryMode();
        if ($mode === DeliveryMode::App || !$settings->handles($target)) {
            return null;
        }

        $path = ltrim($storagePath, '/');
        $suffix = $version ? '?v=' . $version : '';

        return match ($mode) {
            DeliveryMode::Cdn => $settings->cdnBaseUrl() . '/' . $this->encode(PathLayout::prefixFor($settings, $target) . '/' . $path) . $suffix,
            DeliveryMode::PublicBucket => $this->router->cloud($target)->publicUrl($path) . $suffix,
            DeliveryMode::Signed => $this->router->cloud($target)->temporaryUrl($path, new \DateTimeImmutable('+' . $settings->signedTtl() . ' seconds')),
            DeliveryMode::App => null,
        };
    }

    private function encode(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }
}
