<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261128000100 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Add per-line access token for XUI-compatible playlists';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE lines ADD access_token VARCHAR(32) DEFAULT NULL');
        $this->addSql("UPDATE lines SET access_token = substr(md5(random()::text || id::text), 1, 32) WHERE access_token IS NULL");
        $this->addSql('ALTER TABLE lines ALTER COLUMN access_token SET NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_lines_access_token ON lines (access_token)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP INDEX uniq_lines_access_token');
        $this->addSql('ALTER TABLE lines DROP access_token');
    }
}
