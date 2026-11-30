<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Stream;
use App\Entity\User;
use App\Service\TimeshiftTokenService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class TimeshiftController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly TimeshiftTokenService $tokens,
        private readonly string $archiveDir,
    ) {
    }

    #[Route('/api/v1/streams/{id}/timeshift-grant', name: 'api_timeshift_grant', methods: ['POST'])]
    public function grant(string $id, Request $request): JsonResponse
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['detail' => 'Authentication required.'], 401);
        }
        try {
            $stream = $this->em->find(Stream::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            $stream = null;
        }
        if (!$stream instanceof Stream || !$stream->tenant()->id()->equals($user->tenant()->id())) {
            return new JsonResponse(['detail' => 'Stream not found.'], 404);
        }
        if (!$stream->timeshiftEnabled()) {
            return new JsonResponse(['detail' => 'Timeshift is not enabled for this stream.'], 422);
        }
        if (!is_file($this->archiveDir . '/' . $stream->id()->toRfc4122() . '/index.m3u8')) {
            return new JsonResponse(['detail' => 'Timeshift archive is not ready yet.'], 409);
        }

        $token = $this->tokens->issue($stream);
        $base = rtrim($request->getSchemeAndHttpHost(), '/');

        return new JsonResponse([
            'url' => $base . '/api/v1/timeshift/' . $token . '/index.m3u8',
            'hours' => $stream->timeshiftHours(),
            'expires_at' => gmdate('c', time() + 3600),
        ]);
    }

    #[Route('/api/v1/timeshift/{token}/{file}', name: 'api_timeshift_file', methods: ['GET'])]
    public function file(string $token, string $file, Request $request): Response
    {
        $streamId = $this->tokens->verify($token);
        if ($streamId === null) {
            return new JsonResponse(['detail' => 'Invalid or expired timeshift token.'], 401);
        }
        $dir = $this->archiveDir . '/' . $streamId;
        if (!is_dir($dir)) {
            return new JsonResponse(['detail' => 'Archive not found.'], 404);
        }
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $file)) {
            return new JsonResponse(['detail' => 'Invalid file.'], 400);
        }

        if ($file === 'index.m3u8') {
            $playlist = (string) @file_get_contents($dir . '/index.m3u8');
            if ($playlist === '') {
                return new JsonResponse(['detail' => 'Playlist not ready.'], 404);
            }
            $start = max(0, min(86400, (int) $request->query->get('start', '0')));
            $duration = max(0, min(3600, (int) $request->query->get('duration', '0')));
            $playlist = $this->slice($playlist, $token, $start, $duration);

            return new Response($playlist, 200, [
                'Content-Type' => 'application/vnd.apple.mpegurl',
                'Cache-Control' => 'no-cache, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        $path = $dir . '/' . $file;
        if (!is_file($path)) {
            return new JsonResponse(['detail' => 'Segment not found.'], 404);
        }
        $response = new BinaryFileResponse($path);
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        $mime = match ($extension) {
            'ts' => 'video/mp2t',
            'm4s', 'mp4' => 'video/mp4',
            'aac' => 'audio/aac',
            default => 'application/octet-stream',
        };
        $response->headers->set('Content-Type', $mime);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_INLINE, $file);

        return $response;
    }

    private function slice(string $playlist, string $token, int $start, int $duration): string
    {
        $segments = [];
        $pendingDuration = 0.0;
        foreach (preg_split('/\r?\n/', $playlist) ?: [] as $line) {
            if (str_starts_with($line, '#EXTINF:')) {
                $pendingDuration = (float) rtrim(substr($line, 8), ',');
                continue;
            }
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $segments[] = ['duration' => $pendingDuration, 'name' => basename(trim($line))];
            $pendingDuration = 0.0;
        }

        $out = ['#EXTM3U', '#EXT-X-VERSION:3', '#EXT-X-TARGETDURATION:6'];
        if ($segments === []) {
            return implode("\n", $out) . "\n";
        }

        $total = array_sum(array_column($segments, 'duration'));
        $end = max(0.0, $total - $start);
        $begin = $duration > 0 ? max(0.0, $end - $duration) : 0.0;
        $cursor = 0.0;
        $sequence = null;
        foreach ($segments as $index => $segment) {
            $segmentEnd = $cursor + $segment['duration'];
            if ($segmentEnd > $begin && $cursor < $end) {
                if ($sequence === null) {
                    $sequence = $index;
                }
                $out[] = '#EXTINF:' . $segment['duration'] . ',';
                $out[] = '/api/v1/timeshift/' . $token . '/' . rawurlencode($segment['name']);
            }
            $cursor = $segmentEnd;
        }
        if ($sequence !== null) {
            array_splice($out, 2, 0, ['#EXT-X-MEDIA-SEQUENCE:' . $sequence]);
        }

        return implode("\n", $out) . "\n";
    }
}
