<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Config;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Single-row store for the setup. Read once per request (and every 30s in long-running workers),
 * so every server in a cluster picks up a change without a shared cache.
 */
class SettingsRepository
{
    public const TABLE = 'catlyn_cloud_storage_config';
    private const WORKER_TTL = 30;

    private ?Settings $memo = null;
    private int $memoAt = 0;
    private int $version = 0;

    public function __construct(
        private readonly Connection $db,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function load(): Settings
    {
        if ($this->memo && (\PHP_SAPI !== 'cli' || time() - $this->memoAt < self::WORKER_TTL)) {
            return $this->memo;
        }

        try {
            $row = $this->db->fetchAssociative('SELECT settings, version FROM ' . self::TABLE . ' WHERE id = 1');
        } catch (DbalException $e) {
            // Not installed yet or DB unreachable: stay on local storage rather than break the site.
            $this->logger->warning('Cloud storage settings could not be read, using local storage.', ['exception' => $e]);
            $row = false;
        }

        $data = $row ? json_decode((string) $row['settings'], true) : null;
        $this->memo = \is_array($data) ? Settings::fromArray($data) : Settings::defaults();
        $this->version = $row ? (int) $row['version'] : 0;
        $this->memoAt = time();

        return $this->memo;
    }

    public function version(): int
    {
        $this->load();

        return $this->version;
    }

    public function save(Settings $settings, ?int $userId): int
    {
        $json = json_encode($settings->toArray(), \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES);
        $now = (new \DateTimeImmutable())->format('Y-m-d H:i:s');

        $this->db->executeStatement(
            'INSERT INTO ' . self::TABLE . ' (id, settings, version, updated_at, updated_by) VALUES (1, :s, 1, :now, :u)
             ON DUPLICATE KEY UPDATE settings = VALUES(settings), version = version + 1, updated_at = VALUES(updated_at), updated_by = VALUES(updated_by)',
            ['s' => $json, 'now' => $now, 'u' => $userId]
        );

        $this->reset();

        return $this->version();
    }

    public function updatedAt(): ?string
    {
        try {
            $value = $this->db->fetchOne('SELECT updated_at FROM ' . self::TABLE . ' WHERE id = 1');
        } catch (DbalException) {
            return null;
        }

        return $value ? (string) $value : null;
    }

    public function reset(): void
    {
        $this->memo = null;
    }
}
