<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Service\ModuleGate;
use App\Service\XuiImporter;
use App\Service\XuiReader;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/modules/xui-migration', name: 'api_module_xui_')]
final class XuiMigrationController extends AbstractModuleController
{
    private const KEY = 'xui-migration';

    public function __construct(
        EntityManagerInterface $em,
        Security $security,
        ModuleGate $gate,
        private readonly XuiReader $reader,
        private readonly XuiImporter $importer,
    ) {
        parent::__construct($em, $security, $gate);
    }

    #[Route('/config', name: 'config_get', methods: ['GET'])]
    public function getConfig(): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $config = $this->config(self::KEY);

        return new JsonResponse([
            'host' => (string) ($config['host'] ?? ''),
            'port' => (int) ($config['port'] ?? 3306),
            'database' => (string) ($config['database'] ?? ''),
            'user' => (string) ($config['user'] ?? ''),
            'password_set' => (string) ($config['password'] ?? '') !== '',
        ]);
    }

    #[Route('/config', name: 'config_post', methods: ['POST', 'PUT'])]
    public function updateConfig(Request $request): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Invalid JSON body.');
        }

        $current = $this->config(self::KEY);
        $config = [
            'host' => trim((string) ($data['host'] ?? $current['host'] ?? '')),
            'port' => (int) ($data['port'] ?? $current['port'] ?? 3306),
            'database' => trim((string) ($data['database'] ?? $current['database'] ?? '')),
            'user' => trim((string) ($data['user'] ?? $current['user'] ?? '')),
            'password' => (string) ($data['password'] ?? '') !== '' ? (string) $data['password'] : (string) ($current['password'] ?? ''),
        ];

        if ($config['host'] === '' || $config['database'] === '' || $config['user'] === '') {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'host, database and user are required.');
        }

        $this->saveConfig(self::KEY, $config);

        return new JsonResponse([
            'host' => $config['host'],
            'port' => $config['port'],
            'database' => $config['database'],
            'user' => $config['user'],
            'password_set' => $config['password'] !== '',
        ]);
    }

    #[Route('/test', name: 'test', methods: ['POST'])]
    public function test(): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $config = $this->connection();
        if ($config === null) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Save the database connection first.');
        }

        $result = $this->reader->ping($config);

        return new JsonResponse($result, $result['ok'] ? Response::HTTP_OK : Response::HTTP_BAD_GATEWAY);
    }

    #[Route('/preview', name: 'preview', methods: ['POST'])]
    public function preview(): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $config = $this->connection();
        if ($config === null) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Save the database connection first.');
        }

        $tenant = $this->tenant();
        if ($tenant === null) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        $result = $this->importer->preview($tenant, $config);

        return new JsonResponse($result, $result['ok'] ? Response::HTTP_OK : Response::HTTP_BAD_GATEWAY);
    }

    #[Route('/import', name: 'import', methods: ['POST'])]
    public function import(Request $request): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $config = $this->connection();
        if ($config === null) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Save the database connection first.');
        }

        $tenant = $this->tenant();
        if ($tenant === null) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        $data = json_decode($request->getContent(), true);
        $dryRun = is_array($data) && (bool) ($data['dry_run'] ?? false);

        $result = $this->importer->import($tenant, $config, $dryRun);

        return new JsonResponse($result, $result['ok'] ? Response::HTTP_OK : Response::HTTP_BAD_GATEWAY);
    }

    /**
     * @return array{host: string, port: int, database: string, user: string, password: string}|null
     */
    private function connection(): ?array
    {
        $config = $this->config(self::KEY);
        $host = trim((string) ($config['host'] ?? ''));
        $database = trim((string) ($config['database'] ?? ''));
        $user = trim((string) ($config['user'] ?? ''));
        if ($host === '' || $database === '' || $user === '') {
            return null;
        }

        return [
            'host' => $host,
            'port' => (int) ($config['port'] ?? 3306),
            'database' => $database,
            'user' => $user,
            'password' => (string) ($config['password'] ?? ''),
        ];
    }
}
