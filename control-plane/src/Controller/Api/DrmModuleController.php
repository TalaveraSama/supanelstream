<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\DrmKey;
use App\Entity\Stream;
use App\Service\DrmService;
use App\Service\ModuleGate;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/v1/modules/drm', name: 'api_module_drm_')]
final class DrmModuleController extends AbstractModuleController
{
    private const KEY = 'drm';

    public function __construct(
        EntityManagerInterface $em,
        Security $security,
        ModuleGate $gate,
        private readonly DrmService $drm,
        private readonly string $grantSecret,
    ) {
        parent::__construct($em, $security, $gate);
    }

    #[Route('/keys', name: 'keys_list', methods: ['GET'])]
    public function keys(): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $tenant = $this->tenant();
        $list = [];
        foreach ($this->em->getRepository(DrmKey::class)->findBy(['tenant' => $tenant], ['createdAt' => 'DESC']) as $key) {
            $list[] = $this->presentKey($key);
        }

        return new JsonResponse(['keys' => $list]);
    }

    #[Route('/keys', name: 'keys_create', methods: ['POST'])]
    public function createKey(Request $request): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $tenant = $this->tenant();
        if ($tenant === null) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        $data = json_decode($request->getContent(), true);
        $name = is_array($data) ? trim((string) ($data['name'] ?? '')) : '';
        $algo = is_array($data) ? (string) ($data['algo'] ?? 'aes128') : 'aes128';
        if ($name === '') {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'name is required.');
        }

        $stream = null;
        $streamId = is_array($data) ? (string) ($data['stream_id'] ?? '') : '';
        if ($streamId !== '') {
            try {
                $candidate = $this->em->find(Stream::class, \Symfony\Component\Uid\Uuid::fromString($streamId));
            } catch (\InvalidArgumentException) {
                $candidate = null;
            }
            if (!$candidate instanceof Stream || !$candidate->tenant()->id()->equals($tenant->id())) {
                return $this->problem(Response::HTTP_NOT_FOUND, 'Stream not found.');
            }
            $stream = $candidate;
        }

        try {
            $key = new DrmKey(
                $tenant,
                mb_substr($name, 0, 80),
                bin2hex(random_bytes(16)),
                bin2hex(random_bytes(16)),
                $algo,
                $stream,
            );
        } catch (\InvalidArgumentException $exception) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        }

        $this->em->persist($key);
        $this->em->flush();

        return new JsonResponse($this->presentKey($key), Response::HTTP_CREATED);
    }

    #[Route('/keys/{id}', name: 'keys_delete', methods: ['DELETE'])]
    public function deleteKey(string $id): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $tenant = $this->tenant();
        try {
            $key = $this->em->find(DrmKey::class, \Symfony\Component\Uid\Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            $key = null;
        }
        if (!$key instanceof DrmKey || $tenant === null || !$key->tenant()->id()->equals($tenant->id())) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Key not found.');
        }

        $this->em->remove($key);
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * Public HLS key delivery for players: GET /api/v1/modules/drm/hls-key/{kid}?e=..&s=..
     * The signature binds the key id to an expiry using STREAM_GRANT_SECRET.
     */
    #[Route('/hls-key/{kid}', name: 'hls_key', methods: ['GET'])]
    public function hlsKey(string $kid, Request $request): JsonResponse|Response
    {
        if (preg_match('/^[0-9a-f]{32}$/', $kid) !== 1) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Not found.');
        }

        $exp = (int) $request->query->get('e', '0');
        $sig = (string) $request->query->get('s', '');
        if ($exp < time() || $sig === '' || !hash_equals($this->sign($kid, $exp), $sig)) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Invalid or expired signature.');
        }

        $tenant = $this->tenant();
        $key = null;
        if ($tenant !== null) {
            $key = $this->em->getRepository(DrmKey::class)->findOneBy([
                'tenant' => $tenant,
                'kid' => $kid,
                'enabled' => true,
            ]);
        }
        if ($key === null) {
            // Anonymous players have no tenant context; resolve the key by kid alone.
            $key = $this->em->getRepository(DrmKey::class)->findOneBy(['kid' => $kid, 'enabled' => true]);
        }
        if ($key === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Key not found.');
        }

        $response = new Response(hex2bin($key->key()) ?: '', Response::HTTP_OK, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);

        return $response;
    }

    #[Route('/config', name: 'config_get', methods: ['GET'])]
    public function getConfig(): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $config = $this->config(self::KEY);

        return new JsonResponse([
            'mp4encrypt_path' => (string) ($config['mp4encrypt_path'] ?? 'mp4encrypt'),
            'output_dir' => (string) ($config['output_dir'] ?? ''),
            'license_url' => (string) ($config['license_url'] ?? ''),
            'license_headers' => is_array($config['license_headers'] ?? null) ? $config['license_headers'] : [],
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

        $config = $this->config(self::KEY);
        if (array_key_exists('mp4encrypt_path', $data)) {
            $config['mp4encrypt_path'] = trim((string) $data['mp4encrypt_path']) ?: 'mp4encrypt';
        }
        if (array_key_exists('output_dir', $data)) {
            $config['output_dir'] = trim((string) $data['output_dir']);
        }
        if (array_key_exists('license_url', $data)) {
            $config['license_url'] = trim((string) $data['license_url']);
        }
        if (array_key_exists('license_headers', $data) && is_array($data['license_headers'])) {
            $headers = [];
            foreach ($data['license_headers'] as $name => $value) {
                $headers[(string) $name] = (string) $value;
            }
            $config['license_headers'] = $headers;
        }
        $this->saveConfig(self::KEY, $config);

        return $this->getConfig();
    }

    #[Route('/protect', name: 'protect', methods: ['POST'])]
    public function protect(Request $request): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $data = json_decode($request->getContent(), true);
        $sourceUrl = is_array($data) ? trim((string) ($data['source_url'] ?? '')) : '';
        $keyId = is_array($data) ? (string) ($data['key_id'] ?? '') : '';
        $outputName = is_array($data) ? (string) ($data['output_name'] ?? '') : null;
        if ($sourceUrl === '' || $keyId === '') {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'source_url and key_id are required.');
        }

        $tenant = $this->tenant();
        $key = $tenant !== null ? $this->em->getRepository(DrmKey::class)->findOneBy([
            'tenant' => $tenant,
            'kid' => $keyId,
        ]) : null;
        if (!$key instanceof DrmKey) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Key not found.');
        }

        $result = $this->drm->protect($key, $sourceUrl, $this->config(self::KEY), $outputName);
        if (!$result['ok']) {
            return $this->problem(Response::HTTP_BAD_GATEWAY, $result['error'] ?? 'Packaging failed.');
        }

        return new JsonResponse([
            'file' => $result['file'],
            'url' => '/api/v1/modules/drm/file/' . rawurlencode((string) $result['file']),
        ]);
    }

    #[Route('/file/{file}', name: 'file', methods: ['GET'])]
    public function file(string $file): BinaryFileResponse|JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $result = $this->drm->filePath($this->config(self::KEY), $file);
        if (!$result['ok']) {
            return $this->problem(Response::HTTP_NOT_FOUND, $result['error'] ?? 'Not found.');
        }

        $response = new BinaryFileResponse((string) $result['path']);
        $response->headers->set('Content-Type', 'video/mp4');
        $response->headers->set('Content-Disposition', 'attachment; filename="' . basename((string) $result['path']) . '"');

        return $response;
    }

    #[Route('/license', name: 'license', methods: ['POST'])]
    public function license(Request $request): JsonResponse
    {
        if ($denied = $this->guard(self::KEY)) {
            return $denied;
        }

        $data = json_decode($request->getContent(), true);
        $payload = is_array($data) ? base64_decode((string) ($data['payload_b64'] ?? ''), true) : false;
        if ($payload === false || $payload === '') {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'payload_b64 (base64 license request) is required.');
        }

        $result = $this->drm->licenseProxy($this->config(self::KEY), $payload);
        if (!$result['ok']) {
            return $this->problem(Response::HTTP_BAD_GATEWAY, $result['error'] ?? 'License proxy failed.');
        }

        return new JsonResponse([
            'status' => $result['status'],
            'body_b64' => base64_encode((string) ($result['body'] ?? '')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentKey(DrmKey $key): array
    {
        $exp = time() + 7 * 86400;

        return [
            'id' => $key->id()->toRfc4122(),
            'name' => $key->name(),
            'kid' => $key->kid(),
            'algo' => $key->algo(),
            'enabled' => $key->enabled(),
            'stream_id' => $key->stream()?->id()->toRfc4122(),
            'stream_name' => $key->stream()?->name(),
            'created_at' => $key->createdAt()->format(\DATE_ATOM),
            'hls_key_url' => sprintf(
                '/api/v1/modules/drm/hls-key/%s?e=%d&s=%s',
                $key->kid(),
                $exp,
                $this->sign($key->kid(), $exp),
            ),
        ];
    }

    private function sign(string $kid, int $exp): string
    {
        return rtrim(strtr(base64_encode(hash_hmac('sha256', $kid . '|' . $exp, $this->grantSecret, true)), '+/', '-_'), '=');
    }
}
