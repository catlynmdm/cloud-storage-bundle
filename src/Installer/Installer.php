<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Installer;

use Catlyn\CloudStorageBundle\Migrations\Version20261211000000;
use Doctrine\DBAL\Connection;
use Catlyn\Extension\Bundle\Installer\SettingsStoreAwareInstaller;
use Catlyn\Model\User\Permission\Definition;
use Symfony\Component\HttpKernel\Bundle\BundleInterface;

final class Installer extends SettingsStoreAwareInstaller
{
    public function __construct(BundleInterface $bundle, private readonly Connection $db)
    {
        parent::__construct($bundle);
    }

    public function getLastMigrationVersionClassName(): ?string
    {
        return Version20261211000000::class;
    }

    public function install(): void
    {
        foreach (Schema::createStatements() as $sql) {
            $this->db->executeStatement($sql);
        }

        Definition::create(Schema::PERMISSION)->setCategory(Schema::PERMISSION_CATEGORY)->save();

        parent::install();
    }

    /**
     * Uninstalling switches the bundle back to local storage but keeps tables, so files in the cloud
     * are never orphaned silently. Drop the tables by hand if you are sure.
     */
    public function uninstall(): void
    {
        if ($this->db->createSchemaManager()->tablesExist(['catlyn_cloud_storage_config'])) {
            $this->db->executeStatement("UPDATE catlyn_cloud_storage_config SET settings = JSON_SET(settings, '$.enabled', false), version = version + 1");
        }

        parent::uninstall();
    }

    public function needsReloadAfterInstall(): bool
    {
        return true;
    }
}
