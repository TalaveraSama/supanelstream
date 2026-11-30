<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Server;
use App\Entity\ServerLease;
use App\Entity\Tenant;
use App\Entity\User;
use App\Security\ServerLeaseService;
use App\Service\ServerProbeService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class ServerController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly ServerLeaseService $leases,
        private readonly ServerProbeService $probe,
        private readonly string $lbRegistryToken = '',
        private readonly string $lbMainUrl = '',
    ) {
    }

    #[Route('/api/v1/lb/servers', name: 'api_lb_servers', methods: ['GET'])]
    public function registry(Request $request): JsonResponse
    {
        $provided = (string) $request->headers->get('X-LB-Token', '');
        if ($this->lbRegistryToken === '' || !hash_equals($this->lbRegistryToken, $provided)) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Invalid load balancer token.');
        }

        $backends = [];
        if ($this->lbMainUrl !== '') {
            $backends[] = ['name' => 'main', 'url' => rtrim($this->lbMainUrl, '/')];
        }

        $servers = $this->em->getRepository(Server::class)->findBy(['enabled' => true], ['name' => 'ASC']);
        foreach ($servers as $server) {
            if ($server->role() === 'main' && $this->lbMainUrl !== '') {
                continue;
            }
            if (!$server->routable()) {
                continue;
            }
            $backends[] = [
                'name' => $server->name(),
                'url' => 'http://' . $server->host() . ':' . $server->port(),
            ];
        }

        return new JsonResponse(['backends' => $backends]);
    }

    #[Route('/api/v1/servers', name: 'api_servers_list', methods: ['GET'])]    public function list(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $servers = $this->em->getRepository(Server::class)->findBy(
            ['tenant' => $tenant],
            ['name' => 'ASC']
        );

        // XUI One model: every panel has exactly one "main" server — the panel
        // host itself. Create it on first visit so the section starts whole.
        $hasMain = false;
        foreach ($servers as $server) {
            if ($server->role() === 'main' || $server->name() === 'main') {
                $hasMain = true;
                break;
            }
        }
        if (!$hasMain) {
            $main = new Server($tenant, 'main', $request->getHost() !== '' ? $request->getHost() : '127.0.0.1', 80, 'main');
            $main->setHeartbeatTokenHash(hash('sha256', bin2hex(random_bytes(24))));
            $this->em->persist($main);
            $this->em->flush();
            $servers[] = $main;
            usort($servers, static fn (Server $a, Server $b): int => strcmp($a->name(), $b->name()));
        }

        return new JsonResponse(['data' => array_map($this->present(...), $servers)]);
    }

    #[Route('/api/v1/servers', name: 'api_servers_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || empty($data['name']) || empty($data['host'])) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'name and host are required.');
        }

        try {
            $server = new Server(
                $tenant,
                (string) $data['name'],
                (string) $data['host'],
                isset($data['port']) ? (int) $data['port'] : 80,
                isset($data['role']) ? (string) $data['role'] : 'lb'
            );
            $server->setSsh(
                isset($data['ssh_port']) ? (int) $data['ssh_port'] : 22,
                isset($data['ssh_user']) ? (string) $data['ssh_user'] : 'root'
            );
        } catch (\InvalidArgumentException $exception) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        }

        if ($server->role() === 'lb') {
            // Held back from the LB registry until the install check passes.
            $server->markPending();
        }
        $server->setEnabled(isset($data['enabled']) ? (bool) $data['enabled'] : true);
        $heartbeatToken = bin2hex(random_bytes(24));
        $server->setHeartbeatTokenHash(hash('sha256', $heartbeatToken));

        $this->em->persist($server);
        $this->em->flush();

        $payload = $this->present($server);
        $payload['heartbeat_token'] = $heartbeatToken;

        return new JsonResponse($payload, Response::HTTP_CREATED);
    }

    #[Route('/api/v1/servers/{id}', name: 'api_servers_show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $server = $this->find($id);

        return $server === null
            ? $this->problem(Response::HTTP_NOT_FOUND, 'Server not found.')
            : new JsonResponse($this->present($server));
    }

    #[Route('/api/v1/servers/{id}', name: 'api_servers_update', methods: ['PATCH'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $server = $this->find($id);
        if ($server === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Server not found.');
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Invalid JSON body.');
        }

        try {
            if (isset($data['name'])) $server->rename((string) $data['name']);
            if (isset($data['host']) || isset($data['port'])) {
                $server->setEndpoint(
                    isset($data['host']) ? (string) $data['host'] : $server->host(),
                    isset($data['port']) ? (int) $data['port'] : $server->port()
                );
            }
            if (isset($data['role'])) $server->setRole((string) $data['role']);
            if (isset($data['ssh_port']) || isset($data['ssh_user'])) {
                $server->setSsh(
                    isset($data['ssh_port']) ? (int) $data['ssh_port'] : $server->sshPort(),
                    isset($data['ssh_user']) ? (string) $data['ssh_user'] : $server->sshUser()
                );
            }
            if (isset($data['enabled'])) $server->setEnabled((bool) $data['enabled']);
        } catch (\InvalidArgumentException $exception) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        }

        $this->em->flush();

        return new JsonResponse($this->present($server));
    }

    #[Route('/api/v1/servers/{id}', name: 'api_servers_delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $server = $this->find($id);
        if ($server === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Server not found.');
        }

        $this->em->remove($server);
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/v1/servers/{id}/drain', name: 'api_servers_drain', methods: ['POST'])]
    public function drain(string $id): JsonResponse
    {
        $server = $this->find($id);
        if ($server === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Server not found.');
        }
        $server->setEnabled(false);
        $this->em->flush();

        return new JsonResponse($this->present($server));
    }

    /**
     * XUI One "install server" flow: verify SSH + streaming reachability of a
     * registered load balancer before it is allowed to receive stream traffic.
     */
    #[Route('/api/v1/servers/{id}/install', name: 'api_servers_install', methods: ['POST'])]
    public function install(string $id): JsonResponse
    {
        $server = $this->find($id);
        if ($server === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Server not found.');
        }

        $result = $this->probe->probe($server);
        $server->recordInstall($result['ok'], $result['detail']);
        $this->em->flush();

        return new JsonResponse($this->present($server));
    }

    #[Route('/api/v1/servers/{id}/leases', name: 'api_servers_lease_issue', methods: ['POST'])]
    public function issueLease(string $id, Request $request): JsonResponse
    {
        $server = $this->find($id);
        if ($server === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Server not found.');
        }
        $data = json_decode($request->getContent(), true);
        $ttl = is_array($data) && isset($data['ttl_seconds']) ? (int) $data['ttl_seconds'] : 3600;
        $issued = $this->leases->issue($server, min(86400, max(60, $ttl)));

        return new JsonResponse([
            'lease_id' => $issued['lease']->id()->toRfc4122(),
            'token' => $issued['token'],
            'expires_at' => $issued['lease']->expiresAt()->format(\DATE_ATOM),
        ], Response::HTTP_CREATED);
    }

    #[Route('/api/v1/servers/{id}/leases', name: 'api_servers_lease_list', methods: ['GET'])]
    public function listLeases(string $id): JsonResponse
    {
        $server = $this->find($id);
        if ($server === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Server not found.');
        }
        $leases = $this->em->getRepository(ServerLease::class)->findBy(['server' => $server], ['issuedAt' => 'DESC'], 100);

        return new JsonResponse(['data' => array_map(static fn (ServerLease $lease): array => [
            'id' => $lease->id()->toRfc4122(),
            'issued_at' => $lease->issuedAt()->format(\DATE_ATOM),
            'expires_at' => $lease->expiresAt()->format(\DATE_ATOM),
            'revoked_at' => $lease->revokedAt()?->format(\DATE_ATOM),
            'active' => $lease->active(),
        ], $leases)]);
    }

    #[Route('/api/v1/servers/{id}/leases/{leaseId}', name: 'api_servers_lease_revoke', methods: ['DELETE'])]
    public function revokeLease(string $id, string $leaseId): JsonResponse
    {
        $server = $this->find($id);
        if ($server === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Server not found.');
        }
        try {
            $lease = $this->em->find(ServerLease::class, Uuid::fromString($leaseId));
        } catch (\InvalidArgumentException) {
            $lease = null;
        }
        if (!$lease instanceof ServerLease || !$lease->server()->id()->equals($server->id())) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Lease not found.');
        }
        $this->leases->revoke($lease);

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/api/v1/servers/{id}/heartbeat', name: 'api_servers_heartbeat', methods: ['POST'])]
    public function heartbeat(string $id, Request $request): JsonResponse
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Server not found.');
        }

        $server = $this->em->find(Server::class, $uuid);
        if (!$server instanceof Server || !$server->enabled()) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Server not found.');
        }

        $leaseToken = (string) $request->headers->get('X-Server-Lease', '');
        if ($leaseToken !== '') {
            $lease = $this->leases->active($leaseToken);
            if ($lease === null || !$lease->server()->id()->equals($server->id())) {
                return $this->problem(Response::HTTP_UNAUTHORIZED, 'Invalid or expired server lease.');
            }
        } else {
            $token = (string) $request->headers->get('X-Server-Token', '');
            if ($token === '' || !hash_equals($server->heartbeatTokenHash(), hash('sha256', $token))) {
                return $this->problem(Response::HTTP_UNAUTHORIZED, 'Invalid server token.');
            }
        }

        // XUI-style monitoring: nodes may report cpu/memory/connections with
        // the heartbeat; the Servers and Engine views render the latest sample.
        $body = json_decode($request->getContent(), true);
        if (is_array($body) && isset($body['stats']) && is_array($body['stats'])) {
            $server->recordStats($body['stats']);
        }
        $server->touch();
        $this->em->flush();

        return new JsonResponse([
            'status' => 'ok',
            'server' => $server->name(),
            'last_seen_at' => $server->lastSeenAt()?->format(\DATE_ATOM),
        ]);
    }

    private function find(string $id): ?Server
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return null;
        }

        try {
            $server = $this->em->find(Server::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $server instanceof Server && $server->tenant()->id()->equals($tenant->id()) ? $server : null;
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
    private function present(Server $server): array
    {
        return [
            'id' => $server->id()->toRfc4122(),
            'name' => $server->name(),
            'host' => $server->host(),
            'port' => $server->port(),
            'role' => $server->role(),
            'enabled' => $server->enabled(),
            'healthy' => $server->healthy(),
            'last_seen_at' => $server->lastSeenAt()?->format(\DATE_ATOM),
            'ssh_port' => $server->sshPort(),
            'ssh_user' => $server->sshUser(),
            'install_status' => $server->installStatus(),
            'install_detail' => $server->installDetail(),
            'installed_at' => $server->installedAt()?->format(\DATE_ATOM),
            'stats' => $server->stats(),
            'stats_at' => $server->statsAt()?->format(\DATE_ATOM),
            'streams_assigned' => count($server->streams()),
            'created_at' => $server->createdAt()->format(\DATE_ATOM),
        ];
    }

    private function problem(int $status, string $detail): JsonResponse
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => $status === Response::HTTP_FORBIDDEN ? 'Forbidden' : 'Error',
            'status' => $status,
            'detail' => $detail,
        ], $status);
    }
}
