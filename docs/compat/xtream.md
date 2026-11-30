# Xtream compatibility adapter

The adapter is an edge contract over the original control plane. It does not
contain code from Xtream Codes or any panel; it implements the public HTTP
behavior needed by players.

## Endpoints

| Endpoint | Status |
|---|---|
| `GET /player_api.php?username=&password=` | Login JSON |
| `GET /player_api.php?...&action=get_live_categories` | Fixed `Live` category |
| `GET /player_api.php?...&action=get_live_streams` | Tenant live streams |
| `GET /player_api.php?...&action=get_vod_categories` | Fixed `VOD` category |
| `GET /player_api.php?...&action=get_vod_streams` | Tenant movies |
| `GET /player_api.php?...&action=get_short_epg` | Empty list (Phase 3) |
| `GET /get.php?username=&password=&type=m3u_plus&output=ts` | M3U playlist |
| `GET /xmltv.php?username=&password=` | Empty XMLTV (Phase 3) |
| `GET /live/{user}/{pass}/{stream}.m3u8` | 302 to signed gateway playlist |
| `GET /movie/{user}/{pass}/{stream}.mp4` | 302 to signed gateway playlist |

## Flow

1. The player authenticates with a **line** username/password.
2. The adapter resolves the tenant and enabled streams.
3. `/live` and `/movie` issue a short-lived signed grant and redirect to the Go
   data plane (`/v1/playlists/{grant}`).
4. The data plane rewrites HLS child URLs to signed segment grants and serves
   cached segments with Range support.

No origin URL is exposed to the player.

## Limitations (Phase 1)

- One fixed category per type (`Live`, `VOD`); category tables land in Phase 3.
- Series/episodes, EPG, catch-up and archive are not implemented yet.
- `get_live_streams`, `get_vod_streams` and `get_series` return numeric
  `stream_id`/`series_id` values. New streams get a stable random numeric ID;
  imported streams keep their legacy MySQL ID.
- `get_live_streams` uses numeric IDs compatible with XCIPTV/Smarters/TiviMate.
- `stream_gateway_public_url` must be reachable by players (public HTTPS in
  production, not the Docker service name).
- Line usernames are unique per tenant; the adapter requires global uniqueness
  for player login. Enforce a global index or add a tenant selector in Phase 2.
