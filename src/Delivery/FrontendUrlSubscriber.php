<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Delivery;

use Catlyn\CloudStorageBundle\Config\StorageTarget;
use Catlyn\Event\FrontendEvents;
use Catlyn\Model\Asset;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\EventDispatcher\GenericEvent;

/**
 * Points frontend asset and thumbnail links at the bucket or CDN when that delivery mode is chosen.
 * Deferred thumbnails keep their Catlyn URL, because the first request is what generates them.
 */
class FrontendUrlSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly UrlBuilder $urls,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            FrontendEvents::ASSET_PATH => 'onAssetPath',
            FrontendEvents::ASSET_IMAGE_THUMBNAIL => 'onThumbnailPath',
            FrontendEvents::ASSET_VIDEO_IMAGE_THUMBNAIL => 'onThumbnailPath',
            FrontendEvents::ASSET_DOCUMENT_IMAGE_THUMBNAIL => 'onThumbnailPath',
            FrontendEvents::ASSET_VIDEO_THUMBNAIL => 'onVideoPath',
        ];
    }

    public function onAssetPath(GenericEvent $event): void
    {
        $asset = $event->getSubject();
        if ($asset instanceof Asset && !$asset instanceof Asset\Folder) {
            $this->rewrite($event, StorageTarget::Asset, $asset->getRealFullPath(), $asset);
        }
    }

    public function onThumbnailPath(GenericEvent $event): void
    {
        $ref = $event->hasArgument('pathReference') ? $event->getArgument('pathReference') : null;
        if (!\is_array($ref)) {
            return;
        }

        match ($ref['type'] ?? null) {
            'thumbnail' => $this->rewrite($event, StorageTarget::Thumbnail, (string) ($ref['storagePath'] ?? $ref['src'] ?? ''), $this->assetOf($event)),
            'asset' => $this->rewrite($event, StorageTarget::Asset, (string) ($ref['src'] ?? ''), $this->assetOf($event)),
            default => null,
        };
    }

    public function onVideoPath(GenericEvent $event): void
    {
        if ($event->hasArgument('filesystemPath')) {
            $this->rewrite($event, StorageTarget::Thumbnail, (string) $event->getArgument('filesystemPath'), $this->assetOf($event));
        }
    }

    private function assetOf(GenericEvent $event): ?Asset
    {
        $subject = $event->getSubject();
        if ($subject instanceof Asset) {
            return $subject;
        }

        return \is_object($subject) && method_exists($subject, 'getAsset') ? $subject->getAsset() : null;
    }

    private function rewrite(GenericEvent $event, StorageTarget $target, string $storagePath, ?Asset $asset = null): void
    {
        if ($storagePath === '') {
            return;
        }

        try {
            $url = $this->urls->urlFor($target, $storagePath, $asset?->getModificationDate());
        } catch (\Throwable $e) {
            // A broken link generator must never take a page down, Catlyn's own URL still works.
            $this->logger->warning('Cloud storage URL could not be built, falling back to the Catlyn URL.', ['path' => $storagePath, 'exception' => $e]);

            return;
        }

        if ($url !== null) {
            $event->setArgument('frontendPath', $url);
        }
    }
}
