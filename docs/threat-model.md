# Threat model (summary, STRIDE)

Scope: control plane, data plane, grant flow, media origin access.

| Threat | Vector | Mitigation |
|---|---|---|
| Spoofing | Stolen panel JWT / line password | Short TTL, rotation, MFA for admins, device binding, rate limits |
| Tampering | Modified grant URL / segment URL | HMAC/Ed25519 signature, canonical URL, constant-time verify |
| Repudiation | Admin changes stream settings | Append-only audit events with actor, IP, request ID |
| Information disclosure | Cross-tenant IDOR | Tenant scope in repositories, policy checks, contract tests |
| DoS | Segment flood / credential stuffing | Per-IP and per-line token buckets, connection limits, nginx limits |
| Elevation of privilege | Reseller edits another tenant | Explicit authorization policies, deny-by-default |
| SSRF | Grant points to internal metadata service | Origin host allow-list, block private/link-local IPs, validate redirects |
| Cache poisoning | Shared cache key collision | SHA-256 of canonical URL + tenant/stream namespace, atomic writes |
| Grant replay | Leaked segment URL | Short TTL, session binding, one-time `jti` for playlists, revocation |
| Supply chain | Malicious dependency/image | Lockfiles, SBOM, signed images, Dependabot, Trivy |
| Secret leakage | Env files in git | `.gitignore`, secret manager, pre-commit scan |

## Trust boundaries

1. Internet → nginx (untrusted input, TLS termination).
2. nginx → control plane (authenticated admin API).
3. Control plane → Postgres/Redis/NATS (private network).
4. Data plane → origin (SSRF boundary; allow-list only).
5. Data plane → internal accounting API (mTLS/service token).

## Abuse cases to test

- A valid grant used from two IPs concurrently.
- A line at `max_connections` requests a new stream.
- A grant for tenant A used with tenant B's stream ID.
- A redirect from an allowed host to `169.254.169.254`.
- A 10 GB segment / slowloris origin.
- Replay after revocation event.

## Open items

- Decide HMAC vs Ed25519 (Phase 1 ADR).
- Define retention for audit and session data.
- Legal review of Xtream protocol compatibility and trademarks.
- Penetration test before public launch.
