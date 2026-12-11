<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;

/**
 * Progress of copy runs, so the dashboard can follow a migration started from the CLI or the UI.
 */
class MigrationRunRepository
{
    public const TABLE = 'catlyn_cloud_storage_migration_run';

    public function __construct(private readonly Connection $db)
    {
    }

    public function create(string $storage, string $direction, bool $dryRun, string $status = 'queued'): int
    {
        $now = $this->now();
        $this->db->insert(self::TABLE, [
            'storage' => $storage,
            'direction' => $direction,
            'status' => $status,
            'dry_run' => $dryRun ? 1 : 0,
            'created_at' => $now,
            'updated_at' => $now,
            'host' => mb_substr((string) gethostname(), 0, 190),
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function start(int $id, ?int $total): void
    {
        $this->db->update(self::TABLE, [
            'status' => 'running', 'started_at' => $this->now(), 'updated_at' => $this->now(), 'total' => $total, 'pid' => getmypid() ?: null,
        ], ['id' => $id]);
    }

    public function progress(int $id, MigrationResult $r): void
    {
        $this->db->update(self::TABLE, [
            'copied' => $r->copied, 'skipped' => $r->skipped, 'failed' => $r->failed, 'bytes' => $r->bytes,
            'last_path' => $r->lastPath ? mb_substr($r->lastPath, 0, 1000) : null,
            'updated_at' => $this->now(),
        ], ['id' => $id]);
    }

    public function finish(int $id, MigrationResult $r, string $status, ?string $message = null): void
    {
        $this->progress($id, $r);
        $this->db->update(self::TABLE, [
            'status' => $status,
            'finished_at' => $this->now(),
            'message' => $message ? mb_substr($message, 0, 1000) : null,
            'failures' => $r->failures ? json_encode(\array_slice($r->failures, 0, 200), \JSON_UNESCAPED_SLASHES) : null,
        ], ['id' => $id]);
    }

    public function requestStop(int $id): bool
    {
        return $this->db->executeStatement(
            'UPDATE ' . self::TABLE . " SET status = 'stopping', updated_at = :now WHERE id = :id AND status IN ('queued', 'running')",
            ['id' => $id, 'now' => $this->now()]
        ) > 0;
    }

    public function isStopRequested(int $id): bool
    {
        return $this->db->fetchOne('SELECT status FROM ' . self::TABLE . ' WHERE id = :id', ['id' => $id]) === 'stopping';
    }

    public function find(int $id): ?array
    {
        $row = $this->db->fetchAssociative('SELECT * FROM ' . self::TABLE . ' WHERE id = :id', ['id' => $id]);

        return $row ? $this->hydrate($row) : null;
    }

    /** @return list<array<string, mixed>> */
    public function latest(int $limit = 20): array
    {
        try {
            $rows = $this->db->fetchAllAssociative('SELECT * FROM ' . self::TABLE . ' ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)));
        } catch (DbalException) {
            return [];
        }

        return array_map($this->hydrate(...), $rows);
    }

    /** A run counts as stale when it has not reported progress for 10 minutes (killed worker, reboot). */
    public function activeFor(string $storage): ?array
    {
        $row = $this->db->fetchAssociative(
            'SELECT * FROM ' . self::TABLE . " WHERE storage = :s AND status IN ('queued', 'running', 'stopping') AND updated_at > :fresh ORDER BY id DESC LIMIT 1",
            ['s' => $storage, 'fresh' => (new \DateTimeImmutable('-10 minutes'))->format('Y-m-d H:i:s')]
        );

        return $row ? $this->hydrate($row) : null;
    }

    private function hydrate(array $row): array
    {
        foreach (['id', 'total', 'copied', 'skipped', 'failed', 'bytes', 'pid'] as $k) {
            $row[$k] = $row[$k] === null ? null : (int) $row[$k];
        }
        $row['dry_run'] = (bool) $row['dry_run'];
        $row['failures'] = $row['failures'] ? json_decode((string) $row['failures'], true) : [];
        $done = (int) $row['copied'] + (int) $row['skipped'] + (int) $row['failed'];
        $row['percent'] = $row['total'] ? min(100, (int) floor($done * 100 / max(1, $row['total']))) : null;

        return $row;
    }

    private function now(): string
    {
        return (new \DateTimeImmutable())->format('Y-m-d H:i:s');
    }
}
