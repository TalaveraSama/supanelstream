<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\Notification;
use App\Entity\Tenant;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

final class NotificationService
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function notify(User $recipient, string $type, string $title, ?string $body = null): void
    {
        $this->em->persist(new Notification($recipient->tenant(), $recipient, $type, $title, $body));
        $this->em->flush();
    }

    /**
     * @return list<User> owners/admins of the tenant, excluding the actor when possible
     */
    public function managers(Tenant $tenant, ?User $except = null): array
    {
        $users = $this->em->getRepository(User::class)->findBy(['tenant' => $tenant]);
        $managers = array_values(array_filter($users, static fn (User $user): bool => in_array('ROLE_ADMIN', $user->getRoles(), true)));
        if ($except !== null) {
            $managers = array_values(array_filter($managers, static fn (User $user): bool => $user->id()->toRfc4122() !== $except->id()->toRfc4122()));
        }

        return $managers === [] ? $users : $managers;
    }
}
