<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\DependencyInjection;

use Catlyn\CloudStorageBundle\Integration\WorkspaceMenuProvider;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;
use Vezo\CatlynWorkspaceBundle\Menu\MenuProviderInterface;

final class CatlynCloudStorageExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        (new YamlFileLoader($container, new FileLocator(\dirname(__DIR__, 2) . '/config')))->load('services.yaml');

        if (interface_exists(MenuProviderInterface::class)) {
            $container->register(WorkspaceMenuProvider::class, WorkspaceMenuProvider::class)
                ->addTag('catlyn_workspace.menu_provider');
        }
    }
}
