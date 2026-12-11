<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Tests\Unit;

use Catlyn\CloudStorageBundle\Config\Provider;
use Catlyn\CloudStorageBundle\Exception\ConfigurationException;
use Catlyn\CloudStorageBundle\Storage\ErrorTranslator;
use PHPUnit\Framework\TestCase;

final class ErrorTranslatorTest extends TestCase
{
    public function testConfigurationProblemsKeepTheirMessage(): void
    {
        $out = (new ErrorTranslator())->translate(new \RuntimeException('wrapped', 0, new ConfigurationException('Environment variable X is not set.')));

        self::assertSame('configuration', $out['code']);
        self::assertSame('Environment variable X is not set.', $out['message']);
    }

    public function testS3ErrorCodesGetAPlainFix(): void
    {
        if (!class_exists(\Aws\S3\Exception\S3Exception::class)) {
            self::markTestSkipped('AWS SDK not installed.');
        }
        $cmd = new \Aws\Command('HeadBucket');
        $e = new \Aws\S3\Exception\S3Exception('denied', $cmd, ['code' => 'AccessDenied']);
        $out = (new ErrorTranslator())->translate($e, Provider::S3);

        self::assertSame('AccessDenied', $out['code']);
        self::assertStringContainsString('s3:PutObject', $out['fix']);
    }

    public function testAzureWordingSaysContainer(): void
    {
        $e = new class('nope') extends \RuntimeException {
            public string $errorCodeValue = 'ContainerNotFound';
        };
        $out = (new ErrorTranslator())->translate($e, Provider::Azure);

        self::assertStringContainsString('container', $out['message']);
    }

    public function testUnknownErrorsStillExplainTheNextStep(): void
    {
        $out = (new ErrorTranslator())->translate(new \LogicException('boom'));

        self::assertSame('unknown', $out['code']);
        self::assertStringContainsString('catlyn:cloud-storage:test', $out['fix']);
        self::assertStringContainsString('boom', $out['detail']);
    }
}
