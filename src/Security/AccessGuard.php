<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Security;

use Catlyn\Model\User;
use Catlyn\Security\User\User as SecurityUser;
use Catlyn\Tool\Authentication;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Only admins and users with the "catlyn_cloud_storage" permission may see or change the setup.
 */
class AccessGuard
{
    public const PERMISSION = 'catlyn_cloud_storage';

    public function __construct(private readonly ?Security $security = null)
    {
    }

    public function currentUser(?Request $request = null): ?User
    {
        $user = $this->security?->getUser();
        if ($user instanceof SecurityUser) {
            return $user->getUser();
        }

        // New Catlyn UI may run on its own firewall; the admin session is still valid there.
        return $request ? Authentication::authenticateSession($request) : null;
    }

    public function denyUnlessAllowed(?Request $request = null): User
    {
        $user = $this->currentUser($request);
        if (!$user instanceof User || !($user->isAdmin() || $user->isAllowed(self::PERMISSION))) {
            throw new AccessDeniedException('You need the "Cloud storage" permission to open this page.');
        }

        return $user;
    }
}
