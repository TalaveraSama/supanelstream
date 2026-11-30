# Operations and production readiness

## Data migration

See [migration.md](migration.md). Run `app:import-legacy` with `--dry-run` on a
restored copy first. Never delete the legacy database before the new panel has
run cleanly through the agreed observation window.

## TLS

Use the nginx config in `deploy/nginx/fork-panel-core.conf` behind a public
hostname. Obtain certificates with certbot (webroot mode):

```bash
sudo certbot certonly --webroot -w /var/www/certbot -d panel.example.com
```

Mount `/etc/letsencrypt` into the nginx container (or copy certificates), and
keep `deploy/nginx/proxy_params` at `/etc/nginx/proxy_params`.

## Rate limiting

The edge config defines:

| Zone | Limit | Applies to |
|---|---|---|
| `fpc_login` | 5 req/min, burst 10 | `/api/v1/auth/login` |
| `fpc_api` | 30 req/s, burst 60 | panel API |
| `fpc_stream` | 60 req/s, burst 120 | `/v1/` media/grants |
| `fpc_conn` | 40 concurrent per IP | whole site |

Tune after load tests. Media requests are per segment, not per playback, so the
stream limit should stay well above `viewers / 6`.

## Backups

`scripts/backup.sh` creates a compressed dump of PostgreSQL, configuration and
secrets, plus a SHA-256 checksum. It keeps 14 days by default.

```bash
BACKUP_DIR=/var/backups/fork-panel-core ./scripts/backup.sh
```

Schedule with `deploy/systemd/fork-panel-core-backup.timer`, and ship the archive
off-host encrypted (age/GPG/KMS). A backup that only exists on the same VPS is
not a backup.

Restore outline:

```bash
docker compose stop control-plane data-plane web
docker compose exec -T postgres pg_restore -U panel -d panel --clean --if-exists < postgres.dump
docker compose up -d
```

Test a restore into a staging stack every month.

## HA topology

Current repository is a single-node development stack. Production HA requires:

```
              ┌───────────────┐
 Internet ──► │ LB / anycast  │
              └──┬─────────┬──┘
                 │         │
          ┌──────▼──┐  ┌───▼──────┐
          │ nginx A │  │ nginx B  │
          └──┬───┬──┘  └───┬───┬──┘
             │   │         │   │
   ┌─────────▼┐ ┌▼─────────▼┐ ┌▼────────────┐
   │ control  │ │ control   │ │ data plane  │
   │ plane    │ │ plane     │ │ nodes × N   │
   └────┬─────┘ └─────┬─────┘ └──────┬──────┘
        │             │              │
   ┌────▼─────────────▼───┐    ┌─────▼──────┐
   │ PostgreSQL primary   │    │ S3 / MinIO │
   │ + Patroni replicas   │    └────────────┘
   └──────────────────────┘
   Redis Sentinel · NATS 3-node · metrics/logs
```

Rules:

- Control plane is stateless behind the LB; JWT secret must be shared.
- Data plane grants are stateless; each node has a local segment cache.
- Use a shared S3 bucket for VOD; never replicate media through Postgres.
- Postgres: Patroni/etcd or managed HA; test failover.
- Redis Sentinel for cache/locks; NATS cluster for revocation/lifecycle.
- Health checks: `/healthz`, `/readyz`; drain data-plane nodes before reboot.
- Revocation currently is per request; a NATS-based revocation bus is the next
  step.
- Add Prometheus, Grafana, Loki and alerts before launch.

## Load tests

```bash
# Control plane
k6 run \
  -e PANEL_URL=https://panel.example.com \
  -e PANEL_EMAIL=owner@example.com \
  -e PANEL_PASSWORD='…' \
  tests/load/k6-panel.js

# Data plane (use a real segment URL and the same HMAC secret as the gateway)
k6 run \
  -e GATEWAY_URL=https://panel.example.com \
  -e GATEWAY_HMAC_SECRET='…' \
  -e SEGMENT_URL='https://origin.example.com/seg.ts' \
  -e RATE=100 -e DURATION=2m \
  tests/load/k6-gateway.js
```

Start with 50 segments/s, then 100, 250. Watch nginx 5xx, PHP-FPM saturation,
Postgres connections, Redis latency and NIC throughput. Do not publish capacity
numbers without a completed run.

## Readiness checklist

- [ ] TLS + HSTS verified (ssllabs A/A+)
- [ ] Rate limits tuned and tested
- [ ] Backups restored successfully in staging
- [ ] Postgres/Redis/NATS HA failover drill
- [ ] k6 thresholds green at target concurrency
- [ ] Metrics, logs, alerts, on-call runbook
- [ ] Secrets rotated and stored in a secret manager
- [ ] Data migration rehearsed and rollback tested
- [ ] Legal review of protocol compatibility and content rights
