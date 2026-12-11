<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Tests\Unit;

use Catlyn\CloudStorageBundle\Config\StorageTarget;
use Catlyn\CloudStorageBundle\Delivery\UrlBuilder;
use Catlyn\CloudStorageBundle\Tests\Support\TestStorage;
use PHPUnit\Framework\TestCase;

final class UrlBuilderTest extends TestCase
{
    public function testAppDeliveryLeavesUrlsAlone(): void
    {
        $env = new TestStorage();

        self::assertNull((new UrlBuilder($env->router))->urlFor(StorageTarget::Asset, '/a.jpg'));
    }

    public function testCdnUrlUsesPrefixFolderAndVersion(): void
    {
        $env = new TestStorage(['prefix' => '/production/', 'delivery' => ['mode' => 'cdn', 'cdnBaseUrl' => 'https://cdn.example.com/']]);
        $url = (new UrlBuilder($env->router))->urlFor(StorageTarget::Asset, '/Products/Red shoe.jpg', 7);

        self::assertSame('https://cdn.example.com/production/assets/Products/Red%20shoe.jpg?v=7', $url);
    }

    public function testStoragesNotInTheCloudAreSkipped(): void
    {
        $env = new TestStorage(['delivery' => ['mode' => 'cdn', 'cdnBaseUrl' => 'https://cdn.example.com']]);

        self::assertNull((new UrlBuilder($env->router))->urlFor(StorageTarget::Version, 'v/1'));
        $env->set(['enabled' => false]);
        self::assertNull((new UrlBuilder($env->router))->urlFor(StorageTarget::Asset, 'a.jpg'));
    }

    public function testPublicAndSignedLinksComeFromTheBucket(): void
    {
        $env = new TestStorage(['delivery' => ['mode' => 'public']]);
        $urls = new UrlBuilder($env->router);
        self::assertSame('https://bucket.example.test/a.jpg?v=2', $urls->urlFor(StorageTarget::Asset, 'a.jpg', 2));

        $env->set(['delivery' => ['mode' => 'signed', 'signedTtl' => 600]]);
        self::assertMatchesRegularExpression('~^https://bucket\.example\.test/a\.jpg\?expires=\d+$~', $urls->urlFor(StorageTarget::Asset, 'a.jpg'));
    }
}
