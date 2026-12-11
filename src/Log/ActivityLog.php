<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Log;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * Audit trail shown on the dashboard: who changed what, test results, migrations.
 */
class ActivityLog
{
    public const TABLE = 'catlyn_cloud_storage_log';

    public function __construct(
        private readonly Connection $db,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function record(string $action, string $message, string $level = 'info', array $context = [], ?int $userId = null, ?string $userName = null): void
    {
        $this->logger->log($level === 'error' ? 'error' : 'info', '[cloud-storage] ' . $message, $context);

        try {
            $this->db->insert(self::TABLE, [
                'created_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
                'user_id' => $userId,
                'user_name' => $userName ? mb_substr($userName, 0, 190) : null,
                'action' => mb_substr($action, 0, 64),
                'level' => $level,
                'message' => mb_substr($message, 0, 1000),
                'context' => $context ? json_encode($context, \JSON_UNESCAPED_SLASHES | \JSON_PARTIAL_OUTPUT_ON_ERROR) : null,
            ]);
        } catch (DbalException $e) {
            $this->logger->warning('Could not write cloud storage activity log.', ['exception' => $e]);
        }
    }

    /** @return list<array<string, mixed>> */
    public function latest(int $limit = 50): array
    {
        try {
            $rows = $this->db->fetchAllAssociative(
                'SELECT id, created_at, user_name, action, level, message, context FROM ' . self::TABLE . ' ORDER BY id DESC LIMIT ' . max(1, min(500, $limit))
            );
        } catch (DbalException) {
            return [];
        }

        return array_map(static function (array $r) {
            $r['context'] = $r['context'] ? json_decode((string) $r['context'], true) : null;

            return $r;
        }, $rows);
    }

    public function prune(int $keepDays = 180): int
    {
        return (int) $this->db->executeStatement(
            'DELETE FROM ' . self::TABLE . ' WHERE created_at < :d',
            ['d' => (new \DateTimeImmutable('-' . max(1, $keepDays) . ' days'))->format('Y-m-d H:i:s')]
        );
    }
}
