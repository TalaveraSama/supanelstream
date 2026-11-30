<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Service\AstraClient;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/modules/astra', name: 'api_module_astra_')]
final class AstraModuleController extends AbstractModuleController
{
    private const KEY = 'astra';

    public function __construct(
        \Doctrine\ORM\EntityManagerInterface $em,
        \Symfony\Bundle\SecurityBundle\Security $security,
        \App\Service\ModuleGate $gate,
        private readonly AstraClient $astra,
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
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'url must be a valid URL, e.g. http://astra-host:8000');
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

        $version = $this->astra->version($server);
        $status = $this->astra->systemStatus($server);

        return new JsonResponse([
            'ok' => $version['ok'] || $status['ok'],
            'error' => $version['error'] ?? $status['error'] ?? null,
            'version' => $version['reply'],
            'system' => $status['reply'],
        ], $version['ok'] || $status['ok'] ? Response::HTTP_OK : Response::HTTP_BAD_GATEWAY);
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

        $result = $this->astra->streams($server);
        if (!$result['ok']) {
            return $this->problem(Response::HTTP_BAD_GATEWAY, $result['error'] ?? 'Astra API unreachable.');
        }

        return new JsonResponse(['streams' => $result['streams']]);
    }

    #[Route('/servers/{idx}/streams/{streamId}/restart', name: 'stream_restart', methods: ['POST'])]
    public function restartStream(int $idx, string $streamId): JsonResponse
    {
        return $this->streamAction($idx, $streamId, 'restart');
    }

    #[Route('/servers/{idx}/streams/{streamId}/toggle', name: 'stream_toggle', methods: ['POST'])]
    public function toggleStream(int $idx, string $streamId): JsonResponse
    {
        return $this->streamAction($idx, $streamId, 'toggle');
    }

    #[Route('/servers/{idx}/restart', name: 'server_restart', methods: ['POST'])]
    public function restartServer(int $idx): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $server = $this->serverAt($idx);
        if ($server === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Server not found.');
        }

        $result = $this->astra->restartServer($server);
        if (!$result['ok']) {
            return $this->problem(Response::HTTP_BAD_GATEWAY, $result['error'] ?? 'Astra rejected the command.');
        }

        return new JsonResponse(['status' => 'ok']);
    }

    private function streamAction(int $idx, string $streamId, string $action): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $server = $this->serverAt($idx);
        if ($server === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Server not found.');
        }

        $result = $action === 'restart'
            ? $this->astra->restartStream($server, $streamId)
            : $this->astra->toggleStream($server, $streamId);

        if (!$result['ok']) {
            return $this->problem(Response::HTTP_BAD_GATEWAY, $result['error'] ?? 'Astra rejected the command.');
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
