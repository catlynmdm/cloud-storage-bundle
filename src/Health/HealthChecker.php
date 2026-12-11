<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Health;

use Catlyn\CloudStorageBundle\Config\SettingsRepository;
use Catlyn\CloudStorageBundle\Migration\MigrationRunRepository;
use Catlyn\CloudStorageBundle\Security\SecretBox;
use Catlyn\CloudStorageBundle\Storage\ConnectionTester;
use Doctrine\DBAL\Connection;

/**
 * One place that answers "is cloud storage healthy right now?" for the dashboard, the CLI and monitoring.
 */
class HealthChecker
{
    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly SecretBox $secrets,
        private readonly ConnectionTester $tester,
        private readonly MigrationRunRepository $runs,
        private readonly Connection $db,
    ) {
    }

    /** @return array{status: string, checks: list<array<string, mixed>>, checkedAt: string} */
    public function check(bool $live = true): array
    {
        $checks = [];
        $settings = $this->settings->load();

        $tables = [SettingsRepository::TABLE, MigrationRunRepository::TABLE, \Catlyn\CloudStorageBundle\Log\ActivityLog::TABLE];
        $missing = array_values(array_diff($tables, $this->existingTables()));
        $checks[] = $missing === []
            ? $this->ok('install', 'Bundle installed', 'Settings, activity log and migration tables are in place.')
            : $this->err('install', 'Bundle installed', 'Missing tables: ' . implode(', ', $missing) . '.', 'Run: bin/console catlyn:bundle:install CatlynCloudStorageBundle');

        $checks[] = $this->secrets->hasDedicatedKey()
            ? $this->ok('key', 'Credential encryption', 'Stored credentials are encrypted with CATLYN_CLOUD_STORAGE_KEY.')
            : $this->warn('key', 'Credential encryption', 'Credentials are encrypted with a key derived from APP_SECRET. Rotating APP_SECRET would make them unreadable.', 'Set CATLYN_CLOUD_STORAGE_KEY (php -r "echo base64_encode(random_bytes(32));") before saving credentials, or use env: references.');

        $provider = $settings->provider();
        $checks[] = $provider->isInstalled()
            ? $this->ok('package', $provider->label() . ' support', 'Package ' . $provider->requiredPackage() . ' is installed.')
            : $this->err('package', $provider->label() . ' support', 'Package ' . $provider->requiredPackage() . ' is missing.', 'Run: composer require ' . $provider->requiredPackage());

        if (!$settings->isEnabled()) {
            $checks[] = $this->info('mode', 'Storage mode', 'Cloud storage is off. All files are on this server.');
        } else {
            $names = implode(', ', array_map(static fn ($t) => $t->label(), $settings->storages()));
            $checks[] = $this->info('mode', 'Storage mode', sprintf('%s, bucket "%s". In the cloud: %s.', $provider->label(), $settings->bucket(), $names));

            if ($live && $provider->isInstalled()) {
                $test = $this->tester->test($settings);
                $failed = array_values(array_filter($test['steps'], static fn ($s) => $s['status'] === 'failed'));
                $checks[] = $failed === []
                    ? $this->ok('live', 'Live round trip', sprintf('Upload, read and delete worked in %d ms.', $test['durationMs']))
                    : $this->err('live', 'Live round trip', $failed[0]['label'] . ': ' . $failed[0]['message'], $failed[0]['fix'] ?? null);
            }

            if ($settings->readFallback()) {
                $open = array_filter($settings->storages(), fn ($t) => $this->lastFinishedCopy($t->value) === null);
                $checks[] = $open === []
                    ? $this->info('fallback', 'Local read fallback', 'Every cloud storage has a finished copy. You can turn the local fallback off to save a lookup on missing files.')
                    : $this->warn('fallback', 'Local read fallback', 'Files not copied yet are still read from this server. That is expected while you migrate.', 'Run the copy for: ' . implode(', ', array_map(static fn ($t) => $t->value, $open)) . '.');
            }
        }

        foreach ($this->runs->latest(10) as $run) {
            if ($run['status'] === 'finished_with_errors' || $run['status'] === 'failed') {
                $checks[] = $this->warn('migration_' . $run['id'], 'Last copy of ' . $run['storage'], sprintf('%d files failed in run #%d.', $run['failed'], $run['id']), 'Run the copy again. Finished files are skipped, so only the failed ones are retried.');
                break;
            }
        }

        $worst = 'ok';
        foreach ($checks as $c) {
            if ($c['status'] === 'error') {
                $worst = 'error';
                break;
            }
            if ($c['status'] === 'warning') {
                $worst = 'warning';
            }
        }

        return ['status' => $worst, 'checks' => $checks, 'checkedAt' => gmdate('c')];
    }

    private function lastFinishedCopy(string $storage): ?array
    {
        foreach ($this->runs->latest(100) as $run) {
            if ($run['storage'] === $storage && $run['direction'] === 'to-cloud' && $run['status'] === 'finished' && !$run['dry_run']) {
                return $run;
            }
        }

        return null;
    }

    private function existingTables(): array
    {
        try {
            return $this->db->createSchemaManager()->listTableNames();
        } catch (\Throwable) {
            return [];
        }
    }

    private function ok(string $k, string $l, string $m): array
    {
        return ['key' => $k, 'label' => $l, 'status' => 'ok', 'message' => $m];
    }

    private function info(string $k, string $l, string $m): array
    {
        return ['key' => $k, 'label' => $l, 'status' => 'info', 'message' => $m];
    }

    private function warn(string $k, string $l, string $m, ?string $fix = null): array
    {
        return ['key' => $k, 'label' => $l, 'status' => 'warning', 'message' => $m, 'fix' => $fix];
    }

    private function err(string $k, string $l, string $m, ?string $fix = null): array
    {
        return ['key' => $k, 'label' => $l, 'status' => 'error', 'message' => $m, 'fix' => $fix];
    }
}
