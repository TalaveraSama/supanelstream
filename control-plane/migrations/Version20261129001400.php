<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129001400 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ticket assignee';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tickets ADD assignee_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE tickets ADD CONSTRAINT fk_tickets_assignee FOREIGN KEY (assignee_id) REFERENCES users (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX idx_tickets_assignee ON tickets (assignee_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE tickets DROP CONSTRAINT fk_tickets_assignee');
        $this->addSql('ALTER TABLE tickets DROP assignee_id');
    }
}
