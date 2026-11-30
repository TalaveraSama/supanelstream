# Instalación y actualización de releases

Esta guía cubre dos casos: instalar un release **desde cero** y actualizar un
VPS que ya tiene una versión anterior (la ruta usada en producción, descrita
en `docs/vps-deployment.md`).

## Qué paquete bajar

| Asset del release | Cuándo usarlo |
|---|---|
| `fork-panel-core-<v>-linux-amd64.tar.gz` | **Recomendado**: incluye `vendor/` de PHP, el binario del data plane para Linux x86_64, los assets web compilados y `scripts/upgrade.sh`. No requiere composer ni Go en el servidor. |
| `fork-panel-core-<v>-source.tar.gz` | Instalación/actualización compilando en el destino: requiere `composer` (y Go solo si hay que recompilar el gateway). |
| `data-plane-gateway-linux-amd64` | Solo el binario del data plane, por si se quiere actualizar ese servicio a mano. |
| `SHA256SUMS` | Verificación de integridad de todos los assets. |

```bash
sha256sum -c SHA256SUMS
```

## Actualizar sobre una versión anterior (VPS nativo)

El script conserva `control-plane/.env.local` (secrets), el estado en
`control-plane/var/` y la base de datos; antes de tocar nada crea un backup en
`/var/backups/fork-panel-core/pre-upgrade-<fecha>`.

```bash
# 1. Descargar y descomprimir el bundle completo en el VPS
tar -xzf fork-panel-core-<v>-linux-amd64.tar.gz
cd fork-panel-core-<v>

# 2. Ejecutar la actualización (root)
sudo ./deploy/upgrade.sh
```

El script hace, en orden: backup → sincroniza `control-plane/` (sin borrar
`.env.local` ni `var/`) → `composer install` solo si el bundle no trae
`vendor/` → migraciones (`--allow-no-migration`) → limpia y regenera la cache →
publica los assets web en `/opt/fork-panel-core/web` → instala el binario
`data-plane/gateway` y reinicia `fork-panel-core-data` → reinicia PHP-FPM y
recarga nginx.

Variables opcionales: `APP_DIR`, `BACKUP_DIR`, `PHP_FPM`,
`DATA_SERVICE`, `SKIP_MIGRATIONS=1`, `SKIP_SERVICES=1`.

### Rollback

El propio script imprime los comandos con el backup que creó:
restaurar `control-plane/`, `web/` y `gateway.old` desde
`/var/backups/fork-panel-core/pre-upgrade-<fecha>` y reiniciar servicios.
La base de datos no se modifica en este release (no incluye migraciones
destructivas); aun así, `scripts/backup-native.sh` corre a diario y
`pg_dump` es la red de seguridad antes de cualquier upgrade.

## Instalar desde cero

1. Dependencias: `apt install postgresql php8.3-fpm php8.3-pgsql nginx` (y el
   gateway binario viene en el bundle).
2. Copiar `control-plane/` a `/opt/fork-panel-core/control-plane` y
   `web-dist/` a `/opt/fork-panel-core/web`.
3. Crear `control-plane/.env.local` con `APP_ENV=prod`, `DATABASE_URL`,
   `STREAM_GATEWAY_PUBLIC_URL`, `STREAM_GRANT_SECRET` (plantilla:
   `.env.example`).
4. `php bin/console doctrine:migrations:migrate --env=prod`.
5. Instalar FPM pool y nginx desde `deploy/vps/`; unidad systemd del data
   plane desde `deploy/vps/fork-panel-core-data.service`.
6. Crear el usuario owner:
   `php bin/console app:create-admin <email> <password> "<tenant>" <slug>`.

## Novedades de configuración (opcionales)

| Variable | Dónde | Efecto |
|---|---|---|
| `ENGINE_PROGRESS_URL` | `control-plane/.env.local` | Base URL que ffmpeg usa para reportar progreso (`-progress`). Por defecto `http://127.0.0.1`; el endpoint `/progress` solo acepta loopback. |
| `GATEWAY_OFFLINE_FILE` | `/etc/fork-panel-core/data-plane.env` | Placeholder TS que el gateway sirve cuando el origen está caído (`X-Offline-Fallback: 1`). Sin la variable se mantiene el 502 de siempre. Para generar el archivo: `ffmpeg -f lavfi -i testsrc=size=1280x720:rate=25 -t 10 -c:v libx264 -f mpegts /var/cache/fork-panel-core/offline.ts` y luego `systemctl restart fork-panel-core-data`. |

## Tareas periódicas nuevas (opcionales)

- Cola VOD: `php bin/console app:vod:tick` cada minuto (cron o timer), procesa
  la cola creada desde el panel (Engine → VOD start).
- Los timers `fork-panel-stream@*` existentes siguen funcionando igual.

## Verificación post-upgrade

```bash
curl -fsS http://127.0.0.1:8081/healthz
curl -s  http://127.0.0.1:8081/v1/stats | head
systemctl list-timers 'fork-panel-stream@*'
```

Y en el panel: login → **Engine** (estado de streams, Iniciar/Detener, cola
VOD, totales del gateway) → comprobar que el tema XUI.one es el activo.
