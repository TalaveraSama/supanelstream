<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129001000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'One-time 2FA recovery codes';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE recovery_codes (
            id UUID NOT NULL,
            user_id UUID NOT NULL,
            code_hash VARCHAR(255) NOT NULL,
            used_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_recovery_codes_user ON recovery_codes (user_id, used_at)');
        $this->addSql('ALTER TABLE recovery_codes ADD CONSTRAINT fk_recovery_codes_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE recovery_codes');
    }
}
