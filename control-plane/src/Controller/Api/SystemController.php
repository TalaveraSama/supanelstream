<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\User;
use App\Service\BackupService;
use App\Service\MaintenanceService;
use App\Service\ReleaseService;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

final class SystemController
{
    public function __construct(
        private readonly BackupService $backups,
        private readonly Security $security,
        private readonly MaintenanceService $maintenance,
        private readonly ReleaseService $releases,
    ) {
    }

    #[Route('/api/v1/system/release', name: 'api_system_release', methods: ['GET'])]
    public function release(): JsonResponse
    {
        if (!$this->admin()) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], 403);
        }

        return new JsonResponse($this->releases->signed());
    }

    #[Route('/api/v1/system/release/verify', name: 'api_system_release_verify', methods: ['POST'])]
    public function verifyRelease(\Symfony\Component\HttpFoundation\Request $request): JsonResponse
    {
        if (!$this->admin()) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], 403);
        }
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return new JsonResponse(['valid' => false, 'detail' => 'Invalid JSON body.'], 422);
        }

        return new JsonResponse(['valid' => $this->releases->verify($data)]);
    }

    #[Route('/api/v1/system/version', name: 'api_system_version', methods: ['GET'])]
    public function version(): JsonResponse
    {
        return new JsonResponse([
            'version' => $this->backups->version(),
            'php' => PHP_VERSION,
            'time' => gmdate('c'),
        ]);
    }

    #[Route('/api/v1/system/maintenance', name: 'api_system_maintenance', methods: ['GET'])]
    public function maintenanceStatus(): JsonResponse
    {
        if (!$this->admin()) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], 403);
        }

        return new JsonResponse(['enabled' => $this->maintenance->active()]);
    }

    #[Route('/api/v1/system/maintenance', name: 'api_system_maintenance_set', methods: ['POST'])]
    public function maintenanceSet(\Symfony\Component\HttpFoundation\Request $request): JsonResponse
    {
        if (!$this->admin()) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], 403);
        }
        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || !array_key_exists('enabled', $data)) {
            return new JsonResponse(['detail' => 'enabled is required.'], 422);
        }
        $this->maintenance->set((bool) $data['enabled']);

        return new JsonResponse(['enabled' => $this->maintenance->active()]);
    }

    #[Route('/api/v1/system/backups', name: 'api_system_backups', methods: ['GET'])]
    public function list(): JsonResponse
    {
        if (!$this->admin()) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], 403);
        }

        return new JsonResponse(['data' => $this->backups->list()]);
    }

    #[Route('/api/v1/system/backups', name: 'api_system_backup_create', methods: ['POST'])]
    public function create(): JsonResponse
    {
        if (!$this->admin()) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], 403);
        }
        try {
            return new JsonResponse($this->backups->create(), 201);
        } catch (\Throwable $exception) {
            return new JsonResponse(['detail' => $exception->getMessage()], 500);
        }
    }

    #[Route('/api/v1/system/backups/{name}/verify', name: 'api_system_backup_verify', methods: ['POST'])]
    public function verify(string $name): JsonResponse
    {
        if (!$this->admin()) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], 403);
        }

        return new JsonResponse($this->backups->verify($name));
    }

    #[Route('/api/v1/system/backups/{name}', name: 'api_system_backup_download', methods: ['GET'])]
    public function download(string $name): Response
    {
        if (!$this->admin()) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], 403);
        }
        $path = $this->backups->path($name);
        if ($path === null) {
            return new JsonResponse(['detail' => 'Backup not found.'], 404);
        }
        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', 'application/octet-stream');
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $name);

        return $response;
    }

    private function admin(): bool
    {
        $user = $this->security->getUser();

        return $user instanceof User && $this->security->isGranted('ROLE_ADMIN');
    }
}
