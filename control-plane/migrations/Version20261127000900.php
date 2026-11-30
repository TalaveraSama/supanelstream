<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261127000900 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Modules, stream transcode profiles';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE streams ADD transcode_profile TEXT DEFAULT NULL');

        $this->addSql('CREATE TABLE modules (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            module_key VARCHAR(80) NOT NULL,
            name VARCHAR(160) NOT NULL,
            version VARCHAR(32) NOT NULL,
            enabled BOOLEAN NOT NULL,
            config TEXT DEFAULT NULL,
            installed_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_modules_tenant_key ON modules (tenant_id, module_key)');
        $this->addSql('ALTER TABLE modules ADD CONSTRAINT fk_modules_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE modules');
        $this->addSql('ALTER TABLE streams DROP transcode_profile');
    }
}
