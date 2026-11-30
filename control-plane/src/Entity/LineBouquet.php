<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'line_bouquets')]
#[ORM\UniqueConstraint(name: 'uniq_line_bouquets', columns: ['line_id', 'bouquet_id'])]
class LineBouquet
{
    #[ORM\Id]
    #[ORM\Column(type: 'uuid', unique: true)]
    private Uuid $id;

    #[ORM\ManyToOne(targetEntity: Line::class)]
    #[ORM\JoinColumn(name: 'line_id', nullable: false, onDelete: 'CASCADE')]
    private Line $line;

    #[ORM\ManyToOne(targetEntity: Bouquet::class)]
    #[ORM\JoinColumn(name: 'bouquet_id', nullable: false, onDelete: 'CASCADE')]
    private Bouquet $bouquet;

    public function __construct(Line $line, Bouquet $bouquet)
    {
        $this->id = Uuid::v7();
        $this->line = $line;
        $this->bouquet = $bouquet;
    }

    public function id(): Uuid
    {
        return $this->id;
    }

    public function line(): Line
    {
        return $this->line;
    }

    public function bouquet(): Bouquet
    {
        return $this->bouquet;
    }
}
