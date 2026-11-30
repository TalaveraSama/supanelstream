<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'bouquet_items')]
#[ORM\UniqueConstraint(name: 'uniq_bouquet_items_stream', columns: ['bouquet_id', 'stream_id'])]
class BouquetItem
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Bouquet::class)]
    #[ORM\JoinColumn(name: 'bouquet_id', nullable: false, onDelete: 'CASCADE')]
    private Bouquet $bouquet;

    #[ORM\ManyToOne(targetEntity: Stream::class)]
    #[ORM\JoinColumn(name: 'stream_id', nullable: false, onDelete: 'CASCADE')]
    private Stream $stream;

    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    private int $position = 0;

    public function __construct(Bouquet $bouquet, Stream $stream, int $position = 0)
    {
        $this->id = Uuid::v7();
        $this->bouquet = $bouquet;
        $this->stream = $stream;
        $this->position = $position;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function bouquet(): Bouquet
    {
        return $this->bouquet;
    }

    public function stream(): Stream
    {
        return $this->stream;
    }

    public function position(): int
    {
        return $this->position;
    }
}
