<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Migrations;

use Catlyn\CloudStorageBundle\Installer\Schema;
use Doctrine\DBAL\Schema\Schema as DbSchema;
use Catlyn\Migrations\BundleAwareMigration;
use Catlyn\Model\User\Permission\Definition;

final class Version20261211000000 extends BundleAwareMigration
{
    public function getDescription(): string
    {
        return 'Catlyn Cloud Storage: settings, activity log and migration run tables, plus the permission.';
    }

    protected function getBundleName(): string
    {
        return 'CatlynCloudStorageBundle';
    }

    public function up(DbSchema $schema): void
    {
        foreach (Schema::createStatements() as $sql) {
            $this->addSql($sql);
        }

        Definition::create(Schema::PERMISSION)->setCategory(Schema::PERMISSION_CATEGORY)->save();
    }

    public function down(DbSchema $schema): void
    {
        // Settings point at real buckets; dropping them on a rollback would be surprising.
        $this->write('Tables are kept on purpose. Drop catlyn_cloud_storage_* manually if needed.');
    }
}
