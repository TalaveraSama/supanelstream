<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\User;
use App\Storage\S3Storage;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class StorageController
{
    public function __construct(
        private readonly Security $security,
        private readonly S3Storage $s3,
    ) {
    }

    #[Route('/api/v1/storage/uploads', name: 'api_storage_upload', methods: ['POST'])]
    public function upload(Request $request): JsonResponse
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            return new JsonResponse(['detail' => 'Authentication required.'], Response::HTTP_UNAUTHORIZED);
        }

        $data = json_decode($request->getContent(), true);
        $filename = is_array($data) ? (string) ($data['filename'] ?? '') : '';
        $contentType = is_array($data) ? (string) ($data['content_type'] ?? 'application/octet-stream') : 'application/octet-stream';

        if ($filename === '' || str_contains($filename, '..')) {
            return new JsonResponse(['detail' => 'filename is required.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if (!in_array($contentType, ['video/mp4', 'video/x-matroska', 'application/vnd.apple.mpegurl', 'application/octet-stream'], true)) {
            return new JsonResponse(['detail' => 'Unsupported content type.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $safe = preg_replace('/[^A-Za-z0-9._-]/', '-', basename($filename)) ?: 'upload.bin';
        $key = sprintf('tenants/%s/vod/%s-%s', $user->tenant()->id()->toRfc4122(), Uuid::v7()->toRfc4122(), $safe);

        return new JsonResponse(
            $this->s3->presignPut($key, $contentType, 900) + ['bucket' => $this->s3->bucket()],
            Response::HTTP_CREATED
        );
    }
}
