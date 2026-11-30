<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;

/**
 * Explicit role -> permission matrix. Owner/admin remain superusers; support
 * can operate tickets/audit/read-only catalog without billing or server admin.
 */
final class PermissionService
{
    public const ALL = '*';

    private const MATRIX = [
        'ROLE_OWNER' => ['*'],
        'ROLE_ADMIN' => ['*'],
        'ROLE_SUPPORT' => [
            'lines.read', 'streams.read', 'epg.read', 'providers.read', 'categories.read',
            'tickets.read', 'tickets.write', 'audit.read',
        ],
        'ROLE_RESELLER' => [
            'lines.read', 'lines.write', 'streams.read', 'tickets.read', 'tickets.write', 'billing.read',
        ],
    ];

    /**
     * @return list<string>
     */
    public function permissions(User $user): array
    {
        $permissions = [];
        foreach ($user->getRoles() as $role) {
            foreach (self::MATRIX[$role] ?? [] as $permission) {
                $permissions[$permission] = true;
            }
        }
        foreach ($user->groups() as $group) {
            foreach ($group->permissions() as $permission) {
                $permissions[$permission] = true;
            }
        }

        return array_keys($permissions);
    }

    public function can(User $user, string $permission): bool
    {
        $permissions = $this->permissions($user);

        return in_array(self::ALL, $permissions, true) || in_array($permission, $permissions, true);
    }

    public function primaryRole(User $user): string
    {
        foreach (['ROLE_OWNER', 'ROLE_ADMIN', 'ROLE_SUPPORT', 'ROLE_RESELLER'] as $role) {
            if (in_array($role, $user->getRoles(), true)) {
                return strtolower(substr($role, 5));
            }
        }

        return 'user';
    }
}
