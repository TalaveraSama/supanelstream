# Data plane

Go service that validates signed stream grants, fetches media segments once,
caches them on disk, and serves them with HTTP Range support.

## Endpoints

| Method | Path | Purpose |
|---|---|---|
| GET | `/healthz` | Liveness |
| GET | `/readyz` | Readiness |
| GET | `/metrics` | Prometheus text |
| GET | `/v1/stats` | JSON totals: requests, bytes, cache hit ratio, offline fallbacks, uptime |
| GET | `/v1/playlists/{grant}` | HLS playlist rewrite |
| GET | `/v1/segments/{grant}` | Validated segment with Range |

## Offline fallback

With `GATEWAY_OFFLINE_FILE=/path/offline.ts` the gateway serves the
placeholder (marked `X-Offline-Fallback: 1`, `no-store`) whenever the origin
cannot be reached for a segment. This reproduces the observed outage
behaviour without copying any original code: the player keeps its buffer for
roughly the first 30 seconds, the placeholder covers the dead window, and the
control-plane supervisor restarts the stream about 60 seconds after the
source recovers (with escalating back-off up to 900 s if restarts keep
failing). Without the variable the gateway keeps failing loudly with a 502.

## Security defaults

- HMAC-SHA256 grants, 5-minute TTL.
- Origin host allow-list (`GATEWAY_ALLOWED_HOSTS`).
- Loopback/private/link-local literal IPs rejected.
- Redirect targets re-validated (max 5).
- Max segment size and request timeouts.
- No shell execution.

## Local run

```bash
export GATEWAY_HMAC_SECRET=0123456789abcdef0123456789abcdef
export GATEWAY_ALLOWED_HOSTS=example.com
export GATEWAY_CACHE_DIR=./cache
go run ./cmd/gateway
```

## Tests

```bash
go test ./...
```
