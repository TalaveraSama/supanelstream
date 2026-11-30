<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129000600 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Per-line connection policy: reject or rotate';
    }

    public function up(Schema $schema): void
    {
        $this->addSql("ALTER TABLE lines ADD connection_policy VARCHAR(16) NOT NULL DEFAULT 'reject'");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE lines DROP connection_policy');
    }
}
