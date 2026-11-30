<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129001100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Local GeoIP country and ASN ranges';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE geoip_ranges (
            id BIGSERIAL NOT NULL,
            kind VARCHAR(8) NOT NULL,
            start_ip BIGINT NOT NULL,
            end_ip BIGINT NOT NULL,
            value VARCHAR(64) NOT NULL,
            label VARCHAR(190) DEFAULT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_geoip_ranges_lookup ON geoip_ranges (start_ip, end_ip)');
        $this->addSql('CREATE INDEX idx_geoip_ranges_kind ON geoip_ranges (kind)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE geoip_ranges');
    }
}
