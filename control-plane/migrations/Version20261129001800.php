<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129001800 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Catalog categories and stream ordering';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE categories (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            name VARCHAR(120) NOT NULL,
            kind VARCHAR(16) NOT NULL,
            position INT NOT NULL,
            enabled BOOLEAN NOT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_categories_tenant_kind_name ON categories (tenant_id, kind, name)');
        $this->addSql('ALTER TABLE categories ADD CONSTRAINT fk_categories_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE streams ADD category_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE streams ADD position INT NOT NULL DEFAULT 0');
        $this->addSql('ALTER TABLE streams ADD CONSTRAINT fk_streams_category FOREIGN KEY (category_id) REFERENCES categories (id) ON DELETE SET NULL');
        $this->addSql('CREATE INDEX idx_streams_category_position ON streams (category_id, position)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE streams DROP CONSTRAINT fk_streams_category');
        $this->addSql('ALTER TABLE streams DROP category_id');
        $this->addSql('ALTER TABLE streams DROP position');
        $this->addSql('DROP TABLE categories');
    }
}
