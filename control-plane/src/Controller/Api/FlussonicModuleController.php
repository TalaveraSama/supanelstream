<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Service\FlussonicClient;
use App\Service\ModuleGate;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/modules/flussonic', name: 'api_module_flussonic_')]
final class FlussonicModuleController extends AbstractModuleController
{
    private const KEY = 'flussonic';

    public function __construct(
        EntityManagerInterface $em,
        Security $security,
        ModuleGate $gate,
        private readonly FlussonicClient $flussonic,
    ) {
        parent::__construct($em, $security, $gate);
    }

    #[Route('/servers', name: 'servers_list', methods: ['GET'])]
    public function servers(): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $servers = $this->serversConfig();
        $presented = [];
        foreach ($servers as $idx => $server) {
            $presented[] = $this->presentServer($server, $idx);
        }

        return new JsonResponse(['servers' => $presented]);
    }

    #[Route('/servers', name: 'servers_create', methods: ['POST'])]
    public function addServer(Request $request): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $data = json_decode($request->getContent(), true);
        $name = is_array($data) ? trim((string) ($data['name'] ?? '')) : '';
        $url = is_array($data) ? rtrim(trim((string) ($data['url'] ?? '')), '/') : '';
        $user = is_array($data) ? (string) ($data['user'] ?? '') : '';
        $pass = is_array($data) ? (string) ($data['pass'] ?? '') : '';

        if ($name === '' || $url === '' || $user === '') {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'name, url and user are required.');
        }
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'url must be a valid URL, e.g. http://flussonic-host:8080');
        }

        $servers = $this->serversConfig();
        $servers[] = ['name' => $name, 'url' => $url, 'user' => $user, 'pass' => $pass];
        $config = $this->config(self::KEY);
        $config['servers'] = $servers;
        $this->saveConfig(self::KEY, $config);

        return new JsonResponse($this->presentServer($servers[count($servers) - 1], count($servers) - 1), Response::HTTP_CREATED);
    }

    #[Route('/servers/{idx}', name: 'servers_delete', methods: ['DELETE'])]
    public function deleteServer(int $idx): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $servers = $this->serversConfig();
        if (!isset($servers[$idx])) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Server not found.');
        }

        unset($servers[$idx]);
        $config = $this->config(self::KEY);
        $config['servers'] = array_values($servers);
        $this->saveConfig(self::KEY, $config);

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    #[Route('/servers/{idx}/probe', name: 'servers_probe', methods: ['POST'])]
    public function probe(int $idx): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $server = $this->serverAt($idx);
        if ($server === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Server not found.');
        }

        $result = $this->flussonic->liveness($server);

        return new JsonResponse([
            'ok' => $result['ok'],
            'error' => $result['error'],
            'status_code' => $result['status'],
            'reply' => $result['reply'],
        ], $result['ok'] ? Response::HTTP_OK : Response::HTTP_BAD_GATEWAY);
    }

    #[Route('/servers/{idx}/streams', name: 'streams_list', methods: ['GET'])]
    public function streams(int $idx): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $server = $this->serverAt($idx);
        if ($server === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Server not found.');
        }

        $result = $this->flussonic->streams($server);
        if (!$result['ok']) {
            return $this->problem(Response::HTTP_BAD_GATEWAY, $result['error'] ?? 'Flussonic API unreachable.');
        }

        return new JsonResponse(['streams' => $result['streams']]);
    }

    #[Route('/servers/{idx}/streams/{name}/restart', name: 'stream_restart', methods: ['POST'])]
    public function restartStream(int $idx, string $name): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $server = $this->serverAt($idx);
        if ($server === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Server not found.');
        }

        $result = $this->flussonic->restartStream($server, $name);
        if (!$result['ok']) {
            return $this->problem(Response::HTTP_BAD_GATEWAY, $result['error'] ?? 'Flussonic rejected the command.');
        }

        return new JsonResponse(['status' => 'ok']);
    }

    #[Route('/servers/{idx}/sessions', name: 'sessions', methods: ['GET'])]
    public function sessions(int $idx, Request $request): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $server = $this->serverAt($idx);
        if ($server === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Server not found.');
        }

        $name = (string) $request->query->get('name', '');
        $result = $this->flussonic->sessions($server, $name);
        if (!$result['ok']) {
            return $this->problem(Response::HTTP_BAD_GATEWAY, $result['error'] ?? 'Flussonic API unreachable.');
        }

        return new JsonResponse(['sessions' => $result['sessions']]);
    }

    #[Route('/servers/{idx}/reload', name: 'reload', methods: ['POST'])]
    public function reload(int $idx): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $server = $this->serverAt($idx);
        if ($server === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Server not found.');
        }

        $result = $this->flussonic->reload($server);
        if (!$result['ok']) {
            return $this->problem(Response::HTTP_BAD_GATEWAY, $result['error'] ?? 'Flussonic rejected the reload.');
        }

        return new JsonResponse(['status' => 'ok']);
    }

    /**
     * @return list<array{name: string, url: string, user: string, pass: string}>
     */
    private function serversConfig(): array
    {
        $servers = $this->config(self::KEY)['servers'] ?? [];
        if (!is_array($servers)) {
            return [];
        }

        $clean = [];
        foreach ($servers as $server) {
            if (!is_array($server) || !isset($server['name'], $server['url'], $server['user'])) {
                continue;
            }
            $clean[] = [
                'name' => (string) $server['name'],
                'url' => (string) $server['url'],
                'user' => (string) $server['user'],
                'pass' => (string) ($server['pass'] ?? ''),
            ];
        }

        return $clean;
    }

    /**
     * @return array{name: string, url: string, user: string, pass: string}|null
     */
    private function serverAt(int $idx): ?array
    {
        $servers = $this->serversConfig();

        return $servers[$idx] ?? null;
    }

    /**
     * @param array{name: string, url: string, user: string, pass: string} $server
     * @return array<string, mixed>
     */
    private function presentServer(array $server, int $idx): array
    {
        return [
            'idx' => $idx,
            'name' => $server['name'],
            'url' => $server['url'],
            'user' => $server['user'],
            'pass_set' => $server['pass'] !== '',
        ];
    }
}
