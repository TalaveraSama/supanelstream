<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\BlockRule;
use App\Entity\Line;
use App\Entity\Stream;
use App\Entity\User;
use App\Security\AccessRuleMatcher;
use App\Security\GeoIpResolver;
use App\Streaming\LineSessionService;
use App\Streaming\StreamGrantService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class StreamGrantController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly StreamGrantService $grants,
        private readonly LineSessionService $sessions,
        private readonly GeoIpResolver $geoIp,
    ) {
    }

    #[Route('/api/v1/streams/{id}/test-grant', name: 'api_stream_test_grant', methods: ['POST'])]
    public function test(string $id): JsonResponse
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }
        if (!$this->security->isGranted('ROLE_ADMIN')) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $stream = $this->findStream($id, $user);
        if ($stream === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Stream not found.');
        }
        if (!$stream->enabled()) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Stream is disabled.');
        }

        return new JsonResponse($this->grants->issueTest($stream), Response::HTTP_CREATED);
    }

    #[Route('/api/v1/streams/{id}/grants', name: 'api_stream_grant', methods: ['POST'])]
    public function create(string $id, Request $request): JsonResponse
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        $stream = $this->findStream($id, $user);
        if ($stream === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Stream not found.');
        }
        if (!$stream->enabled()) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Stream is disabled.');
        }

        $data = json_decode($request->getContent(), true);
        $lineId = is_array($data) ? ($data['line_id'] ?? null) : null;
        if (!is_string($lineId) || $lineId === '') {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'line_id is required.');
        }

        try {
            $line = $this->em->find(Line::class, \Symfony\Component\Uid\Uuid::fromString($lineId));
        } catch (\InvalidArgumentException) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Line not found.');
        }

        if (!$line instanceof Line || !$line->tenant()->id()->equals($user->tenant()->id())) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Line not found.');
        }
        if ($line->status() !== 'active') {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Line is not active.');
        }

        $clientIp = (string) $request->getClientIp();
        $userAgent = (string) $request->headers->get('User-Agent', '');

        $blockRules = $this->em->getRepository(BlockRule::class)->findBy(['enabled' => true], [], 500);
        $geo = $blockRules === [] ? ['country' => null, 'asn' => null, 'isp' => null] : $this->geoIp->resolve($clientIp);
        foreach ($blockRules as $rule) {
            $blocked = match ($rule->type()) {
                'ip' => AccessRuleMatcher::ipAllowed($clientIp, [$rule->value()]),
                'ua' => AccessRuleMatcher::userAgentAllowed($userAgent, [$rule->value()]),
                'country' => $geo['country'] !== null && strtoupper(trim($rule->value())) === $geo['country'],
                'asn' => $geo['asn'] !== null && trim($rule->value()) === $geo['asn'],
                'isp' => $geo['isp'] !== null && str_contains(mb_strtolower($geo['isp']), mb_strtolower(trim($rule->value()))),
                default => false,
            };
            if ($blocked) {
                return $this->problem(Response::HTTP_FORBIDDEN, 'Blocked by a global access rule.');
            }
        }

        if (!AccessRuleMatcher::ipAllowed($clientIp, $line->allowedIps())) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'This IP is not allowed for the line.');
        }
        $userAgent = (string) $request->headers->get('User-Agent', '');
        if (!AccessRuleMatcher::userAgentAllowed($userAgent, $line->allowedUserAgents())) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'This user-agent is not allowed for the line.');
        }

        $admission = $this->sessions->admit($line, $stream, $request->getClientIp());
        if ($admission === null) {
            return $this->problem(Response::HTTP_TOO_MANY_REQUESTS, 'Maximum connections reached for this line.');
        }

        $payload = $this->grants->issue($stream, $line, $admission['id']);
        $payload['rotated'] = $admission['rotated'];

        return new JsonResponse($payload, Response::HTTP_CREATED);
    }

    private function findStream(string $id, User $user): ?Stream
    {
        try {
            $stream = $this->em->find(Stream::class, \Symfony\Component\Uid\Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $stream instanceof Stream && $stream->tenant()->id()->equals($user->tenant()->id()) ? $stream : null;
    }

    private function problem(int $status, string $detail): JsonResponse
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => $status === Response::HTTP_NOT_FOUND ? 'Not Found' : 'Validation failed',
            'status' => $status,
            'detail' => $detail,
        ], $status);
    }
}
