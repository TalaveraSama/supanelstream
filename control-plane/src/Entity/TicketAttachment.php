<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'ticket_attachments')]
#[ORM\Index(name: 'idx_ticket_attachments_ticket', columns: ['ticket_id'])]
class TicketAttachment
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Ticket::class)]
    #[ORM\JoinColumn(name: 'ticket_id', nullable: false, onDelete: 'CASCADE')]
    private Ticket $ticket;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'uploader_id', nullable: false, onDelete: 'CASCADE')]
    private User $uploader;

    #[ORM\Column(name: 'file_name', type: 'string', length: 190)]
    private string $fileName;

    #[ORM\Column(name: 'stored_name', type: 'string', length: 190, unique: true)]
    private string $storedName;

    #[ORM\Column(type: 'string', length: 120)]
    private string $mime;

    #[ORM\Column(type: 'integer')]
    private int $size;

    #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    public function __construct(Ticket $ticket, User $uploader, string $fileName, string $storedName, string $mime, int $size)
    {
        $this->id = Uuid::v7();
        $this->ticket = $ticket;
        $this->uploader = $uploader;
        $this->fileName = mb_substr($fileName, 0, 190);
        $this->storedName = $storedName;
        $this->mime = $mime;
        $this->size = $size;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function id(): Uuid { return $this->id; }
    public function ticket(): Ticket { return $this->ticket; }
    public function uploader(): User { return $this->uploader; }
    public function fileName(): string { return $this->fileName; }
    public function storedName(): string { return $this->storedName; }
    public function mime(): string { return $this->mime; }
    public function size(): int { return $this->size; }
    public function createdAt(): \DateTimeImmutable { return $this->createdAt; }
}
