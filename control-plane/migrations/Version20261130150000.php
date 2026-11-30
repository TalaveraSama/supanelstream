<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130150000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'DRM keys (Widevine CENC + AES-128 HLS)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE drm_keys (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            stream_id UUID DEFAULT NULL,
            name VARCHAR(80) NOT NULL,
            kid VARCHAR(32) NOT NULL,
            "key" VARCHAR(64) NOT NULL,
            algo VARCHAR(16) NOT NULL,
            enabled BOOLEAN NOT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_drm_keys_tenant_kid ON drm_keys (tenant_id, kid)');
        $this->addSql('ALTER TABLE drm_keys ADD CONSTRAINT fk_drm_keys_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE drm_keys ADD CONSTRAINT fk_drm_keys_stream FOREIGN KEY (stream_id) REFERENCES streams (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE drm_keys');
    }
}
