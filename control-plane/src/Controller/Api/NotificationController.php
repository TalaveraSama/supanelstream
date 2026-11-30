<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Notification;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class NotificationController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/v1/notifications', name: 'api_notifications_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['detail' => 'Authentication required.'], 401);
        }
        $items = $this->em->getRepository(Notification::class)->findBy(['user' => $user], ['createdAt' => 'DESC'], 50);
        $unread = (int) $this->em->createQuery(
            'SELECT COUNT(n.id) FROM App\\Entity\\Notification n WHERE n.user = :user AND n.readAt IS NULL'
        )->setParameter('user', $user)->getSingleScalarResult();

        return new JsonResponse([
            'unread' => $unread,
            'data' => array_map(static fn (Notification $item): array => [
                'id' => $item->id()->toRfc4122(),
                'type' => $item->type(),
                'title' => $item->title(),
                'body' => $item->body(),
                'read' => $item->readAt() !== null,
                'created_at' => $item->createdAt()->format(\DATE_ATOM),
            ], $items),
        ]);
    }

    #[Route('/api/v1/notifications/{id}/read', name: 'api_notifications_read', methods: ['POST'])]
    public function read(string $id): JsonResponse
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['detail' => 'Authentication required.'], 401);
        }
        try {
            $item = $this->em->find(Notification::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            $item = null;
        }
        if (!$item instanceof Notification || !$item->user()->id()->equals($user->id())) {
            return new JsonResponse(['detail' => 'Notification not found.'], 404);
        }
        $item->markRead();
        $this->em->flush();

        return new JsonResponse(['read' => true]);
    }

    #[Route('/api/v1/notifications/read-all', name: 'api_notifications_read_all', methods: ['POST'])]
    public function readAll(): JsonResponse
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['detail' => 'Authentication required.'], 401);
        }
        $updated = $this->em->createQuery(
            'UPDATE App\\Entity\\Notification n SET n.readAt = :now WHERE n.user = :user AND n.readAt IS NULL'
        )->setParameter('now', new \DateTimeImmutable())->setParameter('user', $user)->execute();

        return new JsonResponse(['updated' => $updated]);
    }
}
