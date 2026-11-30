# Native VPS deployment

This is the live standalone deployment path used when Docker is unavailable.

## Current host

- URL: `http://81.181.198.198`
- Ubuntu 24.04, nginx, PHP 8.3 FPM, PostgreSQL 16.
- App: `/opt/fork-panel-core`
- Control plane: PHP-FPM pool `/run/php/php8.3-fork-panel-core.sock`.
- Data plane: systemd `fork-panel-core-data.service`, `127.0.0.1:8081`.
- Media: nginx proxies `/v1/` to the data plane.
- Database: local PostgreSQL `fpcore` (not exposed).
- Legacy panel: stopped/removed; database dropped; code/database backups in
  `/root/fork-panel-backups/20261127T070654Z`.

TLS is **not** configured yet because the host has no domain name. Put a domain
in front of it and use the edge config in `deploy/nginx/` before production.

## Layout

```
/opt/fork-panel-core/
  control-plane/        Symfony app + vendor
  control-plane/.env.local
  data-plane/gateway    Go binary
  web/                  built Vue assets
```

## Install steps

> Automated: `sudo ./deploy/install.sh` from an extracted release bundle
> performs all of these steps (packages, database, secrets, migrations, FPM
> pool, nginx site, data-plane service and the first owner). The steps below
> document what the script does.

1. `apt install postgresql php8.3-pgsql` and create `fpcore`.
2. Upload `control-plane/` and `web/dist`.
3. Write `control-plane/.env.local` with `APP_ENV=prod`, `DATABASE_URL`,
   `STREAM_GATEWAY_PUBLIC_URL`, `STREAM_GRANT_SECRET`.
4. `php bin/console doctrine:migrations:migrate --env=prod`.
5. Install the FPM pool and nginx site from `deploy/vps/`.
6. Install and start the data-plane unit.
7. Create an owner:
   `php bin/console app:create-admin <email> <password> "<tenant>" <slug>`.

## TLS

- HTTP `80` remains active for IPTV clients (`http://81.181.198.198`).
- HTTPS `443` is active with a **self-signed IP certificate**:
  `https://81.181.198.198` (browser warning expected).
- Rate limits are active on both ports; see `deploy/vps/README.md`.

A trusted certificate requires a domain:

1. Create DNS `A panel.example.com -> 81.181.198.198`.
2. `apt install certbot`.
3. `mkdir -p /var/www/certbot` (the ACME route is already in nginx).
4. `certbot certonly --webroot -w /var/www/certbot -d panel.example.com`.
5. Replace the self-signed paths in the 443 server and set `server_name`.
6. Reload nginx; optionally redirect HTTP to HTTPS after clients move.
7. Do not enable HSTS until the trusted certificate is verified.

Without a domain, a public CA cannot issue a trusted certificate for the raw IP.
Self-signed HTTPS is useful for the admin panel but must not be forced on IPTV
clients.

## Rate limits

| Zone | Limit | Applies to |
|---|---|---|
| `fpc_login` | 5/min, burst 10 | login |
| `fpc_api` | 30/s, burst 60 | panel + Xtream API |
| `fpc_stream` | 60/s, burst 120 | `/v1/` playlists/segments |
| `fpc_conn` | 40/IP | whole site |

Violations return HTTP **429**. Tune after load testing.

## Operations

- Logs: `journalctl -u fork-panel-core-data`, `/var/log/nginx`,
  `control-plane/var/log`.
- Restart web: `systemctl reload nginx php8.3-fpm`.
- Restart media: `systemctl restart fork-panel-core-data`.
- Backups: `/var/backups/fork-panel-core` every day at 03:30 UTC via
  `fork-panel-core-backup-native.timer` (PostgreSQL + `.env.local`).
- Legacy safety net: `/root/fork-panel-backups/20261127T070654Z` (code, database
  dump, nginx/FPM configs, old env).
- Test: login, create a line, generate a grant, fetch `/v1/playlists/...`.

## Next hardening

- Domain + Let's Encrypt TLS.
- PostgreSQL backup timer for the native layout.
- Rate limits in the edge config.
- k6 run and capacity measurement.
