<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129001200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Expiring node leases for server heartbeats';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE server_leases (
            id UUID NOT NULL,
            server_id UUID NOT NULL,
            token_hash VARCHAR(64) NOT NULL,
            issued_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            revoked_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_server_leases_token ON server_leases (token_hash)');
        $this->addSql('CREATE INDEX idx_server_leases_server ON server_leases (server_id)');
        $this->addSql('ALTER TABLE server_leases ADD CONSTRAINT fk_server_leases_server FOREIGN KEY (server_id) REFERENCES servers (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE server_leases');
    }
}
