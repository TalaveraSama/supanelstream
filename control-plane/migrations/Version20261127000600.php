<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261127000600 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Line ownership and bouquet assignment';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE lines ADD owner_id UUID DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_lines_owner ON lines (owner_id)');
        $this->addSql('ALTER TABLE lines ADD CONSTRAINT fk_lines_owner FOREIGN KEY (owner_id) REFERENCES users (id) ON DELETE SET NULL');

        $this->addSql('CREATE TABLE line_bouquets (
            id UUID NOT NULL,
            line_id UUID NOT NULL,
            bouquet_id UUID NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_line_bouquets ON line_bouquets (line_id, bouquet_id)');
        $this->addSql('ALTER TABLE line_bouquets ADD CONSTRAINT fk_line_bouquets_line FOREIGN KEY (line_id) REFERENCES lines (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE line_bouquets ADD CONSTRAINT fk_line_bouquets_bouquet FOREIGN KEY (bouquet_id) REFERENCES bouquets (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE line_bouquets');
        $this->addSql('ALTER TABLE lines DROP owner_id');
    }
}
