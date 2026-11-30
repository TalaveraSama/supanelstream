# Billing: plans and invoices

## Plans

- Tenant-owned `plans`: name, price in cents, duration days, max connections.
- `GET/POST /api/v1/plans` for owner/admin.

## Invoices

- `invoices` reference a reseller and a plan.
- `POST /api/v1/invoices` creates a **draft** invoice with `due_at =
  now + plan.duration_days`.
- `POST /api/v1/invoices/{id}/pay`:
  - verifies tenant/owner/admin,
  - debits the reseller wallet atomically,
  - writes a `wallet_transactions` debit row,
  - marks the invoice paid.
- Insufficient credit returns 422 and leaves the invoice unpaid.

## Panel

**Billing** (owner/admin) creates plans, creates invoices and charges them from
reseller credit.

## Not implemented yet

- Tax, proration, discounts and currency conversion.
- Automatic renewal/charging scheduler.
- Invoice PDF/email delivery.
- Refunds/voids and payment providers.
- Plan enforcement on line creation (max connections/duration).
