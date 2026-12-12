<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Tests\Unit;

use Catlyn\CloudStorageBundle\Config\Settings;
use Catlyn\CloudStorageBundle\Config\StorageTarget;
use Catlyn\CloudStorageBundle\Security\SecretBox;
use Catlyn\CloudStorageBundle\Storage\AdapterFactory;
use PHPUnit\Framework\TestCase;

/**
 * Builds real SDK clients without any network calls.
 */
final class AdapterFactoryTest extends TestCase
{
    private SecretBox $box;
    private AdapterFactory $factory;

    protected function setUp(): void
    {
        $this->box = new SecretBox(null, 'test');
        $this->factory = new AdapterFactory($this->box);
    }

    public function testPrefixPerStorage(): void
    {
        $s = Settings::defaults()->with(['prefix' => 'shop']);

        self::assertSame('shop/thumbnails', $this->factory->prefixFor($s, StorageTarget::Thumbnail));
        self::assertSame('assets', $this->factory->prefixFor(Settings::defaults(), StorageTarget::Asset));
    }

    public function testS3ClientForCompatibleEndpoint(): void
    {
        if (!class_exists(\Aws\S3\S3Client::class)) {
            self::markTestSkipped('AWS SDK not installed.');
        }
        $s = Settings::defaults()->with(['provider' => 's3', 'bucket' => 'b', 's3' => [
            'region' => 'auto', 'endpoint' => 'https://minio.example.test', 'pathStyle' => true,
            'accessKeyId' => 'AKIATEST', 'secretAccessKey' => $this->box->seal('secret'),
        ]]);
        $client = $this->factory->s3Client($s);

        self::assertSame('https://minio.example.test', (string) $client->getEndpoint());
        self::assertSame('secret', $client->getCredentials()->wait()->getSecretKey());
        self::assertNotNull($this->factory->createFilesystem($s, StorageTarget::Asset));
    }

    public function testS3MoveAndCopyNeverReadTheSourceAcl(): void
    {
        if (!class_exists(\Aws\S3\S3Client::class)) {
            self::markTestSkipped('AWS SDK not installed.');
        }
        $s = Settings::defaults()->with(['provider' => 's3', 'bucket' => 'b', 's3' => [
            'region' => 'eu-central-1', 'accessKeyId' => 'AKIATEST', 'secretAccessKey' => $this->box->seal('secret'),
        ]]);
        $calls = [];
        $this->factory->s3Client($s)->getHandlerList()->setHandler(static function (\Aws\CommandInterface $command) use (&$calls) {
            $calls[] = $command->getName();

            return \GuzzleHttp\Promise\Create::promiseFor(new \Aws\Result(['ContentLength' => 5]));
        });

        $fs = $this->factory->createFilesystem($s, StorageTarget::Asset);
        $fs->move('Products/a.jpg', 'Products/b.jpg');
        $fs->copy('Products/b.jpg', 'Products/c.jpg');

        // s3:GetObjectAcl is not part of the documented minimal policy, a rename must work without it.
        self::assertNotContains('GetObjectAcl', $calls);
        self::assertSame(2, \count(array_keys($calls, 'CopyObject', true)));
        self::assertContains('DeleteObject', $calls);
    }

    public function testS3SendsNoAclHeaderUnlessTheBucketUsesAcls(): void
    {
        if (!class_exists(\Aws\S3\S3Client::class)) {
            self::markTestSkipped('AWS SDK not installed.');
        }
        $sent = function (string $aclMode): array {
            $s = Settings::defaults()->with(['provider' => 's3', 'bucket' => 'b', 's3' => [
                'region' => 'eu-central-1', 'accessKeyId' => 'AKIATEST', 'secretAccessKey' => $this->box->seal('secret'), 'aclMode' => $aclMode,
            ]]);
            $acl = [];
            $this->factory->s3Client($s)->getHandlerList()->setHandler(static function (\Aws\CommandInterface $command) use (&$acl) {
                $acl[$command->getName()] = $command['ACL'] ?? null;

                return \GuzzleHttp\Promise\Create::promiseFor(new \Aws\Result(['ContentLength' => 5]));
            });
            $fs = $this->factory->createFilesystem($s, StorageTarget::Asset);
            $fs->write('a.jpg', 'data');
            $fs->copy('a.jpg', 'b.jpg');

            return $acl;
        };

        // s3:PutObjectAcl is not part of the documented minimal policy.
        self::assertSame(['PutObject' => null, 'CopyObject' => null], array_intersect_key($sent('owner_enforced'), ['PutObject' => 1, 'CopyObject' => 1]));
        self::assertSame(['PutObject' => 'private', 'CopyObject' => 'private'], array_intersect_key($sent('acl'), ['PutObject' => 1, 'CopyObject' => 1]));
    }

    public function testAzureFromConnectionString(): void
    {
        if (!class_exists(\AzureOss\Storage\Blob\BlobServiceClient::class)) {
            self::markTestSkipped('Azure SDK not installed.');
        }
        $cs = 'DefaultEndpointsProtocol=https;AccountName=catlynstore;AccountKey=' . base64_encode('k') . ';EndpointSuffix=core.windows.net';
        $s = Settings::defaults()->with(['provider' => 'azure', 'bucket' => 'assets', 'azure' => ['connectionString' => $this->box->seal($cs)]]);

        self::assertStringContainsString('catlynstore', (string) $this->factory->azureContainer($s)->uri);
    }

    public function testGcsFromServiceAccountKey(): void
    {
        if (!class_exists(\Google\Cloud\Storage\StorageClient::class)) {
            self::markTestSkipped('GCS SDK not installed.');
        }
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $json = json_encode(['type' => 'service_account', 'project_id' => 'catlyn-test', 'client_email' => 'sa@catlyn-test.iam.gserviceaccount.com', 'private_key' => $pem, 'client_id' => '1', 'token_uri' => 'https://oauth2.googleapis.com/token']);
        $s = Settings::defaults()->with(['provider' => 'gcs', 'bucket' => 'catlyn-assets', 'gcs' => ['serviceAccountJson' => $this->box->seal($json)]]);

        self::assertSame('catlyn-assets', $this->factory->gcsBucket($s)->name());
    }
}
