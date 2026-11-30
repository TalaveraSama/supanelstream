<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261127000300 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'EPG channels/programmes and bouquets';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE epg_channels (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            epg_id VARCHAR(128) NOT NULL,
            name VARCHAR(255) NOT NULL,
            icon TEXT DEFAULT NULL,
            stream_id UUID DEFAULT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_epg_channels_tenant_epg ON epg_channels (tenant_id, epg_id)');
        $this->addSql('CREATE INDEX idx_epg_channels_stream ON epg_channels (stream_id)');
        $this->addSql('ALTER TABLE epg_channels ADD CONSTRAINT fk_epg_channels_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE epg_channels ADD CONSTRAINT fk_epg_channels_stream FOREIGN KEY (stream_id) REFERENCES streams (id) ON DELETE SET NULL');

        $this->addSql('CREATE TABLE epg_programmes (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            channel_id UUID NOT NULL,
            title VARCHAR(255) NOT NULL,
            description TEXT DEFAULT NULL,
            start_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            end_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_epg_programmes_slot ON epg_programmes (channel_id, start_at)');
        $this->addSql('CREATE INDEX idx_epg_programmes_channel_time ON epg_programmes (channel_id, start_at)');
        $this->addSql('ALTER TABLE epg_programmes ADD CONSTRAINT fk_epg_programmes_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE epg_programmes ADD CONSTRAINT fk_epg_programmes_channel FOREIGN KEY (channel_id) REFERENCES epg_channels (id) ON DELETE CASCADE');

        $this->addSql('CREATE TABLE bouquets (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            name VARCHAR(160) NOT NULL,
            description TEXT DEFAULT NULL,
            enabled BOOLEAN NOT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_bouquets_tenant ON bouquets (tenant_id)');
        $this->addSql('ALTER TABLE bouquets ADD CONSTRAINT fk_bouquets_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');

        $this->addSql('CREATE TABLE bouquet_items (
            id UUID NOT NULL,
            bouquet_id UUID NOT NULL,
            stream_id UUID NOT NULL,
            position INT NOT NULL DEFAULT 0,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_bouquet_items_stream ON bouquet_items (bouquet_id, stream_id)');
        $this->addSql('ALTER TABLE bouquet_items ADD CONSTRAINT fk_bouquet_items_bouquet FOREIGN KEY (bouquet_id) REFERENCES bouquets (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE bouquet_items ADD CONSTRAINT fk_bouquet_items_stream FOREIGN KEY (stream_id) REFERENCES streams (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE bouquet_items');
        $this->addSql('DROP TABLE bouquets');
        $this->addSql('DROP TABLE epg_programmes');
        $this->addSql('DROP TABLE epg_channels');
    }
}
