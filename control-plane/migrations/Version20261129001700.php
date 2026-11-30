<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129001700 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Provider sources and health status';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE providers (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            name VARCHAR(120) NOT NULL,
            kind VARCHAR(20) NOT NULL,
            url VARCHAR(500) NOT NULL,
            enabled BOOLEAN NOT NULL,
            last_check_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
            last_status VARCHAR(20) NOT NULL,
            last_error TEXT DEFAULT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_providers_tenant_name ON providers (tenant_id, name)');
        $this->addSql('ALTER TABLE providers ADD CONSTRAINT fk_providers_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE providers');
    }
}
