<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Storage;

use Catlyn\CloudStorageBundle\Config\Provider;
use Catlyn\CloudStorageBundle\Exception\ConfigurationException;

/**
 * Turns SDK exceptions into a short message plus what to do about it.
 * Works on class names so providers that are not installed don't break anything.
 */
final class ErrorTranslator
{
    /** @return array{code: string, message: string, fix: string, detail: string} */
    public function translate(\Throwable $e, ?Provider $provider = null): array
    {
        $detail = $this->detail($e);

        foreach ($this->chain($e) as $ex) {
            if ($ex instanceof ConfigurationException) {
                return $this->out('configuration', $ex->getMessage(), 'Fix the setting mentioned above and try again.', $detail);
            }

            $code = $this->providerCode($ex);
            if ($code !== null && ($known = $this->byCode($code, $provider)) !== null) {
                return $this->out($code, $known[0], $known[1], $detail);
            }

            $class = $ex::class;
            if (str_contains($class, 'CredentialsException') || str_contains($class, 'CredentialUnavailableException')) {
                return $this->out('no_identity', 'No cloud identity is available on this server.', 'Attach an IAM role / managed identity / service account to the server or pod, or switch to access keys.', $detail);
            }
            if (str_contains($class, 'AuthenticationFailedException')) {
                return $this->out('identity_failed', 'Azure did not accept the sign-in for this app or identity.', 'Check the tenant ID, client ID and secret, and that the identity is allowed to sign in.', $detail);
            }
            if (str_contains($class, 'InvalidConnectionStringException')) {
                return $this->out('bad_connection_string', 'The Azure connection string is incomplete.', 'Copy the full connection string from the storage account, Security + networking, Access keys.', $detail);
            }
            if (str_contains($class, 'ConnectException') || (method_exists($ex, 'isConnectionError') && $ex->isConnectionError())) {
                $text = $ex->getMessage() . ' ' . $detail;
                if (preg_match('/cURL error 28\b|timed out/i', $text)) {
                    return $this->out('timeout', 'The storage service did not answer in time.', 'Check the endpoint address and port, and that no firewall or proxy drops the connection from this server.', $detail);
                }
                if (preg_match('/cURL error 6\b|could not resolve host/i', $text)) {
                    return $this->out('unknown_host', 'The address of the storage service could not be found.', 'Check the endpoint and the region for typing mistakes, and that DNS works on this server.', $detail);
                }

                return $this->out('unreachable', 'Catlyn could not reach the storage service.', 'Check the endpoint or region, DNS, and that outbound HTTPS (port 443) is allowed from this server, including any proxy.', $detail);
            }
            if (str_contains($ex->getMessage(), 'Could not load the default credentials')) {
                return $this->out('no_identity', 'No Google credentials were found on this server.', 'Attach a service account to the VM or GKE workload, set GOOGLE_APPLICATION_CREDENTIALS, or paste a service account key.', $detail);
            }
        }

        return $this->out('unknown', 'The storage service returned an error.', 'Check the details below. If it persists, run bin/console catlyn:cloud-storage:test -vvv for the full trace.', $detail);
    }

    private function byCode(string $code, ?Provider $provider): ?array
    {
        $bucketWord = $provider === Provider::Azure ? 'container' : 'bucket';

        return match ($code) {
            'InvalidAccessKeyId' => ['The access key ID is not known to the provider.', 'Copy the access key ID again from your IAM user or the provider console. Check you picked the right endpoint for S3-compatible services.'],
            'SignatureDoesNotMatch' => ['The secret access key does not match the access key ID.', 'Paste the secret again. Make sure there are no spaces at the start or end.'],
            'AccessDenied', 'AllAccessDisabled', '403' => ['The credentials work, but they are not allowed to use this ' . $bucketWord . '.', 'Grant list, read, write and delete on the ' . $bucketWord . ' (for S3: s3:ListBucket, s3:GetObject, s3:PutObject, s3:DeleteObject). Check the ' . $bucketWord . ' name too: a misspelled name can give the same answer.'],
            'NoSuchBucket', 'ContainerNotFound', '404' => ['The ' . $bucketWord . ' does not exist, or it is in another account or project.', 'Check the spelling, or create the ' . $bucketWord . ' first. Catlyn does not create it for you.'],
            'PermanentRedirect', 'AuthorizationHeaderMalformed', 'IllegalLocationConstraintException' => ['The bucket is in a different region than the one entered.', 'Set the region to the one shown on the bucket in the S3 console.'],
            'AccessControlListNotSupported' => ['This bucket has ACLs turned off, but Catlyn is set to use them.', 'Under Advanced, set Object permissions to "Bucket policy (ACLs disabled)".'],
            'ExpiredToken', 'TokenRefreshRequired' => ['The temporary credentials have expired.', 'Use long-lived keys or the server identity (IAM role) so tokens are refreshed for you.'],
            'RequestTimeTooSkewed' => ['This server clock is out of sync with the provider.', 'Enable time sync (NTP / chrony) on the server.'],
            'AuthenticationFailed', 'InvalidAuthenticationInfo' => ['Azure did not accept the key or token.', 'Copy the account key, connection string or SAS token again. SAS tokens also stop working after their expiry date.'],
            'AuthorizationFailure', 'AuthorizationPermissionMismatch', 'InsufficientAccountPermissions' => ['The Azure identity is signed in but not allowed to use this container.', 'Give it the "Storage Blob Data Contributor" role on the storage account or container. Role changes can take a few minutes.'],
            'AuthorizationSourceIPMismatch' => ['The storage account firewall blocks this server.', 'In the storage account Networking settings, allow this server IP or its virtual network.'],
            'AccountIsDisabled' => ['The Azure storage account is disabled.', 'Re-enable the account in the Azure portal.'],
            '401' => ['The provider did not accept the credentials.', 'Paste the key again, or check that the service account still exists and is enabled.'],
            default => null,
        };
    }

    private function providerCode(\Throwable $e): ?string
    {
        if (method_exists($e, 'getAwsErrorCode') && $e->getAwsErrorCode()) {
            return (string) $e->getAwsErrorCode();
        }
        if (property_exists($e, 'errorCodeValue') && $e->errorCodeValue) {
            return (string) $e->errorCodeValue;
        }
        if (str_starts_with($e::class, 'Google\\Cloud\\') && \in_array($e->getCode(), [401, 403, 404], true)) {
            return (string) $e->getCode();
        }

        return null;
    }

    /** @return iterable<\Throwable> */
    private function chain(\Throwable $e): iterable
    {
        for ($i = 0; $e && $i < 10; ++$i, $e = $e->getPrevious()) {
            yield $e;
        }
    }

    private function detail(\Throwable $e): string
    {
        $root = $e;
        while ($root->getPrevious()) {
            $root = $root->getPrevious();
        }
        $msg = trim(preg_replace('/\s+/', ' ', $root->getMessage()) ?? '');
        // Never echo anything that looks like a key or signature back to the browser.
        $msg = preg_replace('/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?(-----END [A-Z ]*PRIVATE KEY-----|$)/s', '[hidden]', $msg) ?? $msg;
        $msg = preg_replace('/(?<![A-Za-z0-9])(AccountKey|SharedAccessSignature|sig|Signature|X-Amz-Signature|X-Amz-Credential|X-Amz-Security-Token|private_key|client_secret|secret_access_key|SecretAccessKey)["\']?\s*[:=]\s*["\']?[^&;\s"\'<]+/i', '$1=[hidden]', $msg) ?? $msg;

        return mb_substr($msg, 0, 500);
    }

    private function out(string $code, string $message, string $fix, string $detail): array
    {
        return ['code' => $code, 'message' => $message, 'fix' => $fix, 'detail' => $detail];
    }
}
