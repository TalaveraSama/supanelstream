<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Stream;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class SubtitleController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/v1/streams/{id}/subtitles.vtt', name: 'api_stream_subtitles', methods: ['GET'])]
    public function subtitles(string $id): Response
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
        $url = $stream->subtitleUrl();
        if ($url === null) {
            return new JsonResponse(['detail' => 'Stream has no subtitles.'], 404);
        }

        $context = stream_context_create([
            'http' => ['timeout' => 6, 'follow_location' => 1, 'max_redirects' => 3, 'user_agent' => 'ForkPanelCore/1.0'],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $handle = @fopen($url, 'rb', false, $context);
        if ($handle === false) {
            return new JsonResponse(['detail' => 'Subtitle source is unavailable.'], 502);
        }
        $body = (string) stream_get_contents($handle, 2 * 1024 * 1024);
        fclose($handle);
        if ($body === '') {
            return new JsonResponse(['detail' => 'Subtitle source is empty.'], 502);
        }

        $trimmed = ltrim($body);
        if (!str_starts_with($trimmed, 'WEBVTT')) {
            $body = "WEBVTT\n\n" . str_replace(',', '.', $body);
        }

        return new Response($body, 200, [
            'Content-Type' => 'text/vtt; charset=UTF-8',
            'Cache-Control' => 'private, max-age=60',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
