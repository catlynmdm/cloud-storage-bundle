<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Tests\Unit;

use Catlyn\CloudStorageBundle\Config\DeliveryMode;
use Catlyn\CloudStorageBundle\Config\Provider;
use Catlyn\CloudStorageBundle\Config\Settings;
use Catlyn\CloudStorageBundle\Config\StorageTarget;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    public function testDefaultsAreSafe(): void
    {
        $s = Settings::defaults();

        self::assertFalse($s->isEnabled());
        self::assertSame(Provider::S3, $s->provider());
        self::assertSame(DeliveryMode::App, $s->deliveryMode());
        self::assertTrue($s->readFallback());
        self::assertFalse($s->handles(StorageTarget::Asset), 'nothing is routed to the cloud while switched off');
    }

    public function testUnknownKeysAreDroppedAndListsReplaced(): void
    {
        $s = Settings::defaults()->with(['enabled' => true, 'storages' => ['version'], 'evil' => 'x', 's3' => ['region' => 'eu-west-1', 'nope' => 1]]);
        $data = $s->toArray();

        self::assertArrayNotHasKey('evil', $data);
        self::assertArrayNotHasKey('nope', $data['s3']);
        self::assertSame([StorageTarget::Version], $s->storages());
        self::assertSame('eu-west-1', $data['s3']['region']);
        self::assertTrue($s->handles(StorageTarget::Version));
        self::assertFalse($s->handles(StorageTarget::Asset));
    }

    public function testNumbersAreClamped(): void
    {
        $s = Settings::defaults()->with(['delivery' => ['signedTtl' => 5], 'network' => ['retries' => 99]]);

        self::assertSame(60, $s->signedTtl());
        self::assertSame(10, $s->retries());
    }

    public function testFingerprintChangesWithSettings(): void
    {
        $a = Settings::defaults();
        self::assertSame($a->fingerprint(), Settings::defaults()->fingerprint());
        self::assertNotSame($a->fingerprint(), $a->with(['bucket' => 'other'])->fingerprint());
    }
}
