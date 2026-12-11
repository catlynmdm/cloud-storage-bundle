<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Config;

use Catlyn\CloudStorageBundle\Exception\ValidationException;

/**
 * Checks a setup before it is tested or saved. Messages are written for the person filling the form.
 */
final class SettingsValidator
{
    /** @throws ValidationException */
    public function validate(Settings $settings, bool $requireSecrets = true): void
    {
        $errors = [];
        $provider = $settings->provider();
        $o = $settings->providerOptions();

        if (!$provider->isInstalled()) {
            $errors['provider'] = sprintf('%s support is not installed on this server. Run: composer require %s', $provider->label(), $provider->requiredPackage());
        }

        $errors += $this->validateBucket($provider, $settings->bucket());

        if ($settings->prefix() !== '' && !preg_match('#^[A-Za-z0-9._\-/]+$#', $settings->prefix())) {
            $errors['prefix'] = 'Use only letters, numbers, dots, dashes, underscores and slashes in the folder prefix.';
        }

        if ($settings->storages() === []) {
            $errors['storages'] = 'Pick at least one kind of file to keep in the cloud.';
        }

        $mode = $settings->deliveryMode();
        if ($mode === DeliveryMode::Cdn) {
            $cdn = $settings->cdnBaseUrl();
            if (!filter_var($cdn, \FILTER_VALIDATE_URL) || !str_starts_with($cdn, 'https://')) {
                $errors['delivery.cdnBaseUrl'] = 'Enter the CDN address starting with https://, for example https://cdn.example.com';
            }
        }
        if ($mode === DeliveryMode::Signed && $settings->signedTtl() < 60) {
            $errors['delivery.signedTtl'] = 'Signed links should last at least 60 seconds.';
        }

        if ($mode === DeliveryMode::Signed && $provider === Provider::Azure
            && !\in_array($settings->providerOptions()['authMode'] ?? '', ['shared_key', 'connection_string'], true)) {
            $errors['delivery.mode'] = 'Signed links on Azure need the storage account key (connection string or account key). Choose "Through Catlyn" for identity-based sign-in.';
        }

        $errors += match ($provider) {
            Provider::S3 => $this->validateS3($o, $requireSecrets),
            Provider::Azure => $this->validateAzure($o, $requireSecrets),
            Provider::Gcs => $this->validateGcs($o, $requireSecrets),
        };

        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }

    private function validateBucket(Provider $provider, string $bucket): array
    {
        if ($bucket === '') {
            return ['bucket' => $provider === Provider::Azure ? 'Enter the container name.' : 'Enter the bucket name.'];
        }
        $ok = match ($provider) {
            Provider::S3 => (bool) preg_match('/^[a-z0-9][a-z0-9.\-]{1,61}[a-z0-9]$/', $bucket),
            Provider::Azure => (bool) preg_match('/^(?!.*--)[a-z0-9][a-z0-9\-]{1,61}[a-z0-9]$/', $bucket) || $bucket === '$root',
            Provider::Gcs => (bool) preg_match('/^[a-z0-9][a-z0-9._\-]{1,220}[a-z0-9]$/', $bucket),
        };
        if ($ok) {
            return [];
        }

        return ['bucket' => match ($provider) {
            Provider::S3 => 'Bucket names are 3 to 63 lowercase letters, numbers, dots or dashes, and start and end with a letter or number.',
            Provider::Azure => 'Container names are 3 to 63 lowercase letters, numbers or single dashes, and start and end with a letter or number.',
            Provider::Gcs => 'Bucket names use lowercase letters, numbers, dots, dashes or underscores, and start and end with a letter or number.',
        }];
    }

    private function validateS3(array $o, bool $requireSecrets): array
    {
        $e = [];
        if (!preg_match('/^[a-z0-9\-]{2,32}$/', (string) $o['region'])) {
            $e['s3.region'] = 'Enter the bucket region, for example eu-central-1. S3-compatible services often accept "auto" or "us-east-1".';
        }
        $endpoint = trim((string) $o['endpoint']);
        if ($endpoint !== '' && !filter_var($endpoint, \FILTER_VALIDATE_URL)) {
            $e['s3.endpoint'] = 'Enter the full endpoint address, for example https://s3.eu-central-003.backblazeb2.com';
        }
        if (!\in_array($o['authMode'], ['keys', 'default_chain'], true)) {
            $e['s3.authMode'] = 'Choose how Catlyn signs in to S3.';
        }
        if ($o['authMode'] === 'keys') {
            if (trim((string) $o['accessKeyId']) === '') {
                $e['s3.accessKeyId'] = 'Enter the access key ID.';
            }
            if ($requireSecrets && (string) $o['secretAccessKey'] === '') {
                $e['s3.secretAccessKey'] = 'Enter the secret access key, or env:VARIABLE_NAME to read it from the server environment.';
            }
        }
        if (!\in_array($o['aclMode'], ['owner_enforced', 'acl'], true)) {
            $e['s3.aclMode'] = 'Choose how object permissions are handled.';
        }
        if (!\in_array($o['encryption'], ['none', 'AES256', 'aws:kms'], true)) {
            $e['s3.encryption'] = 'Choose an encryption option.';
        }
        if ($o['encryption'] === 'aws:kms' && trim((string) $o['kmsKeyId']) === '') {
            $e['s3.kmsKeyId'] = 'Enter the KMS key ARN or alias, or pick S3 managed encryption.';
        }

        return $e;
    }

    private function validateAzure(array $o, bool $requireSecrets): array
    {
        $e = [];
        $mode = (string) $o['authMode'];
        $needsAccount = \in_array($mode, ['shared_key', 'sas', 'managed_identity', 'workload_identity', 'service_principal'], true);
        if (!\in_array($mode, ['connection_string', 'shared_key', 'sas', 'managed_identity', 'workload_identity', 'service_principal'], true)) {
            $e['azure.authMode'] = 'Choose how Catlyn signs in to Azure.';
        }
        if ($needsAccount && trim((string) $o['endpoint']) === '' && !preg_match('/^[a-z0-9]{3,24}$/', (string) $o['accountName'])) {
            $e['azure.accountName'] = 'Enter the storage account name: 3 to 24 lowercase letters and numbers.';
        }
        $endpoint = trim((string) $o['endpoint']);
        if ($endpoint !== '' && !filter_var($endpoint, \FILTER_VALIDATE_URL)) {
            $e['azure.endpoint'] = 'Enter the full blob endpoint, for example https://myaccount.blob.core.windows.net';
        }
        $secret = match ($mode) {
            'connection_string' => ['connectionString', 'Paste the connection string from Access keys in the Azure portal.'],
            'shared_key' => ['accountKey', 'Enter the storage account key.'],
            'sas' => ['sasToken', 'Paste the SAS token. It needs read, write, delete, list, add and create permissions.'],
            'service_principal' => ['clientSecret', 'Enter the client secret of the app registration.'],
            default => null,
        };
        if ($secret && $requireSecrets && (string) $o[$secret[0]] === '') {
            $e['azure.' . $secret[0]] = $secret[1];
        }
        if ($mode === 'service_principal') {
            foreach (['tenantId' => 'Enter the directory (tenant) ID.', 'clientId' => 'Enter the application (client) ID.'] as $f => $msg) {
                if (!preg_match('/^[0-9a-fA-F\-]{36}$/', (string) $o[$f])) {
                    $e['azure.' . $f] = $msg;
                }
            }
        }
        if ($mode === 'managed_identity' && trim((string) $o['clientId']) !== '' && !preg_match('/^[0-9a-fA-F\-]{36}$/', (string) $o['clientId'])) {
            $e['azure.clientId'] = 'The client ID of a user-assigned identity looks like 00000000-0000-0000-0000-000000000000. Leave it empty for the system-assigned identity.';
        }

        return $e;
    }

    private function validateGcs(array $o, bool $requireSecrets): array
    {
        $e = [];
        if (!\in_array($o['authMode'], ['service_account', 'adc'], true)) {
            $e['gcs.authMode'] = 'Choose how Catlyn signs in to Google Cloud.';
        }
        if ($o['authMode'] === 'service_account' && $requireSecrets) {
            $json = (string) $o['serviceAccountJson'];
            if ($json === '') {
                $e['gcs.serviceAccountJson'] = 'Paste the service account key file (JSON), or env:VARIABLE_NAME.';
            } elseif (!str_starts_with($json, 'env:') && !str_starts_with($json, 'enc:')) {
                $data = json_decode($json, true);
                if (!\is_array($data) || ($data['type'] ?? '') !== 'service_account' || empty($data['private_key'])) {
                    $e['gcs.serviceAccountJson'] = 'This is not a service account key file. In Google Cloud go to IAM, Service accounts, Keys, Add key, JSON.';
                }
            }
        }
        $endpoint = trim((string) $o['apiEndpoint']);
        if ($endpoint !== '' && !filter_var($endpoint, \FILTER_VALIDATE_URL)) {
            $e['gcs.apiEndpoint'] = 'Enter the full API address, or leave it empty for Google Cloud.';
        }

        return $e;
    }
}
