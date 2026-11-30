<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261127000500 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Plans and invoices';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE plans (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            name VARCHAR(120) NOT NULL,
            price_cents INT NOT NULL,
            duration_days SMALLINT NOT NULL,
            max_connections SMALLINT NOT NULL,
            enabled BOOLEAN NOT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_plans_tenant ON plans (tenant_id)');
        $this->addSql('ALTER TABLE plans ADD CONSTRAINT fk_plans_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');

        $this->addSql('CREATE TABLE invoices (
            id UUID NOT NULL,
            tenant_id UUID NOT NULL,
            reseller_id UUID NOT NULL,
            plan_id UUID DEFAULT NULL,
            amount_cents INT NOT NULL,
            status VARCHAR(16) NOT NULL,
            due_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            paid_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT NULL,
            created_at TIMESTAMP(0) WITHOUT TIME ZONE NOT NULL,
            PRIMARY KEY(id)
        )');
        $this->addSql('CREATE INDEX idx_invoices_tenant_status ON invoices (tenant_id, status)');
        $this->addSql('CREATE INDEX idx_invoices_reseller ON invoices (reseller_id)');
        $this->addSql('ALTER TABLE invoices ADD CONSTRAINT fk_invoices_tenant FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE invoices ADD CONSTRAINT fk_invoices_reseller FOREIGN KEY (reseller_id) REFERENCES users (id) ON DELETE CASCADE');
        $this->addSql('ALTER TABLE invoices ADD CONSTRAINT fk_invoices_plan FOREIGN KEY (plan_id) REFERENCES plans (id) ON DELETE SET NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE invoices');
        $this->addSql('DROP TABLE plans');
    }
}
