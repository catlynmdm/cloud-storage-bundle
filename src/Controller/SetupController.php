<?php

declare(strict_types=1);

namespace Catlyn\CloudStorageBundle\Controller;

use Catlyn\CloudStorageBundle\Security\AccessGuard;
use Catlyn\CloudStorageBundle\Security\CsrfGuard;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The setup and status screen. Opened directly from the new Catlyn UI,
 * or inside a tab of the classic admin (?embed=1 drops the page chrome).
 */
#[Route('/admin/catlyn/cloud-storage', name: 'catlyn_cloud_storage_')]
final class SetupController extends AbstractController
{
    public function __construct(
        private readonly AccessGuard $access,
        private readonly CsrfGuard $csrf,
    ) {
    }

    #[Route('', name: 'page', methods: ['GET'])]
    public function page(Request $request): Response
    {
        $user = $this->access->denyUnlessAllowed($request);

        $response = $this->render('@CatlynCloudStorage/setup.html.twig', [
            'embed' => $request->query->getBoolean('embed'),
            'csrf' => $this->csrf->token(),
            'adminCsrf' => $this->csrf->adminToken($request),
            'apiBase' => $this->generateUrl('catlyn_cloud_storage_api_state'),
            'userName' => $user->getName(),
        ]);
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'same-origin');

        return $response;
    }
}
