<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Tests\Unit;

use Catlyn\CloudStorageBundle\Config\Settings;
use Catlyn\CloudStorageBundle\Config\SettingsValidator;
use Catlyn\CloudStorageBundle\Exception\ValidationException;
use PHPUnit\Framework\TestCase;

final class SettingsValidatorTest extends TestCase
{
    private function errors(array $settings): array
    {
        try {
            (new SettingsValidator())->validate(Settings::defaults()->with($settings));
        } catch (ValidationException $e) {
            return $e->getErrors();
        }

        return [];
    }

    private function s3(array $extra = []): array
    {
        return array_replace_recursive(['provider' => 's3', 'bucket' => 'catlyn-assets', 's3' => ['region' => 'eu-central-1', 'accessKeyId' => 'AKIATEST', 'secretAccessKey' => 'env:AWS_SECRET']], $extra);
    }

    public function testValidS3Setup(): void
    {
        self::assertSame([], $this->errors($this->s3()));
    }

    public function testBucketNamesFollowProviderRules(): void
    {
        self::assertArrayHasKey('bucket', $this->errors($this->s3(['bucket' => 'Bad_Bucket'])));
        self::assertArrayHasKey('bucket', $this->errors($this->s3(['bucket' => ''])));
    }

    public function testCdnNeedsHttps(): void
    {
        self::assertArrayHasKey('delivery.cdnBaseUrl', $this->errors($this->s3(['delivery' => ['mode' => 'cdn', 'cdnBaseUrl' => 'http://cdn.example.com']])));
        self::assertSame([], $this->errors($this->s3(['delivery' => ['mode' => 'cdn', 'cdnBaseUrl' => 'https://cdn.example.com']])));
    }

    public function testMissingKeysAreReported(): void
    {
        $errors = $this->errors($this->s3(['s3' => ['accessKeyId' => '', 'secretAccessKey' => '']]));

        self::assertArrayHasKey('s3.accessKeyId', $errors);
        self::assertArrayHasKey('s3.secretAccessKey', $errors);
    }

    public function testIamRoleNeedsNoKeys(): void
    {
        self::assertSame([], $this->errors($this->s3(['s3' => ['authMode' => 'default_chain', 'accessKeyId' => '', 'secretAccessKey' => '']])));
    }

    public function testAzureSignedLinksNeedAnAccountKey(): void
    {
        if (!class_exists(\AzureOss\Storage\BlobFlysystem\AzureBlobStorageAdapter::class)) {
            self::markTestSkipped('Azure adapter not installed.');
        }
        $errors = $this->errors(['provider' => 'azure', 'bucket' => 'assets', 'delivery' => ['mode' => 'signed'], 'azure' => ['authMode' => 'managed_identity', 'accountName' => 'catlynstore']]);

        self::assertArrayHasKey('delivery.mode', $errors);
    }

    public function testServiceAccountJsonIsChecked(): void
    {
        if (!class_exists(\League\Flysystem\GoogleCloudStorage\GoogleCloudStorageAdapter::class)) {
            self::markTestSkipped('GCS adapter not installed.');
        }
        $errors = $this->errors(['provider' => 'gcs', 'bucket' => 'catlyn-assets', 'gcs' => ['serviceAccountJson' => '{"type":"authorized_user"}']]);

        self::assertArrayHasKey('gcs.serviceAccountJson', $errors);
    }
}
