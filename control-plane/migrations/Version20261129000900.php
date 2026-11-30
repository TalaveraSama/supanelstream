<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129000900 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'TOTP two-factor authentication for users';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD totp_secret VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE users ADD totp_enabled BOOLEAN DEFAULT false NOT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users DROP totp_secret');
        $this->addSql('ALTER TABLE users DROP totp_enabled');
    }
}
