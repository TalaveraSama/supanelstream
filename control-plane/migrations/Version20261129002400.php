<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129002400 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'External payment reference on invoices';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE invoices ADD payment_ref VARCHAR(190) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE invoices DROP payment_ref');
    }
}
