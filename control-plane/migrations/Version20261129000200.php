<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129000200 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Line sessions for max_connections enforcement';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE line_sessions (
            id UUID NOT NULL,
            line_id VARCHAR(36) NOT NULL,
            session_id VARCHAR(36) NOT NULL,
            stream_id VARCHAR(36) DEFAULT NULL,
            ip VARCHAR(45) DEFAULT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            expires_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_line_sessions_session ON line_sessions (session_id)');
        $this->addSql('CREATE INDEX idx_line_sessions_expiry ON line_sessions (line_id, expires_at)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE line_sessions');
    }
}
