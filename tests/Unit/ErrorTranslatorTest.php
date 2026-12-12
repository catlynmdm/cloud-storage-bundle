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

    public function testTimeoutsAndUnknownHostsGetTheirOwnMessage(): void
    {
        if (!class_exists(\Aws\S3\Exception\S3Exception::class)) {
            self::markTestSkipped('AWS SDK not installed.');
        }
        $cmd = new \Aws\Command('ListObjectsV2');
        $translator = new ErrorTranslator();
        $timeout = new \Aws\S3\Exception\S3Exception('Error executing "ListObjectsV2"; AWS HTTP error: cURL error 28: Connection timed out after 5003 milliseconds', $cmd, ['connection_error' => true]);
        $dns = new \Aws\S3\Exception\S3Exception('Error executing "ListObjectsV2"; AWS HTTP error: cURL error 6: Could not resolve host: s3.example.invalid', $cmd, ['connection_error' => true]);
        $refused = new \Aws\S3\Exception\S3Exception('Error executing "ListObjectsV2"; AWS HTTP error: cURL error 7: Failed to connect', $cmd, ['connection_error' => true]);

        self::assertSame('timeout', $translator->translate($timeout, Provider::S3)['code']);
        self::assertSame('unknown_host', $translator->translate($dns, Provider::S3)['code']);
        self::assertSame('unreachable', $translator->translate($refused, Provider::S3)['code']);
        self::assertCount(3, array_unique(array_map(static fn ($e) => $translator->translate($e)['message'], [$timeout, $dns, $refused])));
    }

    public function testDetailHidesSecretsButKeepsTheProviderErrorCode(): void
    {
        $translator = new ErrorTranslator();

        $detail = $translator->translate(new \RuntimeException('403 Forbidden: <Error><Code>SignatureDoesNotMatch</Code><Message>The request signature we calculated does not match</Message>'))['detail'];
        self::assertStringContainsString('SignatureDoesNotMatch', $detail);

        $detail = $translator->translate(new \RuntimeException('GET https://x.blob.core.windows.net/c?sv=2022&sig=AbCdEf123%3D failed; AccountKey=c2VjcmV0a2V5; "private_key": "-----BEGIN PRIVATE KEY-----\nMIIEvQIBADANBg\n-----END PRIVATE KEY-----\n" X-Amz-Signature=deadbeef'))['detail'];
        foreach (['AbCdEf123', 'c2VjcmV0a2V5', 'MIIEvQIBADANBg', 'deadbeef'] as $secret) {
            self::assertStringNotContainsString($secret, $detail);
        }
    }
}
