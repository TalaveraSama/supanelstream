<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261130170000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'XUI-style stream editor: notes, network options (UA/proxy/cookie/headers), custom map, auto-restart, RTMP push, EPG link offset and Advanced options bag';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE streams ADD notes TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE streams ADD user_agent VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE streams ADD http_proxy TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE streams ADD cookie TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE streams ADD headers TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE streams ADD custom_map TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE streams ADD auto_restart_at VARCHAR(5) DEFAULT NULL');
        $this->addSql('ALTER TABLE streams ADD rtmp_push_url TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE streams ADD epg_offset_minutes SMALLINT DEFAULT 0 NOT NULL');
        $this->addSql('ALTER TABLE streams ADD options JSON DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE streams DROP notes');
        $this->addSql('ALTER TABLE streams DROP user_agent');
        $this->addSql('ALTER TABLE streams DROP http_proxy');
        $this->addSql('ALTER TABLE streams DROP cookie');
        $this->addSql('ALTER TABLE streams DROP headers');
        $this->addSql('ALTER TABLE streams DROP custom_map');
        $this->addSql('ALTER TABLE streams DROP auto_restart_at');
        $this->addSql('ALTER TABLE streams DROP rtmp_push_url');
        $this->addSql('ALTER TABLE streams DROP epg_offset_minutes');
        $this->addSql('ALTER TABLE streams DROP options');
    }
}
