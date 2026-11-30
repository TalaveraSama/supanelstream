# Motor del stream (estilo XUI.one, clean-room)

Este documento describe el motor de streaming del panel tal como reproduce el
comportamiento observado en XUI.one 1.5.13 durante el laboratorio (ver
`/hallazgos/` en el sitio web del panel). No copia código del panel original:
cada pieza es una implementación propia a partir del comportamiento medido.

## Piezas y dónde viven

| Regla observada | Implementación propia |
|---|---|
| Comando de segmentación exacto (`-f segment`, mpegts, `+live+delete`, `-progress` hacia un endpoint local) | `control-plane/src/Streaming/FfmpegSegmentCommand.php` |
| `progress.php` guarda JSON por stream (`content/streams/<id>_.progress`) | `ProgressParser` + `ProgressStore` + `ProgressController::post` (`POST /progress?stream_id=N`, solo loopback) |
| VOD: `api?action=vod&function=start` encola; la cola procesa `type='movie'` y deja `content/vod/<id>.mp4` | `VodJobStore` + `VodWorker` + `VodCommand` + `app:vod:tick` + `POST /api/v1/engine/streams/{id}/vod/start` |
| Caída de origen: ≤30 s buffer, proceso muerto → se sirve placeholder, ffmpeg vuelve en ≤60 s | `StreamSupervisor` + `StreamWorker` + `StreamStateStore`; fallback en el data plane con `GATEWAY_OFFLINE_FILE` (`X-Offline-Fallback: 1`) |
| Reinicio con back-off: intentos fallidos duplican la espera hasta un tope de 900 s; ventana de escalada a los 150 s | `StreamSupervisor::backoffDelay()`, `OFFLINE_ESCALATION_SECONDS`, `RESTART_BACKOFF_CAP_SECONDS` |
| `max_connections`: no se registran sesiones extra, pero pueden servirse | `LineConnectionRegistry` |
| Totales de ancho de banda del data plane | `GET /v1/stats` (Go) + métrica `fork_panel_offline_fallbacks_total` |

## Línea de tiempo de una caída

```text
t=0     el origen deja de responder; el reproductor consume buffer (~30 s)
t≈30    ffmpeg muere; el data plane empieza a servir offline.ts (X-Offline-Fallback: 1)
t<60    el worker no reinicia mientras el origen siga caído (decide: offline)
t>=60   origen recuperado → nuevo ffmpeg (decide: restart); si falla otra vez,
        la espera sube: 60 → 120 → 240 → 480 → 900 s (tope)
t=150   el estado se marca como "prolonged" en la API / UI del motor
```

## API del motor (JWT, por tenant)

| Método y ruta | Acción |
|---|---|
| `GET /api/v1/engine/overview` | Estado de todos los streams + resumen + URL del gateway |
| `GET /api/v1/engine/streams/{id}` | Estado, progreso ffmpeg y trabajo VOD de un stream |
| `POST /api/v1/engine/streams/{id}/start` | Un tick del reconciliador (sondea origen y arranca si toca) |
| `POST /api/v1/engine/streams/{id}/stop` | Detiene el proceso y limpia la ventana offline |
| `POST /api/v1/engine/streams/{id}/vod/start` | Encola la película (cola serial) |
| `GET /api/v1/engine/streams/{id}/vod` | Estado del último trabajo VOD |

El panel web los consume en **Engine** (`/engine`): tarjetas de color, pills
de estado, progreso (fps, bitrate, velocidad), botones Iniciar/Detener/VOD y
los totales del gateway leídos de `/v1/stats`.

## Variables nuevas

| Variable | Dónde | Uso |
|---|---|---|
| `ENGINE_PROGRESS_URL` | control-plane | Base que ffmpeg usa para `-progress` (por defecto `http://127.0.0.1`) |
| `GATEWAY_OFFLINE_FILE` | data-plane | Placeholder TS servido cuando el origen no responde |

## Comandos

```bash
php bin/console app:stream:tick 4 'https://origin/live.m3u8'   # un tick de reconciliación
php bin/console app:vod:tick                                   # un tick de la cola VOD
```

Ambos son idempotentes y guardan su estado en `var/streams` y
`var/content/vod`, pensados para un temporizador/cron.
