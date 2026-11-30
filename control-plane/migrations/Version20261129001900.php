<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129001900 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Per-stream timeshift archive settings';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE streams ADD timeshift_enabled BOOLEAN DEFAULT false NOT NULL');
        $this->addSql('ALTER TABLE streams ADD timeshift_hours SMALLINT DEFAULT 2 NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE streams DROP timeshift_enabled');
        $this->addSql('ALTER TABLE streams DROP timeshift_hours');
    }
}
