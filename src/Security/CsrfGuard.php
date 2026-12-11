<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Own CSRF token for the API, plus the classic admin token when that bundle is present,
 * because its listener checks every non-GET request under /admin.
 */
class CsrfGuard
{
    public const TOKEN_ID = 'catlyn_cloud_storage';
    public const HEADER = 'X-Catlyn-Csrf';

    public function __construct(
        private readonly CsrfTokenManagerInterface $tokens,
        private readonly ?object $adminCsrf = null,
    ) {
    }

    public function token(): string
    {
        return $this->tokens->getToken(self::TOKEN_ID)->getValue();
    }

    public function adminToken(Request $request): ?string
    {
        if (!$this->adminCsrf || !$request->hasSession() || !method_exists($this->adminCsrf, 'getCsrfToken')) {
            return null;
        }

        return $this->adminCsrf->getCsrfToken($request->getSession());
    }

    public function check(Request $request): void
    {
        $value = (string) $request->headers->get(self::HEADER, '');
        if ($value === '' || !$this->tokens->isTokenValid(new CsrfToken(self::TOKEN_ID, $value))) {
            throw new AccessDeniedException('Your session has expired. Reload the page and try again.');
        }
    }
}
