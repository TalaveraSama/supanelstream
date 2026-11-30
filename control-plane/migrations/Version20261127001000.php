<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261127001000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Transcode profiles';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE transcode_profiles (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            name VARCHAR(120) NOT NULL,
            video_codec VARCHAR(40) NOT NULL,
            video_preset VARCHAR(40) DEFAULT NULL,
            video_crf SMALLINT DEFAULT NULL,
            video_bitrate VARCHAR(20) DEFAULT NULL,
            audio_codec VARCHAR(40) NOT NULL,
            audio_bitrate VARCHAR(20) DEFAULT NULL,
            audio_channels SMALLINT DEFAULT 2,
            extra_args TEXT DEFAULT NULL,
            enabled BOOLEAN NOT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_profiles_tenant_name ON transcode_profiles (tenant_id, name)');
        $this->addSql('ALTER TABLE transcode_profiles ADD CONSTRAINT fk_profiles_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE transcode_profiles');
    }
}