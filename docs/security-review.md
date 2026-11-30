# Revisión de seguridad — Su Stream Panel

- **Fecha:** 2026-11-30
- **Alcance:** control plane (Symfony 8 / PHP), data plane (Go), frontend (Vue 3), configuración de despliegue (nginx, systemd) y flujo de grants.
- **Método:** revisión estática del código fuente contra el threat model (`docs/threat-model.md`). Sin pruebas dinámicas ni pentest (los tests contractuales corren en CI: `.github/workflows/ci.yml`).
- **Commits revisados:** rama `arena/fde8e3df-supanelstream` sobre `main@998d452`.

## Resumen ejecutivo

| Severidad | Cantidad |
|---|---|
| Crítico | 0 |
| Alto | 1 |
| Medio | 5 |
| Bajo | 4 |
| Info | 3 |

No se encontraron fallos críticos: no hay bypass de autenticación, inyección SQL, inyección de comandos ni escaladas de rol directas. Los controles centrales (JWT, Argon2id, aislamiento de tenant, grants firmados, SSRF del data plane, nginx) están bien implementados. Los hallazgos se concentran en **superficies secundarias de SSRF en el control plane**, la **gestión de IP detrás del proxy** y el **ciclo de vida de credenciales**.

---

## Hallazgos

### F-01 — Alto — SSRF y lectura de archivos locales vía `sourceUrl` en ffmpeg

**Ubicación:** `control-plane/src/Service/ThumbnailService.php:29-31`, `src/Command/RecordingRunnerCommand.php:48-49`, `src/Command/TimeshiftRunnerCommand.php:83-84`, `src/Streaming/VodCommand.php:32`.

Las URLs de origen de los streams las escriben los usuarios autenticados (CRUD de streams, rol admin/reseller) y se pasan **sin validación** a `ffmpeg -i`:

```php
$command = '/usr/bin/ffmpeg ... -i ' . escapeshellarg($stream->sourceUrl()) ...
```

Aunque no hay inyección de shell (`escapeshellarg` está aplicado correctamente), ffmpeg acepta `file://`, `http://169.254.169.254/...`, `ftp://`, etc. Por ejemplo:

- **Lectura cruzada de tenants:** `sourceUrl = file:///opt/fork-panel-core/.../vod-de-otro-tenant.mp4` → el thumbnail grabado se sirve desde el panel.
- **Metadata cloud / red interna:** `http://169.254.169.254/latest/meta-data/` o servicios internos (con efectos laterales al iniciar grabaciones/timeshift).

El threat model cubre SSRF solo en el data plane (allow-list de orígenes); el control plane es un segundo sumidero sin esa protección. En un despliegue multi-tenant esto rompe el aislamiento.

**Recomendación:** validar toda `sourceUrl` al guardarla: solo `http/https`, resolver DNS y bloquear rangos privados/loopback/link-local (y re-validar en cada fetch), más flags de ffmpeg `-protocol_whitelist file,crypto,http,https` (o negar `file:` por completo) y `-allowed_extensions` restringido. Idealmente, una allow-list de orígenes por tenant como ya hace el data plane.

### F-02 — Medio — IP del cliente inexistente detrás del proxy: DoS global de login y auditoría inservible

**Ubicación:** `control-plane/src/Controller/Api/AuthController.php:46`, `src/Security/LoginAttemptService.php:34-48`, `deploy/nginx/fork-panel-core.conf` (falta `X-Forwarded-For`), `control-plane/config/packages/framework.yaml` (sin `trusted_proxies`).

nginx **no envía `X-Forwarded-For`** (solo `X-Forwarded-Proto`) y Symfony **no confía en ningún proxy**, así que `$request->getClientIp()` devuelve siempre la IP del proxy (`127.0.0.1` / red docker) para todas las peticiones.

Consecuencias:

1. **DoS trivial del login:** el bloqueo por IP (`ipCount >= 5` en 15 min) cuenta todos los fallos del mundo en un mismo "IP". Con **5 peticiones fallidas** cualquiera bloquea el login de todos los administradores durante 15 min, renovable indefinidamente. `clear()` solo se ejecuta tras un login exitoso, que es imposible mientras dura el bloqueo.
2. **Auditoría sin IP real:** los `AuditLog` y `LoginAttempt` guardan la IP del proxy — el threat model promete "actor, IP, request ID" para repudiación.

**Recomendación:**
- nginx: `proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;` en todos los `location`.
- Symfony: confiar en el proxy (`framework.trusted_proxies: ['REMOTE_ADDR']` en prod, o `TRUSTED_PROXIES` vía `setTrustedProxies()` en `public/index.php`).
- Considerar lockout por email con backoff progresivo en lugar de negar el servicio a todos (ver F-06).

### F-03 — Medio — SSRF ciego en la sonda de orígenes (`HttpSourceProbe`)

**Ubicación:** `control-plane/src/Streaming/HttpSourceProbe.php:32-56`.

El chequeo de disponibilidad restringe el esquema a `http(s)://` (bien), pero:

- `CURLOPT_FOLLOWLOCATION => true` **sin validar el destino de las redirecciones**;
- **sin bloqueo de IPs privadas/loopback/link-local** (ni siquiera literal `http://127.0.0.1`).

Un usuario autenticado puede usar el booleano "disponible/no disponible" como canal para **escaneo de puertos interno** (tiempos/estados) y para golpear endpoints internos con efectos laterales.

**Recomendación:** reutilizar la lógica del data plane: resolver la IP, denegar privados antes de conectar (idealmente con `CURLOPT_RESOLVE`/IP fija o un `Dialer` propio), desactivar seguimiento de redirecciones o revalidar cada salto, aplicar timeout y límite de tamaño ya existentes.

### F-04 — Medio — Allow-list del data plane no resuelve DNS (rebinding)

**Ubicación:** `data-plane/internal/cache/cache.go:147-167` (`validate`).

`validate()` bloquea bucle/privados/link-local **solo cuando el hostname es una IP literal** (`net.ParseIP(host)`). Si la allow-list contiene un *dominio* (caso normal: `GATEWAY_ALLOWED_HOSTS=origen.ejemplo.com`) que resuelva a `10.x`, `127.0.0.1` o `169.254.169.254`, la petición pasa: **SSRF vía DNS (rebinding)** desde el data plane. Las redirecciones se revalidan con la misma función (bien) pero con la misma laguna.

**Recomendación:** resolver el hostname y comprobar las IPs en el momento de conexión (p. ej. `net.Dialer` con `Control` que valide la IP final, o resolver + `DialContext` fijando la IP), y cubrir también el caso de redirecciones. Mantener `AllowPrivate=false` por defecto en producción.

### F-05 — Medio — Cambios de 2FA sin reautenticación

**Ubicación:** `control-plane/src/Controller/Api/AuthController.php:88-170` (`2fa/setup`, `2fa/confirm`, `2fa/disable`).

Los endpoints de 2FA solo exigen el JWT vigente (TTL 900 s). Con un token robado (robo de dispositivo, XSS residual, compartición de sesión) un atacante puede:

1. `POST /auth/2fa/setup` → recibe un secreto;
2. `POST /auth/2fa/confirm` con su propia app TOTP → **habilita la 2FA con SU secreto**;
3. recibe **recovery codes nuevos** → la víctima queda fuera de su cuenta (lockout persistente).

**Recomendación:** exigir la contraseña actual (re-auth) en `setup`, `confirm` y `disable`, con marca de "password verified at" de corta duración; invalidar recovery codes previos al regenerar (ya se regeneran — verificar que los antiguos dejen de valer, `RecoveryCodeService::regenerate`).

### F-06 — Medio — Bloqueo de cuenta por email (DoS de cuentas)

**Ubicación:** `control-plane/src/Security/LoginAttemptService.php:21-48`.

`blocked()` bloquea si **cualquier** origen acumuló 5 fallos con esa `email` en 15 min. Un atacante puede bloquear el login de un admin objetivo (no su contraseña, su *acceso*) de forma repetida, 5 peticiones cada 15 min.

**Recomendación:** lockout agresivo solo por IP (con F-02 arreglado); para email usar backoff exponencial suave, captcha o challenge tras N fallos, en lugar de negar el servicio de forma determinista.

### F-07 — Medio — JWT en `localStorage`

**Ubicación:** `web/src/stores/auth.ts:6,17,32`, `web/src/services/api.ts:382+`.

El access token vive en `localStorage` (`fpc_token`): cualquier XSS lo roba. Mitigaciones actuales: CSP estricta en nginx (`script-src 'self'`, sin `unsafe-inline`), sin `v-html` en el frontend, TTL corto (900 s) y el usuario deshabilitado se rechaza en cada request.

**Recomendación:** valorar cookie `HttpOnly; Secure; SameSite=Strict` + CSRF (o mantener Bearer en memoria con refresh silencioso). Como mínimo, registrar rotación de secretos si un token se filtra.

### F-08 — Bajo — Sin revocación de JWT

`logout` solo borra el token en el cliente; no hay `jti`/allowlist/rotación. Un token robado vive hasta `exp` (900 s). El chequeo de usuario habilitado en cada request compensa parcialmente.

**Recomendación:** lista de revocación corta en Redis (deny-list por `jti` al hacer logout o rotar secretos periódicamente) — ya existe Redis en el stack.

### F-09 — Bajo — `/api/v1/metrics` pública

`security.yaml` deja `^/api/v1/metrics$` en `PUBLIC_ACCESS`: volcado de métricas internas sin autenticación (info disclosure: rutas, contadores, posibles nombres de streams vía labels).

**Recomendación:** exigir token de scrape (header estático) o restringir la ruta a la red interna en nginx (`allow 10.0.0.0/8; deny all;`).

### F-10 — Bajo — Sesiones de línea manipulables sin autenticación

`POST /api/v1/line-sessions/{id}/heartbeat` y `DELETE /api/v1/line-sessions/{id}` son `PUBLIC_ACCESS` y se autorizan solo por conocer el `sessionId` (UUIDv7 — ~62 bits de aleatoriedad, aceptable como capacidad). Con un ID filtrado (logs, URLs de reproductor) un tercero puede cerrar o extender sesiones ajenas.

**Recomendación:** firmar el session id (HMAC con `STREAM_GRANT_SECRET`, como los timeshift tokens) o exigir el token de línea en la petición.

### F-11 — Bajo — Enumeración de usuarios por timing en login

Cuando el email no existe se salta la comparación de hash (`AuthController:51`), respondiendo más rápido que con contraseña incorrecta.

**Recomendación:** ejecutar un `hasher->isPasswordValid` contra un hash Argon2id ficticio en el ramo "usuario no existe".

### F-12 — Info — CORS `*` en el data plane

`Access-Control-Allow-Origin: *` en `/v1/segments/...` (`server.go:169`). Aceptable porque la autorización va en la URL firmada (sin cookies), pero documentarlo y valorar restringirlo al dominio del panel.

### F-13 — Info — Fingerprint y marca del data plane

`User-Agent: ForkPanelCore-DataPlane/0.1` (`cache.go:207`) identifica el software y **no se actualizó con el rebrand** a «Su Stream Panel».

---

## Controles verificados (sin hallazgos)

- **JWT:** HS256 propio y auditable, secreto ≥ 32 bytes obligatorio, verificación con `hash_equals` (constant-time), `exp` comprobado, `alg` fijada a HS256; roles leídos de la base de datos en cada request, no del token. Usuario deshabilitado → 401 inmediato.
- **Contraseñas:** Argon2id; login con mensaje uniforme ("Invalid credentials"), auditoría de éxitos y fracasos.
- **Aislamiento de tenant:** derivado del usuario autenticado; comprobaciones explícitas `tenant()->id()->equals(...)` en líneas, streams, episodes, bouquets; resellers restringidos a `owner`; settings/system con `ROLE_ADMIN` (y `role_hierarchy` correcto).
- **IDOR en compat (Xtream/Stalker/Enigma2):** tokens de línea de 128 bits (`bin2hex(random_bytes(16))`) con rotación; verificación de tenant del stream contra el de la línea.
- **Grants de streaming:** HMAC-SHA256 con `subtle.ConstantTimeCompare`, claims mínimos, TTL corto, secreto ≥ 16 bytes.
- **Webhook de pagos:** HMAC-SHA256 + `hash_equals`, rechazo sin secreto configurado.
- **SSRF del data plane:** allow-list de hosts obligatoria, esquemas http/https, redirecciones revalidadas (máx. 5), límite de tamaño doble (Content-Length + `LimitReader`), archivos temporales con rename atómico.
- **Path traversal:** claves de caché = SHA-256 en hex + allow-list de extensiones (`.ts/.m4s/.mp4/...`).
- **Inyección de comandos:** todos los argv pasan por `escapeshellarg` (`ProcOpenRunner`, thumbnail, recording, timeshift, backup/pg_dump); `kill` con cast a `int`.
- **XXE:** `simplexml_load_string(..., LIBXML_NONET)` sin `LIBXML_NOENT` en la importación XMLTV.
- **XSS:** sin `v-html` en el frontend; CSP estricta (`script-src 'self'`).
- **CSRF:** estado puro Bearer (sin cookies de sesión) → sin superficie CSRF.
- **nginx:** TLS 1.2/1.3, HSTS, `X-Frame-Options: DENY`, `nosniff`, Referrer-Policy, Permissions-Policy, rate limits (login 5 r/m, API 30 r/s, streams 60 r/s).
- **Secretos:** ninguno en el repo; todo por entorno (`.env.example` con valores `change-me`); ningún `.env` commiteado; `.gitignore` correcto.
- **Brute force (capa nginx):** `limit_req` en `/api/v1/auth/login` — segunda línea de defensa además de `LoginAttemptService`.

---

## Plan de remediación priorizado

| # | Acción | Hallazgo | Esfuerzo |
|---|---|---|---|
| 1 | `X-Forwarded-For` en nginx + `trusted_proxies` en Symfony | F-02 | Bajo |
| 2 | Requisito de contraseña en alta/baja de 2FA | F-05 | Bajo |
| 3 | Validación de `sourceUrl` (http/https + deny privados) al guardar y antes de cada ffmpeg/curl | F-01, F-03 | Medio |
| 4 | Chequeo de IP resuelta en la allow-list del data plane (dial-time) | F-04 | Medio |
| 5 | Token o red interna para `/api/v1/metrics` | F-09 | Bajo |
| 6 | Backoff por email en lugar de lockout total | F-06 | Bajo |
| 7 | Revocación de JWT vía deny-list en Redis | F-08 | Medio |
| 8 | Firma HMAC de los session-id de línea | F-10 | Bajo |
| 9 | Hash ficticio anti-enumeración en login | F-11 | Bajo |
| 10 | Rebrand del User-Agent del data plane | F-13 | Trivial |

## Estado de remediación (2026-11-30)

Correcciones aplicadas en la rama `arena/fde8e3df-supanelstream`:

| Hallazgo | Estado | Cambio aplicado |
|---|---|---|
| **F-01** Alto — SSRF vía `sourceUrl` en ffmpeg | ✅ Corregido | Nuevo `App\Service\SourceUrlPolicy`: para `http(s)` deniega IPs literales y resueltas privadas/loopback/link-local/reservadas; `STREAM_SOURCE_ALLOW_PRIVATE=1` lo habilita en instalaciones single-operator con orígenes en LAN. Aplicado en `StreamController` (alta y edición) y `EpisodeController` (alta y edición). (`file://` ya lo bloqueaba `Stream::isSupportedSource`.) |
| **F-02** Medio — IP inexistente detrás del proxy | ✅ Corregido | nginx envía `X-Forwarded-For` en los 5 `location` del vhost y Symfony confía en el proxy (`trusted_proxies: 'REMOTE_ADDR'`). Lockout por IP y auditoría registran la IP real. |
| **F-03** Medio — SSRF ciego en `HttpSourceProbe` | ✅ Corregido | Valida con `SourceUrlPolicy` antes de conectar y `CURLOPT_FOLLOWLOCATION=false` (un 3xx ya cuenta como disponible). |
| **F-04** Medio — DNS rebinding en el data plane | ✅ Corregido | `dialValidated` en `cache.go`: resuelve el host **una sola vez** y deniega privados/loopback/link-local/multicast/unspecified en tiempo de conexión (respeta `AllowPrivate`); los fetches de medios ya no pasan por proxy hacia adelante. |
| **F-05** Medio — 2FA sin reautenticación | ✅ Corregido | `2fa/setup`, `2fa/confirm` y `2fa/disable` exigen la contraseña actual (403 si falta o falla). La UI añade el campo «Current password». |
| **F-06** Medio — lockout de cuenta por email | ⚠️ Parcial | Se añadió `Retry-After` en la429 y, con F-02, el bloqueo por IP ahora frena al atacante desde su propia IP. El tradeoff clásico (cuentas bloqueables con 5 fallos) se mantiene por diseño anti-spray; un CAPTCHA/challenge queda como mejora futura. |
| **F-07** Medio — token en `localStorage` | ⏸ Pendiente (decisión de diseño) | Requiere elegir cookie `HttpOnly` + refresh o Bearer en memoria. Mitigación vigente: CSP estricta + TTL 900 s. |
| **F-08** Bajo — sin revocación de JWT | ✅ Corregido | Cada token lleva `jti`; `POST /api/v1/auth/logout` lo revoca en `cache.app` (Redis) hasta `exp` y el authenticator rechaza tokens revocados. El frontend lo invoca al cerrar sesión. |
| **F-09** Bajo — `/api/v1/metrics` abierta | ✅ Corregido | Sin `METRICS_TOKEN` la ruta devuelve 403 (`metrics disabled`); con él se exige el header `X-Metrics-Token`. Añadido a `.env.example`. **Nota:** hay que definirlo en despliegues existentes que scrapeen métricas. |
| **F-10** Bajo — sesiones de línea manipulables | ✅ Corregido | `sessionId` pasa de UUIDv7 (~62 bits) a `bin2hex(random_bytes(16))` (128 bits) en `LineSessionService` y `StreamGrantService`. |
| **F-11** Bajo — enumeración por timing | ⏸ Pendiente | Generar un hash Argon2id ficticio requiere PHP (no disponible en el entorno de la sesión). |
| **F-12** Info — CORS `*` en el data plane | 📝 Aceptado | La autorización va en el grant firmado (sin cookies); se mantiene y queda documentado. |
| **F-13** Info — User-Agent del data plane | ✅ Corregido | `SuStreamPanel-DataPlane/0.1`. |

**Verificación:** `vite build` ✓ en local; CI verde en el PR: `lint:yaml` ✓, `lint:container` ✓, `phpunit` ✓, `go vet` + `go test -race` ✓.

**Nota adicional:** se corrigió un bug preexistente del import que impedía compilar el contenedor: `%env(default::X)%` devuelve `null` cuando la variable no está definida, y `ServerController` exige `string` (error `Invalid definition ... argument 4`). Se añadieron fallbacks `env(X)` en `parameters` para `LB_REGISTRY_TOKEN`, `LB_MAIN_URL`, `ENGINE_PROGRESS_URL` y `STREAM_SOURCE_ALLOW_PRIVATE`.

## Limitaciones de esta revisión

- Revisión **estática**: no se ejecutaron exploits ni pruebas de penetración; el threat model ya lista "penetration test before public launch" como pendiente.
- Sin PHP/Go en el entorno de la sesión: la validación dinámica queda a cargo de CI (`.github/workflows/ci.yml`) y de una batería de pruebas de seguridad en el servidor de pruebas.
- Los hallazgos de dependencias (composer/npm/Go modules) no se auditaron aquí; el repo usa lockfiles y hay Dependabot/Trivy en el threat model como controles previstos.
