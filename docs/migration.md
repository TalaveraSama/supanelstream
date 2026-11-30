# Legacy data migration

`app:import-legacy` reads the old MySQL panel and writes users, lines, streams
and bouquets into the clean-room PostgreSQL schema.

## Before you start

1. Take a full backup of the old panel (database + configuration).
2. Rehearse on a restored copy, never directly on production.
3. Run with `--dry-run` and compare counts.
4. Keep the old panel running until the new panel is verified.

## Command

```bash
docker compose exec control-plane php bin/console app:import-legacy \
  --dsn='mysql:host=old-db;port=3306;dbname=xc_vm;charset=utf8mb4' \
  --db-user=legacy_readonly \
  --db-password='…' \
  --tenant-name='Legacy' \
  --tenant-slug='legacy' \
  --credit-multiplier=100 \
  --dry-run
```

Remove `--dry-run` after reviewing the plan. The command is idempotent by email,
line username and stream name+source, so a failed run can be repeated.

## Mapping

| Legacy | New |
|---|---|
| `users` | `users` (email fallback `username@legacy.local`) |
| `users.is_admin` | `ROLE_OWNER` |
| `users.is_reseller` | `ROLE_RESELLER` |
| `users.credits` | `users.credit_cents` × multiplier |
| `users.password_hash` | preserved as-is |
| `user_lines` | `lines` (username, hash, expiry, max connections) |
| `streams` | `streams` (`live`/`movie`/`series`) |
| `stream_source` JSON | first valid source |
| `bouquets` | `bouquets` |
| `bouquet_streams` | `bouquet_items` |

## Not migrated

- Categories, EPG, series/episodes and reseller hierarchy (the new schema differs;
  these need a dedicated mapping and are not guessed).
- Stream monitoring/logs (new panel starts a fresh history).
- Wallet transaction history (only the current credit balance is imported).

## After import

1. Log in with an owner account and verify lines/streams.
2. Test Xtream login, M3U and XMLTV against the new panel.
3. Run the old and new panels in parallel; compare catalog counts.
4. Cut over DNS/port only after a restore and rollback drill.

## Rollback

- New panel: drop/recreate its database and re-run migrations.
- Old panel: untouched; restore from backup only if it was modified.
- Never delete the old database until the new panel has run cleanly for an agreed
  observation window.
