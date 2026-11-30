<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Module;
use App\Entity\Tenant;
use App\Entity\User;
use App\Service\ModuleGate;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shared plumbing for module-backed controllers: tenant lookup, module
 * enablement gate, module config access and RFC7807-style errors.
 */
abstract class AbstractModuleController
{
    public function __construct(
        protected readonly EntityManagerInterface $em,
        protected readonly Security $security,
        protected readonly ModuleGate $gate,
    ) {
    }

    protected function tenant(): ?Tenant
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user->tenant() : null;
    }

    /**
     * Returns a 403 response when the module is not installed/enabled,
     * or null when access is granted.
     */
    protected function guard(string $key): ?JsonResponse
    {
        if ($this->tenant() === null) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }
        if (!$this->gate->enabled($key)) {
            return $this->problem(Response::HTTP_FORBIDDEN, sprintf('Module "%s" is not enabled.', $key));
        }

        return null;
    }

    protected function module(string $key): ?Module
    {
        $tenant = $this->tenant();
        if ($tenant === null) {
            return null;
        }

        $module = $this->em->getRepository(Module::class)->findOneBy([
            'tenant' => $tenant,
            'key' => $key,
        ]);

        return $module instanceof Module ? $module : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function config(string $key): array
    {
        $module = $this->module($key);
        if ($module === null || $module->config() === null) {
            return [];
        }

        $decoded = json_decode($module->config(), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param array<string, mixed> $config
     */
    protected function saveConfig(string $key, array $config): void
    {
        $module = $this->module($key);
        if ($module === null) {
            return;
        }

        $module->setConfig(json_encode($config, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $this->em->flush();
    }

    protected function problem(int $status, string $detail): JsonResponse
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => match ($status) {
                Response::HTTP_UNAUTHORIZED => 'Unauthorized',
                Response::HTTP_FORBIDDEN => 'Forbidden',
                Response::HTTP_NOT_FOUND => 'Not Found',
                Response::HTTP_UNPROCESSABLE_ENTITY => 'Validation failed',
                default => 'Error',
            },
            'status' => $status,
            'detail' => $detail,
        ], $status);
    }
}
