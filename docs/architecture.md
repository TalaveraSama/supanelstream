# Architecture

## 1. Goals and non-goals

### Goals

- Multi-tenant IPTV control panel (admin, reseller, subscriber lines).
- Xtream-compatible player API as an **adapter**, not the core domain.
- HLS/TS delivery through a dedicated Go data plane with one upstream read per
  segment and fanout to many viewers.
- Horizontal scale: control plane replicas, data-plane nodes, shared Postgres,
  Redis and object storage.
- Auditable operations, reproducible deployments, measurable SLOs.

### Non-goals (Phase 0–2)

- Transcoding every channel. Transcoding is a per-stream opt-in, not a default.
- Reimplementing every legacy panel feature before launch.
- Storing video in PostgreSQL.

## 2. System context

```
Admin / Reseller / Subscriber
        │ HTTPS
        ▼
  Control plane (Symfony) ────── PostgreSQL (source of truth)
        │  signed grants              Redis (hot state)
        │  events                     NATS (domain events)
        ▼
  Data plane (Go) ────── origin HTTP(S) ── HLS/TS segments
        │
        ▼
  nginx / CDN ── viewers
```

The **control plane** owns identity, tenancy, catalog, lines, bouquets, billing,
EPG metadata and audit. It never proxies video.

The **data plane** verifies short-lived signed grants, fetches media, caches
segments, and serves bytes. It owns connection/session accounting and emits
metrics/events. It has no admin API.

## 3. Bounded contexts (control plane)

| Context | Responsibility | Key aggregates |
|---|---|---|
| Identity | users, credentials, sessions, MFA | User, Credential, Session |
| Tenancy | tenants, plans, quotas | Tenant, Plan, Quota |
| Catalog | streams, VOD, series, categories, bouquets | Stream, Movie, Series, Episode, Category, Bouquet |
| Subscribers | lines, entitlements, connection limits | Line, Entitlement |
| Billing | reseller credit, invoices | Wallet, LedgerEntry, Invoice |
| EPG | channels, programmes, XMLTV export | Channel, Programme |
| Audit | append-only audit log | AuditEvent |
| Streaming grants | issue/revoke signed grants | StreamGrant |

Contexts communicate through application services and domain events, never by
reaching into each other's tables.

## 4. Data model (initial)

All primary keys are UUIDv7. All tenant-owned tables carry `tenant_id` and a
composite index. Soft delete only where legally required; otherwise append-only
history.

```text
tenants(id, name, slug, status, created_at)
users(id, tenant_id, email, password_hash, role, status, created_at)
lines(id, tenant_id, user_id, username, secret_hash, max_connections,
      expires_at, status, created_at)
streams(id, tenant_id, name, kind, source_url, category_id, epg_channel_id,
        enabled, monitor_interval, created_at, updated_at)
stream_sessions(id, stream_id, line_id, node_id, started_at, last_seen_at,
                bytes_out, bitrate_kbps, revoked_at)
stream_grants(id, stream_id, line_id, jti, expires_at, consumed_at, node_id)
categories(id, tenant_id, name, kind, sort_order)
bouquets(id, tenant_id, name) / bouquet_items(bouquet_id, stream_id)
audit_events(id, tenant_id, actor_id, action, subject, context, created_at)
```

`stream_sessions` is written by the data plane through a narrow internal API,
not by the control plane directly.

## 5. Streaming grants

The control plane issues a grant for `(tenant, line, stream, node)`:

- JWT-like signed token (HMAC or Ed25519), 5-minute TTL, `jti` one-time use.
- Bound to line, stream and optionally client IP/ASN.
- Data plane validates signature, TTL, scope, revocation and connection limit.
- Session accounting is performed by the data plane; revocation is propagated
  via NATS and checked on each playlist/segment request.

No line password appears in a player URL in the new design. The Xtream adapter
keeps its credential flow only at the compatibility edge.

## 6. Data plane design

1. `GET /v1/segments/{grant}` validates grant and SSRF allow-list.
2. Cache key = SHA-256 of the canonical origin URL.
3. First request fetches to a temporary file, fsync + atomic rename.
4. Concurrent requests wait on a per-key single-flight, then read the same file.
5. nginx serves the cached file internally (`X-Accel-Redirect`) or the Go
   service streams it with `http.ServeContent` (Range support).
6. Cache is bounded by TTL and max bytes; eviction is LRU in Phase 3.
7. Metrics: bytes, hit ratio, origin latency, active sessions, errors.

Phase 2 adds an optional FFmpeg ingest per stream that writes HLS segments to a
shared volume; the cache becomes a read-through layer in front of that volume.

## 7. API boundaries

- Public panel API: `/api/v1/*` (OpenAPI, bearer JWT).
- Player compatibility: `/player_api.php`, `/get.php`, `/xmltv.php` (adapter).
- Internal data-plane API: mTLS + service token, `/internal/v1/*`.
- Health: `/healthz` (liveness), `/readyz` (dependencies).
- Metrics: `/metrics` on a private listener.

## 8. Non-functional requirements

| Area | Target |
|---|---|
| Availability | 99.9% monthly control plane; 99.95% data plane |
| p95 API latency | < 150 ms (control plane, excluding media) |
| p95 grant validation | < 5 ms |
| Segment cache hit ratio | > 95% for live edge |
| RPO / RTO | 5 min / 30 min |
| Security | OWASP ASVS L2, SBOM, signed images |
| Observability | OpenTelemetry traces, Prometheus metrics, structured logs |
| Load tests | k6: 1k concurrent HLS sessions per 10 Gbps node |

## 9. Deployment

- Docker images built in CI, signed and scanned (Trivy).
- Kubernetes (or Compose for small installs).
- Postgres managed or Patroni; Redis Sentinel; NATS JetStream.
- nginx ingress with TLS, rate limits, request IDs.
- Blue/green control plane; data-plane nodes drain grants before shutdown.

## 10. Testing strategy

- Unit tests per aggregate and value object.
- Contract tests generated from OpenAPI and protocol fixtures.
- Integration tests against ephemeral Postgres/Redis/NATS.
- Load tests (k6) in CI nightly for the data plane.
- Chaos: kill a data-plane node; grants must fail over or reject cleanly.
