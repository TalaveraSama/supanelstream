# Paridad funcional con XC_VM 2.7.x (clean-room)

Objetivo: reproducir **comportamiento**, no código. Nada de este repositorio se
copia de Vateron/XC_VM; las funciones se especifican desde documentación pública,
la UI y pruebas de caja negra.

## Método

1. **Requisito**: una capacidad observable (pantalla, endpoint, efecto).
2. **Especificación**: entradas, salidas, estados y errores esperados.
3. **Prueba**: unitaria, contrato HTTP, integración o carga.
4. **Evidencia**: captura/log/fixture versionado.
5. **Provenance**: `docs/adr/0001-clean-room-architecture.md`; prohibido copiar
   código, plantillas o binarios del panel de referencia.

Estados:

- **Completo**: existe, tiene prueba y se verificó en el VPS.
- **Parcial**: existe la base, faltan estados/errores o prueba.
- **Faltante**: no existe.
- **Bloqueado**: depende de una decisión externa (licencia, hardware, dominio).

## Matriz

| Área | Capacidad | Estado | Hueco / criterio de aceptación |
|---|---|---|---|
| Identidad | Login JWT, `/auth/me` | Completo | — |
| Identidad | Tenants y RBAC owner/admin/reseller | Completo | Roles, grupos con permisos extra, endpoint `/auth/permissions` y soporte limitado verificado |
| Líneas | CRUD, Argon2id, expiración, `max_connections` | Completo | — |
| Líneas | Bouquets por línea | Completo | — |
| Líneas | Límite de conexiones efectivo y rotación | Completo | Grant 429, heartbeat cliente/data plane, cierre y política rotate con expulsión de la sesión más antigua |
| Líneas | Bloqueo por IP, país, ISP/ASN, user-agent | Completo | IP/CIDR, UA, país, ASN e ISP por nombre con GeoIP local |
| Usuarios | Usuarios, resellers, wallet y créditos | Parcial | Falta auto-servicio reseller completo y grupos |
| Tickets | Soporte con mensajes y estados | Parcial | Hilos, estados, adjuntos, asignación y notificaciones in-app; faltan email/push |
| Auditoría | Log de acciones admin | Completo | Mutaciones y login (éxito/fallo/2FA) con actor/IP/detalle, UI, CSV y retención |
| Catálogo | Streams live/movie/series | Completo | — |
| Catálogo | Categorías y orden | Completo | CRUD por tenant/kind, reorder estable y asignación a streams |
| Catálogo | Bouquets ordenados | Completo | — |
| Catálogo | Providers/fuentes y salud por origen | Parcial | CRUD, check manual, timer, gauges e importación M3U con dedupe; faltan reintentos e importación Xtream |
| EPG | Import/export XMLTV, canales, programas | Completo | Importación con upsert incremental y reimportación verificada; falta mapeo automático a streams |
| VOD | Películas, series, episodios, S3 | Completo | — |
| VOD | Timeshift / archivo | Completo | Archivo HLS rolling, token, playlist reescrita, retención por ventana, `start/duration` recortados e integración Xtream; sin UI de player/EPG |
| VOD | Grabaciones programadas | Completo | Programación, ejecución ffmpeg, estado, descarga, borrado y comando de retención; verificado en VPS |
| Motor | Copia/transcode FFmpeg, progreso, backoff | Completo | — |
| Motor | Cola VOD y MP4 fast-start | Completo | — |
| Motor | Ingesta RTMP | Completo | nginx-rtmp por stream key, autorización on_publish y HLS; verificado con testsrc |
| Motor | Miniaturas de streams | Completo | Generación ffmpeg, JPEG 320 px, API autenticada y vista previa en UI |
| Motor | Subtítulos | Parcial | VTT sidecar por stream y pista en el player; falta muxing/entrega HLS |
| Entrega | Gateway HLS, caché, Range, SSRF | Completo | — |
| Entrega | Fanout multi-cliente | Parcial | Single-flight de segmentos y playlists con métrica `playlist_shared`; falta un proceso por canal con clientes adheridos |
| Entrega | Balanceo HTTP propio (sticky/least-active) | Completo | Ver `loadbalancer/` |
| Entrega | Registro de nodos y leases | Completo | Heartbeat, UI, LB dinámico, auto-registro, drenaje y leases con expiración/revocación |
| Dispositivos | API Xtream (`player_api`, `get.php`, XMLTV) | Completo | — |
| Dispositivos | MAG / Stalker portal | Completo | MAC por línea, handshake, perfil, géneros, canales y playback tanto en raíz `/portal.php` como en `/api/v1/stalker`; faltan endpoints STB avanzados |
| Dispositivos | Enigma2 | Parcial | Bouquet `userbouquet.fpc.tv` con servicios 4097 y auth por token/usuario; falta EPG y estados en el receptor |
| Web | Panel Vue, tema XUI.one, Engine | Completo | — |
| Web | Búsqueda global y acciones masivas | Completo | Búsqueda global y bulk enable/disable en streams, líneas y usuarios |
| Facturación | Planes, facturas, wallet | Parcial | Planes, facturas, impuestos, renovación, PDF, webhook HMAC y reembolsos; falta proveedor concreto |
| Módulos | Registro de módulos | Parcial | Falta instalar/actualizar/desinstalar con firma |
| Operación | Backups PostgreSQL y verificación | Parcial | `pg_dump`, listado, descarga y `pg_restore --list`; faltan cifrado, timer y simulacro de restore |
| Operación | Updates y rollback del panel | Parcial | Versión, backups, verificación, mantenimiento y manifiesto firmado con checksums; falta aplicar release y rollback automático |
| Operación | Métricas Prometheus y alertas | Completo | `/api/v1/metrics` con token + reglas en `deploy/prometheus/` |
| Seguridad | 2FA, rate limit login, bloqueo por fuerza bruta | Completo | TOTP con UI, códigos de recuperación de un solo uso, rate limit nginx y bloqueo 5/15 min |
| Seguridad | Blocklist IP/ASN/UA | Completo | Blocklist global IP/CIDR, UA, país, ASN e ISP con GeoIP local y refresco mensual |
| Escala | HA multi-nodo y GeoDNS | Bloqueado | Requiere ≥2 servidores y DNS |
| Calidad | Carga 500 sesiones / 1 Gbps | Bloqueado | Requiere hardware de prueba |

## Estado al cierre de la ronda 40

Verificado en el VPS 81:

- Panel `http://81.181.198.198/` sirviendo login/API.
- Suite PHP: **88 tests / 451 assertions**.
- Go: data-plane y load balancer con tests propios.
- Límite de sesiones, heartbeat de cliente y data plane, rotación y bloqueos IP/UA/país/ASN/ISP.
- 2FA TOTP + códigos de recuperación, brute force y modo mantenimiento.
- Tickets con mensajes, adjuntos, asignación y notificaciones in-app.
- Grabaciones: 10 s y 5 s completadas y descargadas (2.04 MB / 527 KB).
- Miniaturas: JPEG de 10,287 bytes servido y visible en la UI.
- GeoIP: 362,998 rangos de país y 409,312 de ASN; bloqueo NI verificado.
- LB dinámico: alta y retirada de nodo sano verificadas; leases con revocación.
- Auditoría: CSV exportado y purga; métricas con token (403 sin token).
- Backups: dump de 11.7 MB, verificación de 172 entradas y descarga 200.

Brechas que impiden declarar paridad completa:

1. Timeshift/archivo y subtítulos.
2. RTMP ingest, fanout multi-cliente y MAG/Stalker/Enigma2.
3. HA real de base de datos/almacenamiento y GeoDNS.
4. Canal de releases firmado, checksum y rollback automático.
5. RBAC granular, auto-servicio reseller y facturación completa.
6. Notificaciones email/push y auditoría de login.
7. Pruebas de carga (500 sesiones / 1 Gbps) en hardware adecuado.

## Puertas de aceptación

Cada capacidad nueva entra solo si:

- [ ] OpenAPI actualizado.
- [ ] Migración reversible.
- [ ] Test unitario + contrato HTTP.
- [ ] Prueba de integración en el VPS.
- [ ] Métrica/log y mensaje de error definidos.
- [ ] Amenaza revisada (SSRF, inyección, autorización).
- [ ] Sin código copiado; referencia de comportamiento en el ADR.

## Fases

### F1 — Núcleo operativo (prioridad ahora)

- Registro de servidores y heartbeat.
- Límite de conexiones y bloqueos por IP/UA.
- Tickets y auditoría.
- Matriz RBAC por recurso.
- Búsqueda global y acciones masivas.

### F2 — Streaming completo

- Timeshift/archivo y grabaciones.
- RTMP ingest.
- Thumbnails/subtítulos.
- Fanout multi-cliente.
- Pruebas de carga.

### F3 — Dispositivos y operación

- MAG/Stalker y Enigma2.
- Updates firmados y rollback.
- Módulos con ciclo de vida.
- Alertas Prometheus.

### F4 — Escala

- Nodos/leases, drenaje, cualquier/GeoDNS.
- Simulacro HA y restore.
- Capacidad medida.

## Riesgos

| Riesgo | Mitigación |
|---|---|
| Copiar sin querer | Revisión de diff + provenance; nada de árboles de referencia en el repo |
| Streaming inestable | Pruebas con origen controlado y caos (cortes, 4xx, latencia) |
| Seguridad | Threat model por endpoint, fuzzing de entradas, SSRF allow-list |
| Recursos del VPS (1 vCPU/2 GB) | Pruebas en staging; producción en hardware mayor |
| Compatibilidad Xtream | Fixtures de caja negra, no código del panel original |

## Primer sprint (S1)

1. Entidad `Server` + heartbeat + API/UI; el LB lee nodos sanos.
2. Límite de conexiones aplicado al grant y pruebas de concurrencia.
3. Reglas de bloqueo por IP/UA en línea y global.
4. Tickets mínimo (crear, responder, cerrar).
5. Auditoría de acciones admin.

Cada punto con migración, tests y verificación en VPS.
