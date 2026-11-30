<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129000300 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Per-line IP and user-agent access rules';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE lines ADD allowed_ips TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE lines ADD allowed_user_agents TEXT DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE lines DROP allowed_ips');
        $this->addSql('ALTER TABLE lines DROP allowed_user_agents');
    }
}
