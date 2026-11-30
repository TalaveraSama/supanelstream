<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Module;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ModuleController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/v1/modules', name: 'api_modules_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $modules = $this->em->getRepository(Module::class)->findBy(
            ['tenant' => $tenant],
            ['name' => 'ASC']
        );

        return new JsonResponse(['data' => array_map($this->present(...), $modules)]);
    }

    #[Route('/api/v1/modules/catalog', name: 'api_modules_catalog', methods: ['GET'])]
    public function catalog(): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $installed = [];
        foreach ($this->em->getRepository(Module::class)->findBy(['tenant' => $tenant]) as $module) {
            $installed[$module->key()] = $module;
        }

        $data = [];
        foreach (\App\Service\ModuleCatalog::all() as $key => $meta) {
            $module = $installed[$key] ?? null;
            $data[] = [
                'key' => $key,
                'name' => $meta['name'],
                'version' => $meta['version'],
                'description' => $meta['description'],
                'installed' => $module !== null,
                'enabled' => $module !== null && $module->enabled(),
            ];
        }

        return new JsonResponse(['data' => $data]);
    }

    #[Route('/api/v1/modules', name: 'api_modules_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || empty($data['key']) || empty($data['name'])) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'key and name are required.');
        }

        try {
            $module = new Module(
                $tenant,
                (string) $data['key'],
                (string) $data['name'],
                (string) ($data['version'] ?? '1.0.0'),
                isset($data['config']) && $data['config'] !== null ? json_encode($data['config'], JSON_THROW_ON_ERROR) : null,
            );
            $this->em->persist($module);
            $this->em->flush();
        } catch (\InvalidArgumentException|\JsonException $exception) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        }

        return new JsonResponse($this->present($module), Response::HTTP_CREATED);
    }

    #[Route('/api/v1/modules/{id}', name: 'api_modules_update', methods: ['PATCH'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $module = $this->find($id);
        if ($module === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Module not found.');
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Invalid JSON body.');
        }

        if (isset($data['enabled'])) {
            $module->setEnabled((bool) $data['enabled']);
        }
        if (array_key_exists('config', $data)) {
            $module->setConfig($data['config'] !== null ? json_encode($data['config'], JSON_THROW_ON_ERROR) : null);
        }
        $this->em->flush();

        return new JsonResponse($this->present($module));
    }

    #[Route('/api/v1/modules/{id}', name: 'api_modules_delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $module = $this->find($id);
        if ($module === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Module not found.');
        }

        $this->em->remove($module);
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    private function find(string $id): ?Module
    {
        $tenant = $this->tenant();
        if ($tenant === null) {
            return null;
        }

        try {
            $module = $this->em->find(Module::class, \Symfony\Component\Uid\Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $module instanceof Module && $module->tenant()->id()->equals($tenant->id()) ? $module : null;
    }

    private function tenant(): ?Tenant
    {
        $user = $this->security->getUser();
        return $user instanceof User ? $user->tenant() : null;
    }

    private function canManage(): bool
    {
        return $this->security->isGranted('ROLE_ADMIN');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Module $module): array
    {
        return [
            'id' => $module->id()->toRfc4122(),
            'key' => $module->key(),
            'name' => $module->name(),
            'version' => $module->version(),
            'enabled' => $module->enabled(),
            'config' => $module->config() !== null ? json_decode($module->config(), true) : null,
            'installed_at' => $module->installedAt()->format(\DATE_ATOM),
        ];
    }

    private function problem(int $status, string $detail): JsonResponse
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => $status === Response::HTTP_FORBIDDEN ? 'Forbidden' : 'Validation failed',
            'status' => $status,
            'detail' => $detail,
        ], $status);
    }
}
