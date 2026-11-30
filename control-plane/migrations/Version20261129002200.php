<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129002200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'MAC address per line for MAG/Stalker';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE lines ADD mac_address VARCHAR(32) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_lines_mac ON lines (mac_address)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE lines DROP mac_address');
    }
}
