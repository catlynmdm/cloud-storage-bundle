<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Installer;

/**
 * Table definitions shared by the installer and the Doctrine migration, so both stay idempotent.
 */
final class Schema
{
    public const PERMISSION = 'catlyn_cloud_storage';
    public const PERMISSION_CATEGORY = 'Catlyn';

    /**
     * @return list<string>
     */
    public static function createStatements(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS `catlyn_cloud_storage_config` (
                `id` TINYINT UNSIGNED NOT NULL,
                `settings` LONGTEXT NOT NULL,
                `version` INT UNSIGNED NOT NULL DEFAULT 1,
                `updated_at` DATETIME NOT NULL,
                `updated_by` INT UNSIGNED NULL,
                PRIMARY KEY (`id`)
            ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE IF NOT EXISTS `catlyn_cloud_storage_log` (
                `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                `created_at` DATETIME NOT NULL,
                `user_id` INT UNSIGNED NULL,
                `user_name` VARCHAR(190) NULL,
                `action` VARCHAR(64) NOT NULL,
                `level` VARCHAR(16) NOT NULL DEFAULT \'info\',
                `message` VARCHAR(1000) NOT NULL,
                `context` LONGTEXT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_created` (`created_at`)
            ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

            'CREATE TABLE IF NOT EXISTS `catlyn_cloud_storage_migration_run` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `storage` VARCHAR(32) NOT NULL,
                `direction` VARCHAR(16) NOT NULL,
                `status` VARCHAR(32) NOT NULL,
                `dry_run` TINYINT(1) NOT NULL DEFAULT 0,
                `created_at` DATETIME NOT NULL,
                `updated_at` DATETIME NOT NULL,
                `started_at` DATETIME NULL,
                `finished_at` DATETIME NULL,
                `total` INT UNSIGNED NULL,
                `copied` INT UNSIGNED NOT NULL DEFAULT 0,
                `skipped` INT UNSIGNED NOT NULL DEFAULT 0,
                `failed` INT UNSIGNED NOT NULL DEFAULT 0,
                `bytes` BIGINT UNSIGNED NOT NULL DEFAULT 0,
                `last_path` VARCHAR(1000) NULL,
                `message` VARCHAR(1000) NULL,
                `host` VARCHAR(190) NULL,
                `pid` INT UNSIGNED NULL,
                `failures` LONGTEXT NULL,
                PRIMARY KEY (`id`),
                KEY `idx_storage_status` (`storage`, `status`)
            ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ];
    }

    /**
     * @return list<string>
     */
    public static function tables(): array
    {
        return ['catlyn_cloud_storage_config', 'catlyn_cloud_storage_log', 'catlyn_cloud_storage_migration_run'];
    }
}
