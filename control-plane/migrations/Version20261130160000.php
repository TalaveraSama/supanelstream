<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130160000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'XUI One model: server roles main/lb, SSH + install + heartbeat stats, stream-to-server assignment';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE servers ADD ssh_port INT DEFAULT 22 NOT NULL');
        $this->addSql("ALTER TABLE servers ADD ssh_user VARCHAR(32) DEFAULT 'root' NOT NULL");
        $this->addSql('ALTER TABLE servers ADD install_status VARCHAR(16) DEFAULT NULL');
        $this->addSql('ALTER TABLE servers ADD install_detail TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE servers ADD installed_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE servers ADD stats JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE servers ADD stats_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL');
        // Terminology change: XUI One calls the extra nodes load balancers (lb).
        $this->addSql("UPDATE servers SET role = 'lb' WHERE role = 'edge'");

        $this->addSql('CREATE TABLE stream_servers (
            stream_id UUID NOT NULL,
            server_id UUID NOT NULL,
            PRIMARY KEY(stream_id, server_id)
        )');
        $this->addSql('CREATE INDEX idx_stream_servers_server ON stream_servers (server_id)');
        $this->addSql('ALTER TABLE stream_servers ADD CONSTRAINT fk_stream_servers_stream FOREIGN KEY (stream_id) REFERENCES streams (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE stream_servers ADD CONSTRAINT fk_stream_servers_server FOREIGN KEY (server_id) REFERENCES servers (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE stream_servers');
        $this->addSql('ALTER TABLE servers DROP ssh_port');
        $this->addSql('ALTER TABLE servers DROP ssh_user');
        $this->addSql('ALTER TABLE servers DROP install_status');
        $this->addSql('ALTER TABLE servers DROP install_detail');
        $this->addSql('ALTER TABLE servers DROP installed_at');
        $this->addSql('ALTER TABLE servers DROP stats');
        $this->addSql('ALTER TABLE servers DROP stats_at');
        $this->addSql("UPDATE servers SET role = 'edge' WHERE role = 'lb'");
    }
}
