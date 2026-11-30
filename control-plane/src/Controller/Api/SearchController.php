<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Line;
use App\Entity\Stream;
use App\Entity\Ticket;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SearchController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/v1/search', name: 'api_search', methods: ['GET'])]
    public function search(Request $request): JsonResponse
    {
        $user = $this->security->getUser();
        if (!$user instanceof User || !$this->security->isGranted('ROLE_ADMIN')) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], Response::HTTP_FORBIDDEN);
        }
        $q = trim((string) $request->query->get('q', ''));
        if (mb_strlen($q) < 2 || mb_strlen($q) > 64) {
            return new JsonResponse(['data' => []]);
        }
        $like = '%' . mb_strtolower($q) . '%';
        $tenant = $user->tenant();
        $results = [];

        $lines = $this->em->createQuery(
            'SELECT l FROM App\\Entity\\Line l WHERE l.tenant = :tenant AND LOWER(l.username) LIKE :q ORDER BY l.username ASC'
        )->setParameter('tenant', $tenant)->setParameter('q', $like)->setMaxResults(5)->getResult();
        foreach ($lines as $line) {
            if ($line instanceof Line) {
                $results[] = ['type' => 'line', 'id' => $line->id()->toRfc4122(), 'label' => $line->username(), 'subtitle' => $line->status()];
            }
        }

        $streams = $this->em->createQuery(
            'SELECT s FROM App\\Entity\\Stream s WHERE s.tenant = :tenant AND LOWER(s.name) LIKE :q ORDER BY s.name ASC'
        )->setParameter('tenant', $tenant)->setParameter('q', $like)->setMaxResults(5)->getResult();
        foreach ($streams as $stream) {
            if ($stream instanceof Stream) {
                $results[] = ['type' => 'stream', 'id' => $stream->id()->toRfc4122(), 'label' => $stream->name(), 'subtitle' => $stream->kind()];
            }
        }

        $users = $this->em->createQuery(
            'SELECT u FROM App\\Entity\\User u WHERE u.tenant = :tenant AND LOWER(u.email) LIKE :q ORDER BY u.email ASC'
        )->setParameter('tenant', $tenant)->setParameter('q', $like)->setMaxResults(5)->getResult();
        foreach ($users as $found) {
            if ($found instanceof User) {
                $results[] = ['type' => 'user', 'id' => $found->id()->toRfc4122(), 'label' => $found->email(), 'subtitle' => implode(',', $found->getRoles())];
            }
        }

        $tickets = $this->em->createQuery(
            'SELECT t FROM App\\Entity\\Ticket t WHERE t.tenant = :tenant AND LOWER(t.subject) LIKE :q ORDER BY t.updatedAt DESC'
        )->setParameter('tenant', $tenant)->setParameter('q', $like)->setMaxResults(5)->getResult();
        foreach ($tickets as $ticket) {
            if ($ticket instanceof Ticket) {
                $results[] = ['type' => 'ticket', 'id' => $ticket->id()->toRfc4122(), 'label' => $ticket->subject(), 'subtitle' => $ticket->status()];
            }
        }

        return new JsonResponse(['data' => $results]);
    }
}
