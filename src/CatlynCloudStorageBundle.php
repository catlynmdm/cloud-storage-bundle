<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle;

use Catlyn\CloudStorageBundle\DependencyInjection\Compiler\DecorateStoragesPass;
use Catlyn\CloudStorageBundle\Installer\Installer;
use Catlyn\Extension\Bundle\AbstractCatlynBundle;
use Catlyn\Extension\Bundle\Installer\InstallerInterface;
use Catlyn\Extension\Bundle\CatlynBundleAdminClassicInterface;
use Catlyn\Extension\Bundle\Traits\BundleAdminClassicTrait;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;

final class CatlynCloudStorageBundle extends AbstractCatlynBundle implements CatlynBundleAdminClassicInterface
{
    use BundleAdminClassicTrait;

    public const VERSION = '1.0.0';

    public function getNiceName(): string
    {
        return 'Catlyn Cloud Storage';
    }

    public function getDescription(): string
    {
        return 'Keep assets, thumbnails and versions on Amazon S3, Azure Blob Storage or Google Cloud Storage.';
    }

    public function getVersion(): string
    {
        return self::VERSION;
    }

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }

    public function getJsPaths(): array
    {
        return ['/bundles/catlyncloudstorage/js/classic-admin.js'];
    }

    public function getCssPaths(): array
    {
        return ['/bundles/catlyncloudstorage/css/classic-admin.css'];
    }

    public function getInstaller(): ?InstallerInterface
    {
        return $this->container->get(Installer::class);
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        // Runs before decorators are resolved, after the flysystem bundle has defined the storages.
        $container->addCompilerPass(new DecorateStoragesPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -10);
    }
}
