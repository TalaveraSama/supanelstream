<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Module;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Per-request check that a tenant has a module installed and enabled.
 */
final class ModuleGate
{
    /** @var array<string, bool> */
    private array $cache = [];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    public function enabled(string $key): bool
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return false;
        }

        $cacheKey = $user->tenant()->id()->toRfc4122() . '|' . $key;
        if (!isset($this->cache[$cacheKey])) {
            $module = $this->em->getRepository(Module::class)->findOneBy([
                'tenant' => $user->tenant(),
                'key' => $key,
            ]);
            $this->cache[$cacheKey] = $module instanceof Module && $module->enabled();
        }

        return $this->cache[$cacheKey];
    }
}
