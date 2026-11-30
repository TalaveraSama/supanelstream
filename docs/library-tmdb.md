# Settings, TMDB and library scanner

## Settings

Admin → **Settings** stores tenant-level configuration in `settings`:

- `panel_name`
- `media_base_url` (e.g. `https://panel.example.com/media`)
- `library_roots` (one path per line)
- `scanner_extensions`
- `tmdb_api_key` (encrypted with `APP_SECRET`; can also come from the
  `TMDB_API_KEY` environment fallback)

The UI never returns the TMDB key; it only shows a masked hint. Leave the field
empty to keep the existing key.

## TMDB

- Test: `GET /api/v1/settings/tmdb-test?query=Inception`.
- `TmdbClient` uses TMDB v3 search with Spanish metadata.
- Scanner enrichment fills overview, poster, year when a match is found.

## Library scanner

Admin → **Library**:

- **Preview scan** returns counts and samples without writing.
- **Import matching files** creates/updates movies and series episodes.
- Paths must be inside a configured root; traversal outside roots is rejected.
- Max 5000 matching files per run.

Supported:

| File | Behavior |
|---|---|
| `.strm` | reads the first URL inside and uses it as source |
| `.mp4/.mkv/.avi/.mov/.ts/.m3u8` | builds `media_base_url + relative path` |

Movies are detected from `Title.Year` naming. Series are detected from
`SxxExx`/`SxxExx` filename patterns and grouped into a series stream with
episodes.

## Serving local media

For local files, nginx must expose the folder. Example:

```nginx
location /media/ {
    alias /srv/fork-panel-media/;
    autoindex off;
    add_header Accept-Ranges bytes;
    add_header Access-Control-Allow-Origin *;
}
```

Then set `media_base_url` to `https://81.181.198.198/media` and put the files
under `/srv/fork-panel-media`. This is intentionally public media storage: a
signed panel grant hides the origin from the player, but the media URL itself is
not authenticated. Use S3/private CDN if you need signed media URLs.

`deploy/vps/nginx-media.conf` is the ready-made snippet.

## Not implemented

- Watch folders/background incremental scans (currently on demand).
- Multi-root matching for a single item.
- NFO file parsing and subtitle files.
- Per-tenant media storage quotas.
