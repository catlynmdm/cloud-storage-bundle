<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Storage;

use Aws\CommandInterface;
use Aws\S3\S3Client;
use AzureOss\Identity\ClientSecretCredential;
use AzureOss\Identity\ManagedIdentityCredential;
use AzureOss\Identity\ManagedIdentityCredentialOptions;
use AzureOss\Identity\WorkloadIdentityCredential;
use AzureOss\Storage\Blob\BlobContainerClient;
use AzureOss\Storage\Blob\BlobServiceClient;
use AzureOss\Storage\Blob\Models\BlobServiceClientOptions;
use AzureOss\Storage\BlobFlysystem\AzureBlobStorageAdapter;
use AzureOss\Storage\Common\Auth\StorageSharedKeyCredential;
use AzureOss\Storage\Common\Middleware\HttpClientOptions;
use Catlyn\CloudStorageBundle\Config\DeliveryMode;
use Catlyn\CloudStorageBundle\Config\Provider;
use Catlyn\CloudStorageBundle\Config\Settings;
use Catlyn\CloudStorageBundle\Config\StorageTarget;
use Catlyn\CloudStorageBundle\Exception\ConfigurationException;
use Catlyn\CloudStorageBundle\Security\SecretBox;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Google\Cloud\Storage\Bucket;
use Google\Cloud\Storage\StorageClient;
use GuzzleHttp\Psr7\Uri;
use League\Flysystem\AwsS3V3\AwsS3V3Adapter;
use League\Flysystem\AwsS3V3\PortableVisibilityConverter;
use League\Flysystem\Config;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemAdapter;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\GoogleCloudStorage\GoogleCloudStorageAdapter;
use League\Flysystem\GoogleCloudStorage\UniformBucketLevelAccessVisibility;
use League\Flysystem\Visibility;

/**
 * Builds Flysystem filesystems for the configured provider.
 * SDK clients are shared between storages and rebuilt only when the setup changes.
 */
class AdapterFactory
{
    private const GCS_SCOPE = 'https://www.googleapis.com/auth/devstorage.full_control';

    /** @var array<string, object> */
    private array $clients = [];

    public function __construct(private readonly SecretBox $secrets)
    {
    }

    public function createFilesystem(Settings $settings, StorageTarget $target): FilesystemOperator
    {
        $adapter = $this->createAdapter($settings, $this->prefixFor($settings, $target), $this->visibilityFor($settings, $target));

        // Pass the adapter explicitly so publicUrl()/temporaryUrl() work on every provider.
        return new Filesystem($adapter, $this->writeDefaults($settings, $target), null, $adapter, $adapter);
    }

    public function createAdapter(Settings $settings, string $prefix, string $visibility = Visibility::PRIVATE): FilesystemAdapter
    {
        $provider = $settings->provider();
        if (!$provider->isInstalled()) {
            throw new ConfigurationException(sprintf('%s support is not installed. Run: composer require %s', $provider->label(), $provider->requiredPackage()));
        }

        return match ($provider) {
            Provider::S3 => $this->s3Adapter($settings, $prefix, $visibility),
            Provider::Azure => $this->azureAdapter($settings, $prefix),
            Provider::Gcs => $this->gcsAdapter($settings, $prefix, $visibility),
        };
    }

    public function prefixFor(Settings $settings, StorageTarget $target): string
    {
        return PathLayout::prefixFor($settings, $target);
    }

    public function visibilityFor(Settings $settings, StorageTarget $target): string
    {
        $isPublicDelivery = \in_array($settings->deliveryMode(), [DeliveryMode::PublicBucket, DeliveryMode::Cdn], true);
        $isDeliverable = \in_array($target, [StorageTarget::Asset, StorageTarget::Thumbnail], true);

        return $isPublicDelivery && $isDeliverable ? Visibility::PUBLIC : Visibility::PRIVATE;
    }

    private function writeDefaults(Settings $settings, StorageTarget $target): array
    {
        $config = ['visibility' => $this->visibilityFor($settings, $target), 'directory_visibility' => $this->visibilityFor($settings, $target)];
        $cacheControl = \in_array($target, [StorageTarget::Asset, StorageTarget::Thumbnail], true) ? $settings->cacheControl() : '';
        $o = $settings->providerOptions();

        switch ($settings->provider()) {
            case Provider::S3:
                // Move and copy would otherwise read the source ACL first (s3:GetObjectAcl), which the
                // minimal bucket policy does not grant. Every file of a storage has the same visibility anyway.
                $config[Config::OPTION_RETAIN_VISIBILITY] = false;
                if ($cacheControl !== '') {
                    $config['CacheControl'] = $cacheControl;
                }
                if (($o['storageClass'] ?? '') !== '') {
                    $config['StorageClass'] = $o['storageClass'];
                }
                if (($o['encryption'] ?? 'none') !== 'none') {
                    $config['ServerSideEncryption'] = $o['encryption'];
                    if ($o['encryption'] === 'aws:kms') {
                        $config['SSEKMSKeyId'] = $o['kmsKeyId'];
                    }
                }
                break;
            case Provider::Azure:
                if ($cacheControl !== '') {
                    $config['httpHeaders'] = ['cacheControl' => $cacheControl];
                }
                break;
            case Provider::Gcs:
                if ($cacheControl !== '') {
                    $config['metadata'] = ['cacheControl' => $cacheControl];
                }
                break;
        }

        return $config;
    }

    private function s3Adapter(Settings $settings, string $prefix, string $visibility): AwsS3V3Adapter
    {
        $o = $settings->providerOptions();
        $converter = $o['aclMode'] === 'acl'
            ? new PortableVisibilityConverter($visibility)
            : new OwnerEnforcedVisibilityConverter($visibility);

        return new AwsS3V3Adapter($this->s3Client($settings), $settings->bucket(), $prefix, $converter);
    }

    public function s3Client(Settings $settings): S3Client
    {
        return $this->clients['s3:' . $settings->fingerprint()] ??= $this->buildS3Client($settings);
    }

    private function buildS3Client(Settings $settings): S3Client
    {
        $o = $settings->providerOptions(Provider::S3);
        $config = [
            'version' => 'latest',
            'region' => $o['region'] ?: 'us-east-1',
            'retries' => ['mode' => 'standard', 'max_attempts' => $settings->retries() + 1],
            'http' => ['connect_timeout' => $settings->connectTimeout(), 'timeout' => $settings->timeout()],
        ];

        $endpoint = trim((string) $o['endpoint']);
        if ($endpoint !== '') {
            $config['endpoint'] = $endpoint;
            $config['use_path_style_endpoint'] = (bool) $o['pathStyle'];
            // Most S3-compatible services reject the newer default checksum headers.
            $config['request_checksum_calculation'] = 'when_required';
            $config['response_checksum_validation'] = 'when_required';
        }

        if ($o['authMode'] === 'keys') {
            $config['credentials'] = [
                'key' => trim((string) $o['accessKeyId']),
                'secret' => $this->secrets->open((string) $o['secretAccessKey']),
            ];
            $config['use_aws_shared_config_files'] = false;
        }
        // default_chain: env vars, web identity (EKS IRSA / Pod Identity), ECS task role, EC2 instance profile.

        $client = new S3Client($config);

        if ($o['aclMode'] !== 'acl') {
            // A bucket with ACLs disabled ignores the ACL header, but AWS still asks for s3:PutObjectAcl
            // whenever one is sent. Leaving it out keeps the documented minimal policy sufficient.
            $client->getHandlerList()->appendInit(static function (callable $handler): callable {
                return static function (CommandInterface $command, $request = null) use ($handler) {
                    if (\in_array($command->getName(), ['PutObject', 'CopyObject', 'CreateMultipartUpload'], true)) {
                        unset($command['ACL']);
                    }

                    return $handler($command, $request);
                };
            }, 'catlyn.bucket_owner_enforced');
        }

        return $client;
    }

    private function azureAdapter(Settings $settings, string $prefix): AzureBlobStorageAdapter
    {
        $o = $settings->providerOptions();

        return new AzureBlobStorageAdapter(
            $this->azureContainer($settings),
            $prefix,
            null,
            AzureBlobStorageAdapter::ON_VISIBILITY_IGNORE,
            (bool) $o['publicContainer'],
        );
    }

    public function azureContainer(Settings $settings): BlobContainerClient
    {
        return $this->clients['azure:' . $settings->fingerprint()] ??= $this->buildAzureService($settings)->getContainerClient($settings->bucket());
    }

    private function buildAzureService(Settings $settings): BlobServiceClient
    {
        $o = $settings->providerOptions(Provider::Azure);
        $options = new BlobServiceClientOptions(new HttpClientOptions($settings->timeout(), $settings->connectTimeout()));
        $account = trim((string) $o['accountName']);
        $endpoint = rtrim(trim((string) $o['endpoint']), '/');
        $uri = new Uri($endpoint !== '' ? $endpoint : sprintf('https://%s.blob.core.windows.net', $account));

        return match ((string) $o['authMode']) {
            'connection_string' => BlobServiceClient::fromConnectionString($this->secrets->open((string) $o['connectionString']), $options),
            'shared_key' => new BlobServiceClient($uri, new StorageSharedKeyCredential($account, $this->secrets->open((string) $o['accountKey'])), $options),
            'sas' => new BlobServiceClient($uri->withQuery(ltrim($this->secrets->open((string) $o['sasToken']), '?')), null, $options),
            'managed_identity' => new BlobServiceClient($uri, new ManagedIdentityCredential(new ManagedIdentityCredentialOptions(clientId: trim((string) $o['clientId']) ?: null)), $options),
            'workload_identity' => new BlobServiceClient($uri, new WorkloadIdentityCredential(), $options),
            'service_principal' => new BlobServiceClient($uri, new ClientSecretCredential(trim((string) $o['tenantId']), trim((string) $o['clientId']), $this->secrets->open((string) $o['clientSecret'])), $options),
            default => throw new ConfigurationException('Unknown Azure sign-in method.'),
        };
    }

    private function gcsAdapter(Settings $settings, string $prefix, string $visibility): GoogleCloudStorageAdapter
    {
        $o = $settings->providerOptions();
        $handler = $o['uniformAccess'] ? new UniformBucketLevelAccessVisibility() : null;

        return new GoogleCloudStorageAdapter($this->gcsBucket($settings), $prefix, $handler, $visibility, null, true);
    }

    public function gcsBucket(Settings $settings): Bucket
    {
        return $this->clients['gcs:' . $settings->fingerprint()] ??= $this->buildGcsClient($settings)->bucket($settings->bucket());
    }

    private function buildGcsClient(Settings $settings): StorageClient
    {
        $o = $settings->providerOptions(Provider::Gcs);
        $config = ['retries' => $settings->retries(), 'requestTimeout' => $settings->timeout()];
        if (trim((string) $o['projectId']) !== '') {
            $config['projectId'] = trim((string) $o['projectId']);
        }
        if (trim((string) $o['apiEndpoint']) !== '') {
            $config['apiEndpoint'] = trim((string) $o['apiEndpoint']);
        }
        if ($o['authMode'] === 'service_account') {
            $key = json_decode($this->secrets->open((string) $o['serviceAccountJson']), true);
            if (!\is_array($key) || ($key['type'] ?? '') !== 'service_account') {
                throw new ConfigurationException('The stored Google service account key is not valid JSON. Paste the key file again.');
            }
            $config['credentialsFetcher'] = new ServiceAccountCredentials(self::GCS_SCOPE, $key);
            $config['projectId'] ??= $key['project_id'] ?? null;
        }
        // adc: GOOGLE_APPLICATION_CREDENTIALS, GKE workload identity or the VM service account.

        return new StorageClient(array_filter($config, static fn ($v) => $v !== null));
    }
}
