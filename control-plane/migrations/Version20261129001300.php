<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129001300 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Ticket attachments';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE ticket_attachments (
            id UUID NOT NULL,
            ticket_id UUID NOT NULL,
            uploader_id UUID NOT NULL,
            file_name VARCHAR(190) NOT NULL,
            stored_name VARCHAR(190) NOT NULL,
            mime VARCHAR(120) NOT NULL,
            size INT NOT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_ticket_attachments_stored ON ticket_attachments (stored_name)');
        $this->addSql('CREATE INDEX idx_ticket_attachments_ticket ON ticket_attachments (ticket_id)');
        $this->addSql('ALTER TABLE ticket_attachments ADD CONSTRAINT fk_ticket_attachments_ticket FOREIGN KEY (ticket_id) REFERENCES tickets (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ticket_attachments ADD CONSTRAINT fk_ticket_attachments_user FOREIGN KEY (uploader_id) REFERENCES users (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE ticket_attachments');
    }
}
