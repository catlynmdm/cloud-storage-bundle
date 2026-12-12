<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Storage;

use Catlyn\CloudStorageBundle\Config\DeliveryMode;
use Catlyn\CloudStorageBundle\Config\Provider;
use Catlyn\CloudStorageBundle\Config\Settings;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;

/**
 * Runs a real round trip against the bucket before anything is saved or switched on.
 * Everything happens under <prefix>/.catlyn-check/ and is cleaned up afterwards.
 */
class ConnectionTester
{
    public function __construct(
        private readonly AdapterFactory $factory,
        private readonly ErrorTranslator $errors,
    ) {
    }

    /**
     * @return array{ok: bool, steps: list<array<string, mixed>>, durationMs: int}
     */
    public function test(Settings $settings): array
    {
        $started = hrtime(true);
        $steps = [];
        $fs = null;
        $probe = 'probe-' . bin2hex(random_bytes(6)) . '.txt';
        $payload = 'Catlyn cloud storage check ' . gmdate('c');
        $prefix = ltrim($settings->prefix() . '/.catlyn-check', '/');
        $label = $settings->provider() === Provider::Azure ? 'container' : 'bucket';

        $run = function (string $key, string $title, callable $fn) use (&$steps, $settings): bool {
            $t = hrtime(true);
            try {
                $note = $fn();
                $steps[] = ['key' => $key, 'label' => $title, 'status' => 'ok', 'ms' => $this->ms($t), 'message' => \is_string($note) ? $note : null];

                return true;
            } catch (\Throwable $e) {
                $steps[] = ['key' => $key, 'label' => $title, 'status' => 'failed', 'ms' => $this->ms($t)] + $this->forStep($key, $this->errors->translate($e, $settings->provider()), $settings);

                return false;
            }
        };

        // One attempt per request: a wrong endpoint should be reported after one timeout, not after every retry.
        $probeSettings = $settings->with(['network' => ['retries' => 0]]);

        $ok = $run('connect', 'Sign in to ' . $settings->provider()->label(), function () use (&$fs, $probeSettings, $prefix) {
            $adapter = $this->factory->createAdapter($probeSettings, $prefix);
            $fs = new Filesystem($adapter, [], null, $adapter, $adapter);
        })
        && $run('list', 'Open the ' . $label . ' "' . $settings->bucket() . '"', function () use (&$fs) {
            /** @var FilesystemOperator $fs */
            foreach ($fs->listContents('', false) as $item) {
                break;
            }
        })
        && $run('write', 'Upload a small test file', fn () => $fs->write($probe, $payload))
        && $run('read', 'Read the test file back', function () use (&$fs, $probe, $payload) {
            if ($fs->read($probe) !== $payload) {
                throw new \RuntimeException('The file read back did not match what was written. Check for a proxy or transformation in front of the storage.');
            }
        });

        if ($ok) {
            $this->deliveryStep($settings, $fs, $probe, $payload, $steps, $prefix);
        }

        // Nothing to clean up when the upload itself failed.
        if ($fs !== null && \in_array(['write', 'ok'], array_map(static fn ($s) => [$s['key'], $s['status']], $steps), true)) {
            $run('delete', 'Remove the test file', fn () => $fs->delete($probe));
        }

        $failed = array_filter($steps, static fn ($s) => $s['status'] === 'failed');

        return ['ok' => $failed === [], 'steps' => $steps, 'durationMs' => $this->ms($started)];
    }

    private function deliveryStep(Settings $settings, FilesystemOperator $fs, string $probe, string $payload, array &$steps, string $prefix): void
    {
        $mode = $settings->deliveryMode();
        if ($mode === DeliveryMode::App) {
            return;
        }

        $t = hrtime(true);
        $step = ['key' => 'delivery', 'label' => match ($mode) {
            DeliveryMode::Signed => 'Create a signed link',
            DeliveryMode::Cdn => 'Fetch the test file through the CDN',
            default => 'Fetch the test file from its public address',
        }];

        try {
            $url = match ($mode) {
                DeliveryMode::Signed => $fs->temporaryUrl($probe, new \DateTimeImmutable('+5 minutes')),
                DeliveryMode::Cdn => $settings->cdnBaseUrl() . '/' . $prefix . '/' . $probe,
                default => $fs->publicUrl($probe),
            };
        } catch (\Throwable $e) {
            $steps[] = $step + ['status' => 'failed', 'ms' => $this->ms($t)] + $this->errors->translate($e, $settings->provider());

            return;
        }

        if (!class_exists(\GuzzleHttp\Client::class)) {
            $steps[] = $step + ['status' => 'ok', 'ms' => $this->ms($t), 'message' => 'Link created. It was not opened because no HTTP client is installed.'];

            return;
        }

        try {
            $response = (new \GuzzleHttp\Client(['timeout' => 10, 'http_errors' => false]))->get($url);
            $code = $response->getStatusCode();
            $body = (string) $response->getBody();
        } catch (\Throwable $e) {
            $steps[] = $step + ['status' => 'warning', 'ms' => $this->ms($t), 'message' => 'The link could not be opened from this server.', 'fix' => 'Check that the address is reachable. Browsers may still be able to open it.'];

            return;
        }

        if ($code === 200 && $body === $payload) {
            $steps[] = $step + ['status' => 'ok', 'ms' => $this->ms($t), 'message' => 'Files open correctly from ' . parse_url($url, \PHP_URL_HOST) . '.'];
        } else {
            $steps[] = $step + ['status' => 'warning', 'ms' => $this->ms($t),
                'message' => sprintf('The address answered with HTTP %d, so visitors would not see the files.', $code),
                'fix' => match ($mode) {
                    DeliveryMode::Cdn => 'Point the CDN origin at the bucket and the same folder prefix, and allow it to read objects.',
                    DeliveryMode::PublicBucket => 'Allow public read on the bucket (bucket policy / public access level), or choose "Through Catlyn" or signed links.',
                    default => 'Check the clock on this server and that the credentials can sign links.',
                }];
        }
    }

    /**
     * "Not allowed" means something different per step: a read-only key opens the bucket but cannot upload.
     *
     * @param array{code: string, message: string, fix: string, detail: string} $error
     *
     * @return array{code: string, message: string, fix: string, detail: string}
     */
    private function forStep(string $step, array $error, Settings $settings): array
    {
        $denied = ['AccessDenied', 'AllAccessDisabled', '403', 'AuthorizationFailure', 'AuthorizationPermissionMismatch', 'InsufficientAccountPermissions'];
        $actions = [
            'write' => ['upload files', 'write', 's3:PutObject'],
            'read' => ['read files', 'read', 's3:GetObject'],
            'delete' => ['delete files', 'delete', 's3:DeleteObject'],
        ];
        if (!isset($actions[$step]) || !\in_array($error['code'], $denied, true)) {
            return $error;
        }

        [$what, $right, $s3Action] = $actions[$step];
        $provider = $settings->provider();
        $bucketWord = $provider === Provider::Azure ? 'container' : 'bucket';
        $error['message'] = sprintf('The credentials can open the %s, but they are not allowed to %s.', $bucketWord, $what);
        $error['fix'] = sprintf('Grant %s access on the %s%s. Catlyn needs list, read, write and delete.', $right, $bucketWord, $provider === Provider::S3 ? ' (' . $s3Action . ')' : '');

        return $error;
    }

    private function ms(int $start): int
    {
        return (int) round((hrtime(true) - $start) / 1e6);
    }
}
