<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261129002600 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'User groups with extra permissions';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE user_groups (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            name VARCHAR(80) NOT NULL,
            permissions JSON NOT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE UNIQUE INDEX uniq_user_groups_tenant_name ON user_groups (tenant_id, name)');
        $this->addSql('ALTER TABLE user_groups ADD CONSTRAINT fk_user_groups_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');
        $this->addSql('CREATE TABLE user_group_members (
            user_id UUID NOT NULL,
            group_id UUID NOT NULL,
            PRIMARY KEY(user_id, group_id)
        )');
        $this->addSql('ALTER TABLE user_group_members ADD CONSTRAINT fk_ugm_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE user_group_members ADD CONSTRAINT fk_ugm_group FOREIGN KEY (group_id) REFERENCES user_groups (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE user_group_members');
        $this->addSql('DROP TABLE user_groups');
    }
}
