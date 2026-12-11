<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Integration;

use Catlyn\CloudStorageBundle\Security\AccessGuard;
use Catlyn\Model\User;
use Vezo\CatlynWorkspaceBundle\Menu\MenuItem;
use Vezo\CatlynWorkspaceBundle\Menu\MenuProviderInterface;

/** Sidebar entry in the Catlyn workspace. Only registered when the workspace bundle is installed. */
final class WorkspaceMenuProvider implements MenuProviderInterface
{
    public function items(User $user): iterable
    {
        yield new MenuItem(
            'cloud-storage',
            'configuration',
            'Cloud Storage',
            href: '/admin/catlyn/cloud-storage',
            icon: '/bundles/catlyncloudstorage/img/cloud-storage.svg',
            permission: AccessGuard::PERMISSION,
            order: 400,
        );
    }
}
