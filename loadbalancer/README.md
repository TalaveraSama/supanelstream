# fpc-lb — balanceador propio de Su Stream Panel

Balanceador HTTP en Go, sin dependencias externas y sin licencia de Vateron.

## Qué hace

- Reparte peticiones entre varios backends (panel XC_VM o cualquier HTTP).
- **Sticky sessions** por cookie `fpc_lb`: una sesión de panel no salta de backend.
- **Least active** para sesiones nuevas, con round-robin en empate.
- **Health checks** cada 5 s; un backend caído deja de recibir tráfico.
- Reenvía `X-Real-IP`, `X-Forwarded-For` y `X-Forwarded-Proto`.
- Métricas y estado en `/__lb/health` y `/__lb/stats` (solo loopback o token).
- Cierre ordenado con SIGTERM.

## Compilar y probar

```bash
cd loadbalancer
go test ./...
go build -trimpath -ldflags="-s -w" -o fpc-lb .
```

## Configuración

```json
{
  "listen": ":8088",
  "admin_token": "cambiar",
  "health_path": "/",
  "backends": [
    { "name": "main-81", "url": "http://127.0.0.1:80" }
  ]
}
```

Añadir un nodo es añadir otro objeto a `backends` y reiniciar el servicio:

```json
{ "name": "main-82", "url": "http://10.0.0.12:80" }
```

## Instalación

```bash
install -m 755 fpc-lb /usr/local/bin/fpc-lb
install -d /etc/fpc-lb
install -m 600 config.example.json /etc/fpc-lb/config.json
install -m 644 fpc-lb.service /etc/systemd/system/fpc-lb.service
systemctl daemon-reload
systemctl enable --now fpc-lb
```

Con el panel escuchando en `127.0.0.1:80`, el balanceador queda en `:8088` y se
puede probar antes de mover el puerto público.

## Paso a producción en el puerto 80

1. Mover XC_VM a `127.0.0.2:80` (editar `bin/nginx/conf/ports/http.conf` y recargar).
2. Cambiar `listen` a `:80` y el backend a `http://127.0.0.2:80`.
3. Reiniciar `fpc-lb`.
4. Verificar login y streaming por `http://IP/`.

Rollback: parar `fpc-lb`, devolver XC_VM a `listen 80;` y recargar nginx.
