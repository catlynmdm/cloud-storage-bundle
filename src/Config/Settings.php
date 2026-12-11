<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Config;

/**
 * Immutable view of the saved cloud storage setup.
 * Secret values in here are still in their stored form (sealed or env:NAME), never plain text.
 */
final class Settings
{
    public const SECRET_FIELDS = [
        's3' => ['secretAccessKey'],
        'azure' => ['accountKey', 'connectionString', 'sasToken', 'clientSecret'],
        'gcs' => ['serviceAccountJson'],
    ];

    private const DEFAULTS = [
        'enabled' => false,
        'provider' => 's3',
        'bucket' => '',
        'prefix' => '',
        'storages' => ['asset', 'thumbnail'],
        'readFallback' => true,
        'delivery' => [
            'mode' => 'app',
            'cdnBaseUrl' => '',
            'signedTtl' => 3600,
            'cacheControl' => 'public, max-age=31536000',
        ],
        'network' => [
            'connectTimeout' => 5,
            'timeout' => 120,
            'retries' => 3,
        ],
        's3' => [
            'region' => 'us-east-1',
            'endpoint' => '',
            'pathStyle' => false,
            'authMode' => 'keys',
            'accessKeyId' => '',
            'secretAccessKey' => '',
            'aclMode' => 'owner_enforced',
            'storageClass' => '',
            'encryption' => 'none',
            'kmsKeyId' => '',
        ],
        'azure' => [
            'authMode' => 'connection_string',
            'accountName' => '',
            'accountKey' => '',
            'connectionString' => '',
            'sasToken' => '',
            'endpoint' => '',
            'tenantId' => '',
            'clientId' => '',
            'clientSecret' => '',
            'publicContainer' => false,
        ],
        'gcs' => [
            'authMode' => 'service_account',
            'projectId' => '',
            'serviceAccountJson' => '',
            'uniformAccess' => true,
            'apiEndpoint' => '',
        ],
    ];

    private function __construct(private readonly array $data)
    {
    }

    public static function defaults(): self
    {
        return new self(self::DEFAULTS);
    }

    public static function fromArray(array $data): self
    {
        return new self(self::merge(self::DEFAULTS, $data));
    }

    public function toArray(): array
    {
        return $this->data;
    }

    public function with(array $changes): self
    {
        return self::fromArray(self::merge($this->data, $changes));
    }

    public function isEnabled(): bool
    {
        return (bool) $this->data['enabled'];
    }

    public function provider(): Provider
    {
        return Provider::tryFrom((string) $this->data['provider']) ?? Provider::S3;
    }

    public function bucket(): string
    {
        return trim((string) $this->data['bucket']);
    }

    public function prefix(): string
    {
        return trim((string) $this->data['prefix'], " /");
    }

    /** @return list<StorageTarget> */
    public function storages(): array
    {
        $out = [];
        foreach ((array) $this->data['storages'] as $name) {
            if ($t = StorageTarget::tryFrom((string) $name)) {
                $out[$t->value] = $t;
            }
        }

        return array_values($out);
    }

    public function handles(StorageTarget $target): bool
    {
        return $this->isEnabled() && \in_array($target, $this->storages(), true);
    }

    public function readFallback(): bool
    {
        return (bool) $this->data['readFallback'];
    }

    public function deliveryMode(): DeliveryMode
    {
        return DeliveryMode::tryFrom((string) $this->data['delivery']['mode']) ?? DeliveryMode::App;
    }

    public function cdnBaseUrl(): string
    {
        return rtrim(trim((string) $this->data['delivery']['cdnBaseUrl']), '/');
    }

    public function signedTtl(): int
    {
        return max(60, min(604800, (int) $this->data['delivery']['signedTtl']));
    }

    public function cacheControl(): string
    {
        return trim((string) $this->data['delivery']['cacheControl']);
    }

    public function connectTimeout(): int
    {
        return max(1, (int) $this->data['network']['connectTimeout']);
    }

    public function timeout(): int
    {
        return max(5, (int) $this->data['network']['timeout']);
    }

    public function retries(): int
    {
        return max(0, min(10, (int) $this->data['network']['retries']));
    }

    public function providerOptions(?Provider $provider = null): array
    {
        return $this->data[($provider ?? $this->provider())->value] ?? [];
    }

    /** Stable hash used to rebuild cached clients when the setup changes. */
    public function fingerprint(): string
    {
        return hash('xxh128', json_encode($this->data, \JSON_THROW_ON_ERROR));
    }

    private static function merge(array $base, array $over): array
    {
        foreach ($over as $key => $value) {
            if (\is_array($value) && isset($base[$key]) && \is_array($base[$key]) && !array_is_list($base[$key])) {
                $base[$key] = self::merge($base[$key], $value);
            } elseif (\array_key_exists($key, $base)) {
                $base[$key] = $value;
            }
        }

        return $base;
    }
}
