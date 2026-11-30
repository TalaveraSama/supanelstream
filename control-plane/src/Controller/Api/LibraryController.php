<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Tenant;
use App\Entity\User;
use App\Library\LibraryScanner;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class LibraryController
{
    public function __construct(
        private readonly Security $security,
        private readonly LibraryScanner $scanner,
    ) {
    }

    #[Route('/api/v1/library/scan', name: 'api_library_scan', methods: ['POST'])]
    public function scan(Request $request): JsonResponse
    {
        $user = $this->security->getUser();
        if (!$user instanceof User || !$this->security->isGranted('ROLE_ADMIN')) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], Response::HTTP_FORBIDDEN);
        }

        $data = json_decode($request->getContent(), true);
        $path = is_array($data) && isset($data['path']) ? (string) $data['path'] : null;
        $dryRun = is_array($data) && (bool) ($data['dry_run'] ?? false);
        $enrich = is_array($data) && (bool) ($data['enrich'] ?? true);

        $result = $this->scanner->scan($user->tenant(), $path, $dryRun, $enrich);

        return isset($result['error'])
            ? new JsonResponse($result, Response::HTTP_UNPROCESSABLE_ENTITY)
            : new JsonResponse(['data' => $result]);
    }
}
