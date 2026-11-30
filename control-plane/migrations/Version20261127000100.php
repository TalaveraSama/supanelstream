<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261127000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Initial clean-room schema: tenants, users, lines, streams';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE tenants (
            id UUID NOT NULL,
            name VARCHAR(120) NOT NULL,
            slug VARCHAR(80) NOT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_tenants_slug ON tenants (slug)');

        $this->addSql('CREATE TABLE users (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            email VARCHAR(180) NOT NULL,
            password_hash VARCHAR(255) NOT NULL,
            roles JSON NOT NULL,
            enabled BOOLEAN NOT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_users_email ON users (email)');
        $this->addSql('CREATE INDEX idx_users_tenant ON users (tenant_id)');
        $this->addSql('ALTER TABLE users ADD CONSTRAINT fk_users_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');

        $this->addSql('CREATE TABLE lines (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            username VARCHAR(64) NOT NULL,
            secret_hash VARCHAR(255) NOT NULL,
            max_connections SMALLINT NOT NULL,
            expires_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
            enabled BOOLEAN NOT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_lines_tenant_username ON lines (tenant_id, username)');
        $this->addSql('ALTER TABLE lines ADD CONSTRAINT fk_lines_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');

        $this->addSql('CREATE TABLE streams (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            name VARCHAR(255) NOT NULL,
            kind VARCHAR(16) NOT NULL,
            source_url TEXT NOT NULL,
            enabled BOOLEAN NOT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_streams_tenant ON streams (tenant_id)');
        $this->addSql('ALTER TABLE streams ADD CONSTRAINT fk_streams_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE streams');
        $this->addSql('DROP TABLE lines');
        $this->addSql('DROP TABLE users');
        $this->addSql('DROP TABLE tenants');
    }
}
