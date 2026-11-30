<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261127000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'VOD metadata and series episodes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE streams ADD description TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE streams ADD cover_url TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE streams ADD year SMALLINT DEFAULT NULL');
        $this->addSql('ALTER TABLE streams ADD duration INT DEFAULT NULL');

        $this->addSql('CREATE TABLE episodes (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            stream_id UUID NOT NULL,
            season_num SMALLINT NOT NULL,
            episode_num SMALLINT NOT NULL,
            title VARCHAR(255) NOT NULL,
            source_url TEXT NOT NULL,
            duration INT NOT NULL DEFAULT 0,
            enabled BOOLEAN NOT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_episodes_stream ON episodes (stream_id)');
        $this->addSql('CREATE UNIQUE INDEX uniq_episodes_number ON episodes (stream_id, season_num, episode_num)');
        $this->addSql('ALTER TABLE episodes ADD CONSTRAINT fk_episodes_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE episodes ADD CONSTRAINT fk_episodes_stream FOREIGN KEY (stream_id) REFERENCES streams (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE episodes');
        $this->addSql('ALTER TABLE streams DROP description');
        $this->addSql('ALTER TABLE streams DROP cover_url');
        $this->addSql('ALTER TABLE streams DROP year');
        $this->addSql('ALTER TABLE streams DROP duration');
    }
}
