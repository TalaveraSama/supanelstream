# Roadmap

## Phase 0 — Foundation (done)

- [x] Clean-room repository and licensing boundary
- [x] Architecture, ADR, threat model, OpenAPI contract
- [x] Go data-plane skeleton: signed grants, SSRF allow-list, single-flight cache
- [x] Symfony control-plane skeleton and Docker Compose stack
- [x] CI: Go tests, PHP lint, container/YAML lint
- [x] Provision staging environment

## Phase 1 — Identity, tenants, lines, catalog (core done)

- [x] Users, tenants, RBAC (JWT, tenant-scoped controllers)
- [x] Lines with argon2id secrets and `max_connections`
- [x] Streams CRUD with tenant isolation
- [x] Grant issuance from control plane to data plane
- [x] Go HLS playlist rewrite + segment gateway
- [x] Xtream adapter: login, live/VOD, M3U, XMLTV, `/live`, `/movie`
- [x] Contract tests for player_api/get.php/live redirect
- [ ] Categories, EPG and series compatibility
- [x] Vue 3 admin shell: login, dashboard, lines, streams, player
- [ ] Reseller/subscriber views

## Phase 2 — Data plane and panel

- [x] Stream engine: segment command, progress files, VOD queue, offline
  placeholder, back-off supervisor, engine API and panel page
- [x] Gateway totals (`/v1/stats`) and offline-fallback metric
- [ ] Go HLS playlist/segment gateway with fanout
- [ ] Redis session accounting; NATS revocation
- [x] Vue 3 + TypeScript panel with the XUI.one theme as default
- [ ] Stream status history and alerts
- [ ] Load test: 500 concurrent sessions on a 1 Gbps node

## Phase 3 — VOD, EPG, resellers

- [x] Movies/series metadata and episodes
- [x] S3/MinIO presigned uploads and `s3://` sources
- [x] Series Xtream compatibility (`get_series`, `get_series_info`, `/series`)
- [x] EPG import/export (XMLTV)
- [x] Bouquets with ordered stream membership
- [x] Line-bouquet assignment and Xtream catalog filtering
- [x] Reseller line ownership
- [x] Reseller prepaid credit + wallet ledger
- [x] Plans, draft invoices and wallet-charged payments
- [x] Panel settings and encrypted TMDB key
- [x] Folder scanner for movies/series with metadata enrichment
- [ ] Watch folders and background incremental scans
- [ ] Tax, renewals, PDF invoices and payment providers
- [ ] Reseller-owned lines

## Phase 4 — Scale and operations

- [x] Production nginx TLS/rate-limit config
- [x] Encrypted-at-rest backup script and systemd timer
- [x] HA topology blueprint
- [x] k6 control-plane and data-plane load tests
- [x] Legacy import command (dry-run + users/lines/streams/bouquets)
- [x] Production VPS deployment (native nginx/PHP-FPM/PostgreSQL)
- [x] Executed legacy migration and cutover
- [x] Self-signed IP TLS + nginx rate limits active
- [ ] Trusted TLS with a real domain/certificate
- [ ] Backup restore drill and HA failover drill
- [ ] Measured capacity at target concurrency
- [ ] Multi-node data plane + anycast/GeoDNS
- [ ] FFmpeg ingest/fanout, optional transcoding

## Definition of done (every phase)

- OpenAPI updated and linted.
- Unit + contract + integration tests green.
- Migration reversible.
- Metrics, logs, traces and alerts present.
- Threat model reviewed.
- No copied code; provenance recorded.
