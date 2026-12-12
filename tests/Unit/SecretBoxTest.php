<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Tests\Unit;

use Catlyn\CloudStorageBundle\Exception\ConfigurationException;
use Catlyn\CloudStorageBundle\Security\SecretBox;
use PHPUnit\Framework\TestCase;

final class SecretBoxTest extends TestCase
{
    public function testSealsAndOpens(): void
    {
        $box = new SecretBox(base64_encode(random_bytes(32)), 'app-secret');
        $sealed = $box->seal('super-secret-value');

        self::assertStringStartsWith('enc:v1:', $sealed);
        self::assertStringNotContainsString('super-secret', $sealed);
        self::assertSame('super-secret-value', $box->open($sealed));
        self::assertTrue($box->hasDedicatedKey());
    }

    public function testEnvironmentReferencesAreResolvedNotStored(): void
    {
        $box = new SecretBox(null, 'app-secret');
        $_ENV['CATLYN_TEST_SECRET'] = 'from-env';

        self::assertSame('env:CATLYN_TEST_SECRET', $box->seal('env:CATLYN_TEST_SECRET'));
        self::assertSame('from-env', $box->open('env:CATLYN_TEST_SECRET'));
        self::assertSame(['set' => true, 'source' => 'env', 'hint' => 'env:CATLYN_TEST_SECRET'], $box->describe('env:CATLYN_TEST_SECRET'));
        unset($_ENV['CATLYN_TEST_SECRET']);
    }

    public function testDifferentKeyCannotOpen(): void
    {
        $sealed = (new SecretBox(null, 'one'))->seal('value');

        $this->expectException(ConfigurationException::class);
        (new SecretBox(null, 'two'))->open($sealed);
    }

    public function testDescribeNeverShowsAnyPartOfTheSecret(): void
    {
        $box = new SecretBox(null, 'app-secret');
        $info = $box->describe($box->seal('wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY'));

        self::assertSame('encrypted', $info['source']);
        self::assertSame('••••••••', $info['hint']);
        self::assertStringNotContainsString('EKEY', json_encode($info, \JSON_UNESCAPED_UNICODE));
        self::assertTrue($box->describe((new SecretBox(null, 'other'))->seal('x'))['broken']);
        self::assertSame(['set' => false], $box->describe(''));
    }

    public function testServiceAccountHintIsTheClientEmail(): void
    {
        $box = new SecretBox(null, 'app-secret');
        $json = json_encode(['type' => 'service_account', 'client_email' => 'catlyn@project.iam.gserviceaccount.com', 'private_key' => 'x']);

        self::assertSame('catlyn@project.iam.gserviceaccount.com', $box->describe($box->seal($json))['hint']);
    }

    public function testRejectsMalformedKey(): void
    {
        $this->expectException(ConfigurationException::class);
        new SecretBox('not-a-key', 'app-secret');
    }
}
