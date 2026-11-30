# VOD, series and S3

## Model

- **Movies** are `streams` with `kind = movie`.
- **Series** are `streams` with `kind = series`.
- **Episodes** belong to a series stream and are stored in `episodes`.
- Both movies and episodes accept `http(s)://` and `s3://bucket/key` sources.

## Endpoints

| Method | Path | Purpose |
|---|---|---|
| GET | `/api/v1/streams?kind=movie` | Movie catalog |
| POST | `/api/v1/streams` | Create movie/series |
| PATCH | `/api/v1/streams/{id}` | Metadata, source, enabled |
| GET | `/api/v1/streams/{id}/episodes` | Episode list |
| POST | `/api/v1/streams/{id}/episodes` | Add episode |
| PATCH/DELETE | `/api/v1/episodes/{id}` | Update/delete episode |
| POST | `/api/v1/episodes/{id}/grants` | Signed playback URL |
| POST | `/api/v1/storage/uploads` | Presigned S3 PUT |

## S3 configuration

```dotenv
S3_ENDPOINT=http://minio:9000
S3_REGION=us-east-1
S3_BUCKET=vod
S3_ACCESS_KEY=panel
S3_SECRET_KEY=change-me
S3_PATH_STYLE=true
```

`POST /api/v1/storage/uploads` returns a presigned PUT URL and object key. The
client uploads directly to S3/MinIO, then stores `s3://<bucket>/<key>` as the
stream source.

## Playback behavior

- **HLS (`*.m3u8`)**: signed playlist grant → Go gateway → rewritten segment
  grants → shared cache.
- **Progressive MP4/TS**: the API returns a presigned/direct URL, so native
  players get Range support without proxying a multi-GB file through PHP.

## Caveats

- `S3_ENDPOINT` must be reachable by the data plane. A browser upload needs a
  public endpoint and MinIO CORS rules; otherwise upload from a backend job.
- The `vod` bucket is not created automatically yet; create it with `mc mb`.
- EPUB/EPG/categories, transcoding and multi-bitrate ladders are future phases.
- Direct MP4 playback bypasses data-plane statistics by design.
