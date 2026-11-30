<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Servers registry with heartbeat';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE servers (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            name VARCHAR(80) NOT NULL,
            host VARCHAR(190) NOT NULL,
            port INT NOT NULL,
            role VARCHAR(20) NOT NULL,
            enabled BOOLEAN NOT NULL,
            heartbeat_token_hash VARCHAR(64) NOT NULL,
            last_seen_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_servers_tenant_name ON servers (tenant_id, name)');
        $this->addSql('CREATE INDEX idx_servers_last_seen ON servers (last_seen_at)');
        $this->addSql('ALTER TABLE servers ADD CONSTRAINT fk_servers_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE servers');
    }
}
