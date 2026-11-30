<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129002100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Per-stream subtitle source';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE streams ADD subtitle_url TEXT DEFAULT NULL');
        $this->addSql("ALTER TABLE streams ADD subtitle_language VARCHAR(8) DEFAULT 'es' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE streams DROP subtitle_url');
        $this->addSql('ALTER TABLE streams DROP subtitle_language');
    }
}
