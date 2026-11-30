<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129000800 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Failed login attempts for brute-force protection';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE login_attempts (
            id UUID NOT NULL,
            email VARCHAR(255) NOT NULL,
            ip VARCHAR(45) DEFAULT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_login_attempts_email_time ON login_attempts (email, created_at)');
        $this->addSql('CREATE INDEX idx_login_attempts_ip_time ON login_attempts (ip, created_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE login_attempts');
    }
}
