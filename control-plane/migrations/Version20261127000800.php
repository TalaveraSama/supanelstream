<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261127000800 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Tenant settings for TMDB and library scanner';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE settings (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            setting_key VARCHAR(80) NOT NULL,
            setting_value TEXT DEFAULT NULL,
            encrypted BOOLEAN NOT NULL,
            updated_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_settings_tenant_key ON settings (tenant_id, setting_key)');
        $this->addSql('ALTER TABLE settings ADD CONSTRAINT fk_settings_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE settings');
    }
}
