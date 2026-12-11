<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\DependencyInjection\Compiler;

use Catlyn\CloudStorageBundle\Config\StorageTarget;
use Catlyn\CloudStorageBundle\Storage\StorageRouter;
use Catlyn\CloudStorageBundle\Storage\SwitchableFilesystem;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Wraps each supported Catlyn storage service in a SwitchableFilesystem.
 * The original local filesystem stays available as the ".inner" service for fallback and migration.
 */
final class DecorateStoragesPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(StorageRouter::class)) {
            return;
        }

        $locals = [];
        foreach (StorageTarget::cases() as $target) {
            $id = $target->serviceId();
            if (!$container->has($id)) {
                continue;
            }

            $decoratorId = 'catlyn_cloud_storage.storage.' . $target->value;
            $innerId = $decoratorId . '.inner';

            $container->setDefinition($decoratorId, (new Definition(SwitchableFilesystem::class))
                ->setDecoratedService($id, $innerId)
                ->setArguments([$target->value, new Reference(StorageRouter::class), new Reference($innerId)])
                ->setPublic(true));

            $locals[$target->value] = new Reference($innerId);
        }

        $container->getDefinition(StorageRouter::class)
            ->setArgument('$localStorages', ServiceLocatorTagPass::register($container, $locals));
    }
}
