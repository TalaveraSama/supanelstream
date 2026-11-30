<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261127000400 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Reseller credit balance and wallet ledger';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE users ADD credit_cents INT DEFAULT 0 NOT NULL');
        $this->addSql('CREATE TABLE wallet_transactions (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            user_id UUID NOT NULL,
            amount_cents INT NOT NULL,
            type VARCHAR(16) NOT NULL,
            balance_after INT NOT NULL,
            description VARCHAR(255) DEFAULT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_wallet_user_time ON wallet_transactions (user_id, created_at)');
        $this->addSql('ALTER TABLE wallet_transactions ADD CONSTRAINT fk_wallet_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE wallet_transactions ADD CONSTRAINT fk_wallet_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE wallet_transactions');
        $this->addSql('ALTER TABLE users DROP credit_cents');
    }
}
