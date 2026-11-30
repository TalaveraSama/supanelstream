<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129000400 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Support tickets and messages';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE tickets (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            author_id UUID NOT NULL,
            subject VARCHAR(160) NOT NULL,
            status VARCHAR(20) NOT NULL,
            priority VARCHAR(20) NOT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_tickets_tenant_status ON tickets (tenant_id, status)');
        $this->addSql('CREATE INDEX idx_tickets_author ON tickets (author_id)');
        $this->addSql('ALTER TABLE tickets ADD CONSTRAINT fk_tickets_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE tickets ADD CONSTRAINT fk_tickets_author FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE CASCADE');

        $this->addSql('CREATE TABLE ticket_messages (
            id UUID NOT NULL,
            ticket_id UUID NOT NULL,
            author_id UUID NOT NULL,
            body TEXT NOT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_ticket_messages_ticket ON ticket_messages (ticket_id)');
        $this->addSql('ALTER TABLE ticket_messages ADD CONSTRAINT fk_ticket_messages_ticket FOREIGN KEY (ticket_id) REFERENCES tickets (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE ticket_messages ADD CONSTRAINT fk_ticket_messages_author FOREIGN KEY (author_id) REFERENCES users (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE ticket_messages');
        $this->addSql('DROP TABLE tickets');
    }
}
