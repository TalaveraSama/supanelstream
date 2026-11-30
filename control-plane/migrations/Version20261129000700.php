<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129000700 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Global IP and user-agent block rules';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE block_rules (
            id UUID NOT NULL,
            type VARCHAR(8) NOT NULL,
            value VARCHAR(255) NOT NULL,
            reason VARCHAR(255) DEFAULT NULL,
            enabled BOOLEAN NOT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_block_rules_type_enabled ON block_rules (type, enabled)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE block_rules');
    }
}
