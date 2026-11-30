<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Ticket;
use App\Entity\TicketMessage;
use App\Entity\User;
use App\Security\NotificationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

final class TicketController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly NotificationService $notifications,
    ) {
    }

    #[Route('/api/v1/tickets', name: 'api_tickets_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        $user = $this->user();
        if ($user === null) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }

        $criteria = ['tenant' => $user->tenant()];
        if (!$this->canManage()) {
            $criteria['author'] = $user;
        }
        $tickets = $this->em->getRepository(Ticket::class)->findBy($criteria, ['updatedAt' => 'DESC'], 200);

        return new JsonResponse(['data' => array_map($this->present(...), $tickets)]);
    }

    #[Route('/api/v1/tickets', name: 'api_tickets_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        $user = $this->user();
        if ($user === null) {
            return $this->problem(Response::HTTP_UNAUTHORIZED, 'Authentication required.');
        }
        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || empty($data['subject']) || empty($data['body'])) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'subject and body are required.');
        }

        try {
            $ticket = new Ticket($user->tenant(), $user, (string) $data['subject']);
            if (isset($data['priority'])) {
                $ticket->setPriority((string) $data['priority']);
            }
            $message = new TicketMessage($ticket, $user, (string) $data['body']);
        } catch (\InvalidArgumentException $exception) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        }

        $this->em->persist($ticket);
        $this->em->persist($message);
        $this->em->flush();
        foreach ($this->notifications->managers($user->tenant(), $user) as $manager) {
            $this->notifications->notify($manager, 'ticket', 'New ticket: ' . $ticket->subject(), $user->email() . ' opened a ticket.');
        }

        return new JsonResponse($this->present($ticket) + ['messages' => [$this->message($message)]], Response::HTTP_CREATED);
    }

    #[Route('/api/v1/tickets/{id}', name: 'api_tickets_show', methods: ['GET'])]
    public function show(string $id): JsonResponse
    {
        $ticket = $this->find($id);
        if ($ticket === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Ticket not found.');
        }

        $messages = $this->em->getRepository(TicketMessage::class)->findBy(['ticket' => $ticket], ['createdAt' => 'ASC']);

        return new JsonResponse($this->present($ticket) + [
            'messages' => array_map($this->message(...), $messages),
        ]);
    }

    #[Route('/api/v1/tickets/{id}/messages', name: 'api_tickets_message', methods: ['POST'])]
    public function addMessage(string $id, Request $request): JsonResponse
    {
        $user = $this->user();
        $ticket = $this->find($id);
        if ($user === null || $ticket === null) {
            return $this->problem($user === null ? Response::HTTP_UNAUTHORIZED : Response::HTTP_NOT_FOUND, 'Ticket not found.');
        }
        $data = json_decode($request->getContent(), true);
        if (!is_array($data) || empty($data['body'])) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'body is required.');
        }

        try {
            $message = new TicketMessage($ticket, $user, (string) $data['body']);
        } catch (\InvalidArgumentException $exception) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        }
        $ticket->touch();
        $this->em->persist($message);
        $this->em->flush();
        $recipients = [];
        if ($ticket->author()->id()->toRfc4122() !== $user->id()->toRfc4122()) {
            $recipients[$ticket->author()->id()->toRfc4122()] = $ticket->author();
        }
        if ($ticket->assignee() !== null && $ticket->assignee()->id()->toRfc4122() !== $user->id()->toRfc4122()) {
            $recipients[$ticket->assignee()->id()->toRfc4122()] = $ticket->assignee();
        }
        foreach ($recipients as $recipient) {
            $this->notifications->notify($recipient, 'ticket', 'Reply on: ' . $ticket->subject(), mb_substr($message->body(), 0, 200));
        }

        return new JsonResponse($this->message($message), Response::HTTP_CREATED);
    }

    #[Route('/api/v1/tickets/{id}', name: 'api_tickets_update', methods: ['PATCH'])]
    public function update(string $id, Request $request): JsonResponse
    {
        $ticket = $this->find($id);
        if ($ticket === null) {
            return $this->problem(Response::HTTP_NOT_FOUND, 'Ticket not found.');
        }
        $data = json_decode($request->getContent(), true);
        if (!is_array($data)) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Invalid JSON body.');
        }

        try {
            if (isset($data['status'])) {
                if (!$this->canManage() && $ticket->author()->id()->toRfc4122() !== $this->user()?->id()->toRfc4122()) {
                    return $this->problem(Response::HTTP_FORBIDDEN, 'Forbidden.');
                }
                $ticket->setStatus((string) $data['status']);
            }
            if (isset($data['priority'])) {
                if (!$this->canManage()) {
                    return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
                }
                $ticket->setPriority((string) $data['priority']);
            }
            if (array_key_exists('assignee_id', $data)) {
                if (!$this->canManage()) {
                    return $this->problem(Response::HTTP_FORBIDDEN, 'Owner or admin role required.');
                }
                if ($data['assignee_id'] === null || $data['assignee_id'] === '') {
                    $ticket->setAssignee(null);
                } else {
                    $assignee = $this->em->find(User::class, Uuid::fromString((string) $data['assignee_id']));
                    if (!$assignee instanceof User || !$assignee->tenant()->id()->equals($ticket->tenant()->id())) {
                        return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, 'Assignee not found.');
                    }
                    $ticket->setAssignee($assignee);
                }
            }
        } catch (\InvalidArgumentException $exception) {
            return $this->problem(Response::HTTP_UNPROCESSABLE_ENTITY, $exception->getMessage());
        }

        $this->em->flush();
        if (array_key_exists('assignee_id', $data) && $ticket->assignee() !== null) {
            $this->notifications->notify($ticket->assignee(), 'ticket', 'Ticket assigned: ' . $ticket->subject(), 'Assigned by ' . ($this->user()?->email() ?? 'system'));
        }

        return new JsonResponse($this->present($ticket));
    }

    private function find(string $id): ?Ticket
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
        if (!$this->canManage() && $ticket->author()->id()->toRfc4122() !== $user->id()->toRfc4122()) {
            return null;
        }

        return $ticket;
    }

    private function user(): ?User
    {
        $user = $this->security->getUser();

        return $user instanceof User ? $user : null;
    }

    private function canManage(): bool
    {
        return $this->security->isGranted('ROLE_ADMIN') || $this->security->isGranted('ROLE_SUPPORT');
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Ticket $ticket): array
    {
        return [
            'id' => $ticket->id()->toRfc4122(),
            'subject' => $ticket->subject(),
            'status' => $ticket->status(),
            'priority' => $ticket->priority(),
            'author' => $ticket->author()->email(),
            'assignee_id' => $ticket->assignee()?->id()->toRfc4122(),
            'assignee' => $ticket->assignee()?->email(),
            'created_at' => $ticket->createdAt()->format(\DATE_ATOM),
            'updated_at' => $ticket->updatedAt()->format(\DATE_ATOM),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function message(TicketMessage $message): array
    {
        return [
            'id' => $message->id()->toRfc4122(),
            'author' => $message->author()->email(),
            'body' => $message->body(),
            'created_at' => $message->createdAt()->format(\DATE_ATOM),
        ];
    }

    private function problem(int $status, string $detail): JsonResponse
    {
        return new JsonResponse([
            'type' => 'about:blank',
            'title' => $status === Response::HTTP_FORBIDDEN ? 'Forbidden' : 'Error',
            'status' => $status,
            'detail' => $detail,
        ], $status);
    }
}
