<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129002000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Per-stream RTMP ingest keys';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE streams ADD ingest_key VARCHAR(64) DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_streams_ingest_key ON streams (ingest_key)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE streams DROP ingest_key');
    }
}
