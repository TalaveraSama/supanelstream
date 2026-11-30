<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129000500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Admin audit log for mutating API requests';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE audit_logs (
            id UUID NOT NULL,
            tenant_id UUID DEFAULT NULL,
            actor_id UUID DEFAULT NULL,
            method VARCHAR(10) NOT NULL,
            path VARCHAR(255) NOT NULL,
            status SMALLINT NOT NULL,
            ip VARCHAR(45) DEFAULT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_audit_tenant_created ON audit_logs (tenant_id, created_at)');
        $this->addSql('CREATE INDEX idx_audit_actor ON audit_logs (actor_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE audit_logs');
    }
}
