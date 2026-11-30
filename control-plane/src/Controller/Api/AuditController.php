<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\AuditLog;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;

final class AuditController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/v1/audit/export', name: 'api_audit_export', methods: ['GET'])]
    public function export(): Response
    {
        $user = $this->security->getUser();
        if (!$user instanceof User || !$this->canRead()) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], Response::HTTP_FORBIDDEN);
        }

        $logs = $this->em->getRepository(AuditLog::class)->findBy(
            ['tenant' => $user->tenant()],
            ['createdAt' => 'DESC'],
            5000
        );

        $response = new StreamedResponse(static function () use ($logs): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            fputcsv($out, ['created_at', 'actor', 'method', 'path', 'status', 'ip', 'detail']);
            foreach ($logs as $log) {
                fputcsv($out, [
                    $log->createdAt()->format(\DATE_ATOM),
                    $log->actor()?->email() ?? '',
                    $log->method(),
                    $log->path(),
                    $log->status(),
                    $log->ip() ?? '',
                    $log->detail() ?? '',
                ]);
            }
            fclose($out);
        });
        $response->headers->set('Content-Type', 'text/csv; charset=UTF-8');
        $response->headers->set('Content-Disposition', 'attachment; filename="audit-log.csv"');

        return $response;
    }

    #[Route('/api/v1/audit/purge', name: 'api_audit_purge', methods: ['POST'])]
    public function purge(Request $request): JsonResponse
    {
        $user = $this->security->getUser();
        if (!$user instanceof User || !$this->security->isGranted('ROLE_ADMIN')) {
            return new JsonResponse(['detail' => 'Owner or admin role required.'], Response::HTTP_FORBIDDEN);
        }
        $days = max(7, min(3650, (int) $request->query->get('days', '90')));
        $before = (new \DateTimeImmutable())->modify('-' . $days . ' days');
        $deleted = $this->em->createQuery(
            'DELETE FROM App\\Entity\\AuditLog a WHERE a.tenant = :tenant AND a.createdAt < :before'
        )->setParameter('tenant', $user->tenant())->setParameter('before', $before)->execute();

        return new JsonResponse(['deleted' => $deleted, 'older_than_days' => $days]);
    }

    #[Route('/api/v1/audit', name: 'api_audit_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        $user = $this->security->getUser();
        if (!$user instanceof User || !$this->canRead()) {
            return new JsonResponse([
                'type' => 'about:blank',
                'title' => 'Forbidden',
                'status' => Response::HTTP_FORBIDDEN,
                'detail' => 'Owner or admin role required.',
            ], Response::HTTP_FORBIDDEN);
        }

        $limit = min(500, max(1, (int) $request->query->get('limit', '100')));
        $logs = $this->em->getRepository(AuditLog::class)->findBy(
            ['tenant' => $user->tenant()],
            ['createdAt' => 'DESC'],
            $limit
        );

        return new JsonResponse(['data' => array_map(static fn (AuditLog $log): array => [
            'id' => $log->id()->toRfc4122(),
            'actor' => $log->actor()?->email(),
            'method' => $log->method(),
            'path' => $log->path(),
            'status' => $log->status(),
            'ip' => $log->ip(),
            'detail' => $log->detail(),
            'created_at' => $log->createdAt()->format(\DATE_ATOM),
        ], $logs)]);
    }
    private function canRead(): bool
    {
        return $this->security->isGranted('ROLE_ADMIN') || $this->security->isGranted('ROLE_SUPPORT');
    }

}