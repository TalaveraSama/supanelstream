<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129001600 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Scheduled stream recordings';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE recordings (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            stream_id UUID NOT NULL,
            requested_by UUID DEFAULT NULL,
            starts_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            duration_seconds INT NOT NULL,
            status VARCHAR(20) NOT NULL,
            output_path VARCHAR(255) DEFAULT NULL,
            error TEXT DEFAULT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_recordings_status_start ON recordings (status, starts_at)');
        $this->addSql('ALTER TABLE recordings ADD CONSTRAINT fk_recordings_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE recordings ADD CONSTRAINT fk_recordings_stream FOREIGN KEY (stream_id) REFERENCES streams (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE recordings ADD CONSTRAINT fk_recordings_user FOREIGN KEY (requested_by) REFERENCES users (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE recordings');
    }
}
