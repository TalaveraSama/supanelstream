<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261127000700 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Numeric Xtream stream IDs';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE streams ADD xtream_id INT DEFAULT NULL');
        $this->addSql('WITH numbered AS (
            SELECT id, row_number() OVER (ORDER BY created_at, id) AS n
            FROM streams
        )
        UPDATE streams s SET xtream_id = numbered.n FROM numbered WHERE s.id = numbered.id');
        $this->addSql('ALTER TABLE streams ALTER COLUMN xtream_id SET NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_streams_tenant_xtream ON streams (tenant_id, xtream_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_streams_tenant_xtream');
        $this->addSql('ALTER TABLE streams DROP xtream_id');
    }
}
