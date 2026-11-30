<?php

declare(strict_types=1);

namespace App\Controller\Compat;

use App\Entity\Category;
use App\Entity\Line;
use App\Entity\Stream;
use App\Service\StalkerTokenService;
use App\Streaming\StreamGrantService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * Minimal MAG/Stalker portal: handshake, profile, genres and channel list.
 * Channel commands point at our own redirect endpoint so grants are only
 * issued when the device actually plays a channel.
 */
final class StalkerController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StalkerTokenService $tokens,
        private readonly StreamGrantService $grants,
    ) {
    }

    #[Route('/api/v1/stalker/portal.php', name: 'stalker_portal_api', methods: ['GET', 'POST'])]
    #[Route('/portal.php', name: 'stalker_portal', methods: ['GET', 'POST'])]
    public function portal(Request $request): JsonResponse
    {
        $mac = $this->mac($request);
        $line = $mac !== null ? $this->lineByMac($mac) : null;
        if ($line === null || $line->status() !== 'active') {
            return new JsonResponse(['js' => ['auth' => 0, 'error' => 'Unknown MAC']], 200);
        }
        $token = $this->tokens->issue($line);

        return new JsonResponse([
            'js' => [
                'token' => $token,
                'random' => bin2hex(random_bytes(8)),
                'mac' => $line->macAddress(),
            ],
        ]);
    }

    #[Route('/api/v1/stalker/server/load.php', name: 'stalker_load_api', methods: ['GET', 'POST'])]
    #[Route('/server/load.php', name: 'stalker_load', methods: ['GET', 'POST'])]
    public function load(Request $request): JsonResponse
    {
        $line = $this->lineFromRequest($request);
        if ($line === null || $line->status() !== 'active') {
            return new JsonResponse(['js' => ['auth' => 0, 'error' => 'Invalid token']], 200);
        }
        $action = (string) $request->query->get('action', $request->request->get('action', ''));

        return match ($action) {
            'get_profile' => new JsonResponse(['js' => $this->profile($line)]),
            'get_account_info' => new JsonResponse(['js' => $this->account($line)]),
            'get_genres' => new JsonResponse(['js' => ['data' => $this->genres($line)]]),
            'get_all_channels', 'get_ordered_list' => new JsonResponse(['js' => $this->channels($line, $request)]),
            default => new JsonResponse(['js' => []]),
        };
    }

    #[Route('/api/v1/stalker/live/{token}/{stream}', name: 'stalker_live_api', methods: ['GET'])]
    #[Route('/stalker/live/{token}/{stream}', name: 'stalker_live', methods: ['GET'])]
    public function live(string $token, string $stream): Response
    {
        $line = $this->em->getRepository(Line::class)->findOneBy(['accessToken' => $token]);
        if (!$line instanceof Line || $line->status() !== 'active') {
            return new Response('Not found', 404);
        }
        try {
            $entity = $this->em->find(Stream::class, Uuid::fromString($stream));
        } catch (\InvalidArgumentException) {
            $entity = null;
        }
        if (!$entity instanceof Stream || !$entity->enabled() || !$entity->tenant()->id()->equals($line->tenant()->id())) {
            return new Response('Not found', 404);
        }
        $grant = $this->grants->issue($entity, $line);

        return new RedirectResponse($grant['url'], 302);
    }

    /**
     * @return array<string, mixed>
     */
    private function profile(Line $line): array
    {
        return [
            'id' => $line->id()->toRfc4122(),
            'name' => $line->username(),
            'mac' => $line->macAddress(),
            'status' => $line->status(),
            'expire_billing_date' => $line->expiresAt()?->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function account(Line $line): array
    {
        return [
            'login' => $line->username(),
            'password' => '',
            'auth' => 1,
            'status' => $line->status(),
            'expire_date' => $line->expiresAt()?->format('Y-m-d') ?? 'never',
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function genres(Line $line): array
    {
        $categories = $this->em->createQuery(
            'SELECT c FROM App\\Entity\\Category c WHERE c.tenant = :tenant AND c.kind = :kind ORDER BY c.position ASC'
        )->setParameter('tenant', $line->tenant())->setParameter('kind', 'live')->getResult();
        $data = [];
        foreach ($categories as $category) {
            if ($category instanceof Category) {
                $data[] = ['id' => $category->id()->toRfc4122(), 'title' => $category->name(), 'alias' => $category->name()];
            }
        }
        if ($data === []) {
            $data[] = ['id' => '1', 'title' => 'Live', 'alias' => 'Live'];
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function channels(Line $line, Request $request): array
    {
        $qb = $this->em->createQuery(
            'SELECT s FROM App\\Entity\\Stream s WHERE s.tenant = :tenant AND s.kind = :kind AND s.enabled = true ORDER BY s.name ASC'
        )->setParameter('tenant', $line->tenant())->setParameter('kind', 'live')->setMaxResults(500);
        $streams = $qb->getResult();
        $base = rtrim($request->getSchemeAndHttpHost(), '/');
        $data = [];
        foreach ($streams as $stream) {
            if (!$stream instanceof Stream) {
                continue;
            }
            $data[] = [
                'id' => (string) $stream->xtreamId(),
                'name' => $stream->name(),
                'number' => (string) $stream->xtreamId(),
                'cmd' => 'ffmpeg ' . $base . '/stalker/live/' . $line->accessToken() . '/' . $stream->id()->toRfc4122(),
                'tv_genre_id' => $stream->category()?->id()->toRfc4122() ?? '1',
                'logo' => $stream->coverUrl() ?? '',
            ];
        }

        return ['data' => $data, 'total_items' => count($data), 'max_page_items' => 500];
    }

    private function lineFromRequest(Request $request): ?Line
    {
        $token = (string) $request->query->get('token', $request->request->get('token', ''));
        if ($token === '') {
            $auth = (string) $request->headers->get('Authorization', '');
            $token = str_starts_with($auth, 'Bearer ') ? substr($auth, 7) : '';
        }
        $lineId = $this->tokens->verify($token);
        if ($lineId === null) {
            return null;
        }
        try {
            $line = $this->em->find(Line::class, Uuid::fromString($lineId));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $line instanceof Line ? $line : null;
    }

    private function lineByMac(string $mac): ?Line
    {
        $normalized = strtoupper(str_replace('-', ':', trim($mac)));

        return $this->em->getRepository(Line::class)->findOneBy(['macAddress' => $normalized]);
    }

    private function mac(Request $request): ?string
    {
        $cookie = (string) $request->cookies->get('mac', '');
        if ($cookie !== '') {
            return $cookie;
        }
        $direct = (string) $request->query->get('mac', $request->request->get('mac', ''));

        return $direct !== '' ? $direct : null;
    }
}
