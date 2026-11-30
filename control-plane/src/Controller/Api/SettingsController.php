<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Tenant;
use App\Entity\User;
use App\Settings\FfmpegSettings;
use App\Settings\SettingsService;
use App\Settings\TmdbClient;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class SettingsController
{
    private const TEXT_KEYS = ['panel_name', 'media_base_url', 'scanner_extensions'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly SettingsService $settings,
        private readonly TmdbClient $tmdb,
        private readonly FfmpegSettings $ffmpegSettings,
    ) {
    }

    #[Route('/api/v1/settings', name: 'api_settings_get', methods: ['GET'])]
    public function get(): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $key = (string) $this->settings->get($tenant, 'tmdb_api_key', '');

        return new JsonResponse([
            'panel_name' => (string) $this->settings->get($tenant, 'panel_name', 'Su Stream Panel'),
            'media_base_url' => (string) $this->settings->get($tenant, 'media_base_url', ''),
            'library_roots' => (string) $this->settings->get($tenant, 'library_roots', ''),
            'scanner_extensions' => (string) $this->settings->get($tenant, 'scanner_extensions', 'strm,mp4,mkv,avi,mov,ts,m3u8'),
            'tmdb_configured' => $key !== '',
            'tmdb_key_hint' => $key !== '' ? substr($key, 0, 4) . '…' . substr($key, -4) : '',
        ]);
    }

    #[Route('/api/v1/settings', name: 'api_settings_update', methods: ['PUT'])]
    public function update(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Invalid JSON body.');
        }

        foreach (self::TEXT_KEYS as $key) {
            if (array_key_exists($key, $data)) {
                $this->settings->set($tenant, $key, (string) $data[$key]);
            }
        }
        if (array_key_exists('library_roots', $data)) {
            $roots = is_array($data['library_roots']) ? implode("\n", $data['library_roots']) : (string) $data['library_roots'];
            $this->settings->set($tenant, 'library_roots', $roots);
        }
        if (array_key_exists('tmdb_api_key', $data)) {
            $value = trim((string) $data['tmdb_api_key']);
            if ($value !== '') {
                $this->settings->set($tenant, 'tmdb_api_key', $value, true);
            }
        }

        $this->em->flush();

        return $this->get();
    }

    #[Route('/api/v1/settings/tmdb-test', name: 'api_settings_tmdb_test', methods: ['GET'])]
    public function tmdbTest(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $query = trim((string) $request->query->get('query', ''));
        if ($query === '') {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'query is required.');
        }

        return new JsonResponse([
            'configured' => (string) $this->settings->get($tenant, 'tmdb_api_key', '') !== '',
            'results' => $this->tmdb->search($tenant, $query, (string) $request->query->get('type', 'movie')),
        ]);
    }

    #[Route('/api/v1/settings/ffmpeg', name: 'api_settings_ffmpeg_get', methods: ['GET'])]
    public function getFfmpeg(): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        return new JsonResponse($this->ffmpegSettings->get($tenant));
    }

    #[Route('/api/v1/settings/ffmpeg', name: 'api_settings_ffmpeg_put', methods: ['PUT'])]
    public function putFfmpeg(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Invalid JSON body.');
        }

        $this->ffmpegSettings->set($tenant, $data);
        $this->em->flush();

        return $this->getFfmpeg();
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

    private function problem(int $status, string $detail): JsonResponse
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => $status === Response::HTTP_FORBIDDEN ? 'Forbidden' : 'Validation failed',
            'status' => $status,
            'detail' => $detail,
        ], $status);
    }
}
