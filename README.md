# Su Stream Panel

Clean-room, original IPTV control plane and streaming data plane.

> **Status: Phase 1 — identity, lines, streams and streaming grants.**
> This repository is a new implementation. It does not contain code copied from
> XC_VM, XUI.one/Tecnoblaster, Xtream Codes, or any other panel. Compatibility
> with the Xtream HTTP protocol is implemented from public protocol behavior and
> black-box tests only.

## Why this repository exists

The previous panel is an AGPL-3.0 fork and cannot be relicensed as proprietary.
This repository starts from an empty tree with a new domain model and new code.
The old panel keeps running while this one reaches feature parity.

## Architecture in one minute

```
                    ┌──────────────────────────────┐
   Admin/Reseller   │  Vue 3 + TypeScript (later)   │
                    └──────────────┬───────────────┘
                                   │ HTTPS / OpenAPI
                    ┌──────────────▼───────────────┐
                    │  Control plane — Symfony 8    │
                    │  identity, tenants, catalog,  │
                    │  lines, billing, EPG, audit   │
                    └───────┬──────────────┬───────┘
                            │ PostgreSQL   │ signed stream grants
                    ┌───────▼───────┐  ┌───▼────────────────┐
                    │ PostgreSQL 17 │  │ Data plane — Go    │
                    │ Redis / NATS  │  │ HLS/TS gateway     │
                    └───────────────┘  │ cache + fanout     │
                                       └───┬────────────────┘
                                           │ HTTP(S)
                                       ┌───▼────┐
                                       │ Origin │
                                       └────────┘
```

- **Control plane:** Symfony, API-first, no video bytes.
- **Data plane:** Go, signed grants, single-flight cache, future FFmpeg fanout.
- **PostgreSQL:** source of truth. **Redis:** hot state. **NATS:** events.
- **S3/MinIO:** VOD and recordings.

See [docs/architecture.md](docs/architecture.md), the
[clean-room ADR](docs/adr/0001-clean-room-architecture.md), and the
[threat model](docs/threat-model.md).

## Implemented

- JWT login (`POST /api/v1/auth/login`) and `/api/v1/auth/me`.
- Tenant-scoped lines CRUD with Argon2id secrets and `max_connections`.
- Tenant-scoped streams CRUD (`live`, `movie`, `series`).
- Signed streaming grants (`POST /api/v1/streams/{id}/grants`) compatible with
  the Go data plane.
- Xtream adapter: `player_api.php`, `get.php`, `xmltv.php`, `/live`, `/movie`,
  `/series` and series episodes.
- Vue 3 panel shell: AdminLTE 3 layout with the XUI.one theme as default,
  paginated streams/lines/users, movies, series detail, episodes,
  signed-grant player and the Engine page (start/stop, VOD queue, progress,
  gateway bandwidth totals).
- VOD metadata, series episodes and S3/MinIO presigned upload/download.
- EPG: XMLTV import, channel/programme APIs and player XMLTV export.
- Bouquets: tenant groups with ordered stream membership, assigned to lines.
- Resellers: role, prepaid credit, wallet ledger and line ownership.
- Billing: plans, draft invoices and wallet-charged payments.
- Settings: panel/media configuration and encrypted TMDB key storage.
- Library scanner: folder scan for movies and series with optional TMDB metadata.
- Legacy migration: `app:import-legacy` for users, lines, streams and bouquets.
- Operations assets: production nginx TLS/rate-limit config, backup script +
  systemd timer, HA blueprint and k6 load tests.
- Stream engine (clean-room XUI.one behaviour): exact segment command, per
  stream JSON progress (`POST /progress`), serial VOD queue with fast-start
  MP4 output, offline placeholder in the data plane, restart after recovery
  with 60→900 s back-off, engine API + panel UI.
- Go data plane: HLS playlist rewrite, single-flight segment cache, Range,
  SSRF allow-list, offline fallback (`GATEWAY_OFFLINE_FILE`), totals via
  `/v1/stats` and metrics.
- PostgreSQL schema migrations, SQLite test profile, Docker Compose and CI.

## Live deployment

The new panel is running on the VPS at `http://81.181.198.198` and
`https://81.181.198.198` (self-signed IP certificate; trusted TLS needs a
domain). Native deployment details are in
[docs/vps-deployment.md](docs/vps-deployment.md).

## Installation (production)

Two supported paths:

**1. Native VPS (Debian/Ubuntu) — recommended for a single server.**

Download `SuStreamPanel-<version>.zip` from the
[releases page](https://github.com/TalaveraSama/supanelstream/releases), then:

```bash
unzip SuStreamPanel-<version>.zip
sudo python3 install
```

The Python entry point (fork_xc_vm style) runs a preflight — root, Debian/Ubuntu,
bundle completeness, ports in use — executes `deploy/install.sh` (PostgreSQL,
Redis, PHP-FPM and nginx with HTTP + self-signed HTTPS, generated secrets in
`/opt/fork-panel-core/control-plane/.env.local`, migrations, first owner) and
then **verifies** the services and the database, printing
`INSTALLATION INCOMPLETE` instead of a false success if anything is missing.

- `python3 install --dry-run` — preflight and plan, changes nothing.
- Knobs are environment variables: `PANEL_HOST`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`,
  `ADMIN_TENANT`, `ADMIN_SLUG`, `SKIP_ADMIN=1`, `APP_DIR`, `PANEL_HTTPS=off`.
- The classic path still works: `tar -xzf fork-panel-core-<version>-linux-amd64.tar.gz
  && cd fork-panel-core-<version> && sudo ./deploy/install.sh`.

Upgrades: extract the new bundle over the same host and run
`sudo ./deploy/upgrade.sh` (a timestamped backup is taken first). Details in
[docs/upgrade.md](docs/upgrade.md).

Uninstall:

```bash
sudo python3 uninstall --dry-run   # print the plan, change nothing
sudo python3 uninstall             # dumps the DB to /root/supanelstream-uninstall-<ts>/, then removes the panel
sudo python3 uninstall --drop-db   # also drops the panel database and role
```

Packages (nginx, PostgreSQL, Redis, PHP) are kept on purpose and the script
says so at the end.

**2. Docker Compose (development / evaluation).**

```bash
cp .env.example .env        # then edit the secrets
docker compose up -d --build
docker compose exec control-plane php bin/console doctrine:migrations:migrate
docker compose exec control-plane php bin/console app:create-admin <email> <password> "<tenant>" <slug>
```

## Not implemented yet

- TLS, production backup drills and capacity certification for the live host.
- Tax, renewals, PDF invoices and payment providers.
- Executed production migration/cutover is complete for users, lines, streams
  and bouquets; categories/EPG history from the old panel were not imported.

## Quick start (development)

Requirements: Docker 24+, Docker Compose v2, Go 1.24+ (for host tests).

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec control-plane php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec control-plane php bin/console app:create-admin owner@example.com 'change-this-password' 'Demo' demo
```

Open:

- panel: http://localhost:3000
- control plane: http://localhost:8080/healthz
- data plane: http://localhost:8081/healthz

Go tests:

```bash
cd data-plane
go test ./...
```

Vue development (with Symfony on :8080):

```bash
cd web
npm install
npm run dev
```

PHP syntax checks (no dependencies needed):

```bash
./scripts/php-lint.sh
```

## Layout

```
api/               OpenAPI contract (source of truth)
control-plane/     Symfony application (PHP 8.3+)
data-plane/        Go streaming gateway
docs/              architecture, ADRs, threat model, roadmap
web/               Vue 3 + TypeScript panel (Phase 2)
compose.yaml       PostgreSQL, Redis, NATS, MinIO, services
```

## Design rules

1. **No code copied from other panels.** Compatibility is a black-box contract.
2. **Control and data planes are separate processes.** PHP never carries video.
3. **Every grant is signed, scoped and short-lived.**
4. **Tenant isolation is enforced in the domain, not only in SQL filters.**
5. **No untyped arrays across module boundaries.** DTOs and value objects.
6. **Every endpoint has a contract test and every migration is reversible.**
7. **Observability is part of the definition of done:** metrics, logs, traces.
8. **Security defaults:** deny by default, SSRF allow-list, rate limits, audit log.

## License

Proprietary. Copyright (c) 2026 TalaveraSama. All rights reserved.
This repository contains no AGPL code. See [LICENSE](LICENSE).
