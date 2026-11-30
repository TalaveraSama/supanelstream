<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Ticket;
use App\Entity\TicketAttachment;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class TicketAttachmentController
{
    private const MAX_BYTES = 10 * 1024 * 1024;
    private const DENIED_EXTENSIONS = ['php', 'phtml', 'phar', 'sh', 'exe', 'bat', 'cmd', 'js'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly string $attachmentsDir,
    ) {
    }

    #[Route('/api/v1/tickets/{id}/attachments', name: 'api_ticket_attachments_list', methods: ['GET'])]
    public function list(string $id): JsonResponse
    {
        $ticket = $this->ticket($id);
        if ($ticket === null) {
            return new JsonResponse(['detail' => 'Ticket not found.'], 404);
        }
        $items = $this->em->getRepository(TicketAttachment::class)->findBy(['ticket' => $ticket], ['createdAt' => 'DESC']);

        return new JsonResponse(['data' => array_map(fn (TicketAttachment $file): array => [
            'id' => $file->id()->toRfc4122(),
            'file_name' => $file->fileName(),
            'mime' => $file->mime(),
            'size' => $file->size(),
            'uploader' => $file->uploader()->email(),
            'created_at' => $file->createdAt()->format(\DATE_ATOM),
        ], $items)]);
    }

    #[Route('/api/v1/tickets/{id}/attachments', name: 'api_ticket_attachments_upload', methods: ['POST'])]
    public function upload(string $id, Request $request): JsonResponse
    {
        $ticket = $this->ticket($id);
        $user = $this->user();
        if ($ticket === null || $user === null) {
            return new JsonResponse(['detail' => 'Ticket not found.'], 404);
        }
        $file = $request->files->get('file');
        if ($file === null) {
            return new JsonResponse(['detail' => 'file is required.'], 422);
        }
        if (!$file->isValid() || $file->getSize() > self::MAX_BYTES) {
            return new JsonResponse(['detail' => 'Invalid file or larger than 10 MB.'], 422);
        }
        $name = basename($file->getClientOriginalName());
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (in_array($extension, self::DENIED_EXTENSIONS, true)) {
            return new JsonResponse(['detail' => 'File type is not allowed.'], 422);
        }

        try {
            if (!is_dir($this->attachmentsDir) && !mkdir($this->attachmentsDir, 0770, true) && !is_dir($this->attachmentsDir)) {
                return new JsonResponse(['detail' => 'Storage unavailable.'], 500);
            }
            $stored = Uuid::v7()->toRfc4122() . ($extension !== '' ? '.' . $extension : '');
            $mime = $file->getClientMimeType();
            $size = (int) $file->getSize();
            $file->move($this->attachmentsDir, $stored);

            $attachment = new TicketAttachment($ticket, $user, $name, $stored, $mime, $size);
            $ticket->touch();
            $this->em->persist($attachment);
            $this->em->flush();
        } catch (\Throwable $exception) {
            return new JsonResponse(['detail' => 'Upload failed.'], 500);
        }

        return new JsonResponse([
            'id' => $attachment->id()->toRfc4122(),
            'file_name' => $attachment->fileName(),
            'size' => $attachment->size(),
        ], 201);
    }

    #[Route('/api/v1/tickets/{id}/attachments/{attachmentId}', name: 'api_ticket_attachments_download', methods: ['GET'])]
    public function download(string $id, string $attachmentId): Response
    {
        $ticket = $this->ticket($id);
        if ($ticket === null) {
            return new JsonResponse(['detail' => 'Ticket not found.'], 404);
        }
        try {
            $attachment = $this->em->find(TicketAttachment::class, Uuid::fromString($attachmentId));
        } catch (\InvalidArgumentException) {
            $attachment = null;
        }
        if (!$attachment instanceof TicketAttachment || !$attachment->ticket()->id()->equals($ticket->id())) {
            return new JsonResponse(['detail' => 'Attachment not found.'], 404);
        }
        $path = $this->attachmentsDir . '/' . $attachment->storedName();
        if (!is_file($path)) {
            return new JsonResponse(['detail' => 'File missing.'], 404);
        }

        $response = new BinaryFileResponse($path);
        $response->headers->set('Content-Type', $attachment->mime());
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $attachment->fileName());

        return $response;
    }

    private function ticket(string $id): ?Ticket
    {
        $user = $this->user();
        if ($user === null) {
            return null;
        }
        try {
            $ticket = $this->em->find(Ticket::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }
        if (!$ticket instanceof Ticket || !$ticket->tenant()->id()->equals($user->tenant()->id())) {
            return null;
        }
        if (!$this->security->isGranted('ROLE_ADMIN') && $ticket->author()->id()->toRfc4122() !== $user->id()->toRfc4122()) {
            return null;
        }

        return $ticket;
    }

    private function user(): ?User
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user : null;
    }
}
