<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Tenant;
use App\Entity\TranscodeProfile;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class TranscodeProfileController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    #[Route('/api/v1/transcode-profiles', name: 'api_profiles_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $profiles = $this->em->getRepository(TranscodeProfile::class)->findBy(
            ['tenant' => $tenant],
            ['name' => 'ASC']
        );

        return new JsonResponse(['data' => array_map($this->present(...), $profiles)]);
    }

    #[Route('/api/v1/transcode-profiles', name: 'api_profiles_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || empty($data['name']) || empty($data['video_codec']) || empty($data['audio_codec'])) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'name, video_codec and audio_codec are required.');
        }

        $profile = new TranscodeProfile(
            $tenant,
            (string) $data['name'],
            (string) $data['video_codec'],
            (string) $data['audio_codec']
        );
        $profile->setVideoPreset(isset($data['video_preset']) ? (string) $data['video_preset'] : null);
        $profile->setVideoCrf(isset($data['video_crf']) ? (int) $data['video_crf'] : null);
        $profile->setVideoBitrate(isset($data['video_bitrate']) ? (string) $data['video_bitrate'] : null);
        $profile->setAudioBitrate(isset($data['audio_bitrate']) ? (string) $data['audio_bitrate'] : null);
        $profile->setAudioChannels(isset($data['audio_channels']) ? (int) $data['audio_channels'] : 2);
        $profile->setExtraArgs(isset($data['extra_args']) ? (string) $data['extra_args'] : null);
        $profile->setEnabled(isset($data['enabled']) ? (bool) $data['enabled'] : true);

        $this->em->persist($profile);
        $this->em->flush();

        return new JsonResponse($this->present($profile), Response::HTTP_CREATED);
    }

    #[Route('/api/v1/transcode-profiles/{id}', name: 'api_profiles_show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $profile = $this->find($id);
        return $profile === null
            ? $this->problem(Response::HTTP_NOT_FOUND, 'Profile not found.')
            : new JsonResponse($this->present($profile));
    }

    #[Route('/api/v1/transcode-profiles/{id}', name: 'api_profiles_update', methods: ['PATCH'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $profile = $this->find($id);
        if ($profile === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Profile not found.');
        }

        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Invalid JSON body.');
        }

        try {
            if (isset($data['name'])) $profile->rename((string) $data['name']);
            if (isset($data['video_codec'])) $profile->setVideoCodec((string) $data['video_codec']);
            if (isset($data['video_preset'])) $profile->setVideoPreset($data['video_preset'] !== '' ? (string) $data['video_preset'] : null);
            if (isset($data['video_crf'])) $profile->setVideoCrf($data['video_crf'] !== null ? (int) $data['video_crf'] : null);
            if (isset($data['video_bitrate'])) $profile->setVideoBitrate($data['video_bitrate'] !== '' ? (string) $data['video_bitrate'] : null);
            if (isset($data['audio_codec'])) $profile->setAudioCodec((string) $data['audio_codec']);
            if (isset($data['audio_bitrate'])) $profile->setAudioBitrate($data['audio_bitrate'] !== '' ? (string) $data['audio_bitrate'] : null);
            if (isset($data['audio_channels'])) $profile->setAudioChannels((int) $data['audio_channels']);
            if (isset($data['extra_args'])) $profile->setExtraArgs($data['extra_args'] !== '' ? (string) $data['extra_args'] : null);
            if (isset($data['enabled'])) $profile->setEnabled((bool) $data['enabled']);
        } catch (\InvalidArgumentException $exception) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        }

        $this->em->flush();

        return new JsonResponse($this->present($profile));
    }

    #[Route('/api/v1/transcode-profiles/{id}', name: 'api_profiles_delete', methods: ['DELETE'])]
    public function delete(string $id): JsonResponse
    {
        $tenant = $this->tenant();
        if ($tenant === null || !$this->canManage()) {
            return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
        }

        $profile = $this->find($id);
        if ($profile === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Profile not found.');
        }

        $this->em->remove($profile);
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    private function find(string $id): ?TranscodeProfile
    {
        $tenant = $this->tenant();
        if ($tenant === null) {
            return null;
        }

        try {
            $profile = $this->em->find(TranscodeProfile::class, \Symfony\Component\Uid\Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $profile instanceof TranscodeProfile && $profile->tenant()->id()->equals($tenant->id()) ? $profile : null;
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
    private function present(TranscodeProfile $profile): array
    {
        return [
            'id' => $profile->id()->toRfc4122(),
            'name' => $profile->name(),
            'video_codec' => $profile->videoCodec(),
            'video_preset' => $profile->videoPreset(),
            'video_crf' => $profile->videoCrf(),
            'video_bitrate' => $profile->videoBitrate(),
            'audio_codec' => $profile->audioCodec(),
            'audio_bitrate' => $profile->audioBitrate(),
            'audio_channels' => $profile->audioChannels(),
            'extra_args' => $profile->extraArgs(),
            'enabled' => $profile->enabled(),
            'created_at' => $profile->createdAt()->format(\DATE_ATOM),
        ];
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