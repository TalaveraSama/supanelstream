# Worker systemd por stream

Ejecuta `app:stream:tick` cada 15 s para cada stream, conservando el estado en
`var/streams/<id>.json` (pid y tiempo de recuperación).

## Instalación

```bash
sudo install -m 644 deploy/systemd/fork-panel-stream@.service /etc/systemd/system/
sudo install -m 644 deploy/systemd/fork-panel-stream@.timer /etc/systemd/system/
sudo mkdir -p /etc/fork-panel/streams
sudo cp deploy/systemd/stream.env.example /etc/fork-panel/streams/2.env
sudo editor /etc/fork-panel/streams/2.env
sudo mkdir -p /opt/fork-panel-core/control-plane/var/streams
sudo chown -R www-data:www-data /opt/fork-panel-core/control-plane/var/streams
sudo systemctl daemon-reload
sudo systemctl enable --now fork-panel-stream@2.timer
```

Verificación:

```bash
systemctl list-timers 'fork-panel-stream@*'
sudo systemctl start fork-panel-stream@2.service
journalctl -u fork-panel-stream@2.service -n 20
```

## Reversión

```bash
sudo systemctl disable --now fork-panel-stream@2.timer
sudo rm /etc/systemd/system/fork-panel-stream@2.service
sudo rm /etc/systemd/system/fork-panel-stream@2.timer
sudo rm /etc/fork-panel/streams/2.env
sudo rm -rf /opt/fork-panel-core/control-plane/var/streams/2.json
sudo systemctl daemon-reload
```

## Cola VOD

```bash
sudo install -m 644 deploy/systemd/fork-panel-vod.service /etc/systemd/system/
sudo install -m 644 deploy/systemd/fork-panel-vod.timer /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now fork-panel-vod.timer
```

Procesa `app:vod:tick` cada 30 s. Sin este timer, los trabajos creados desde
Engine → VOD start quedan en `queued`.

## Notas

- El servicio es `oneshot`: cada disparo ejecuta un único `tick`.
- `STREAM_SOURCE` debe ser una URL `http(s)`; `s3://` y `file://` devuelven `offline`.
- `STREAM_OUTPUT` es el directorio de segmentos; el proceso ffmpeg escribe
  `<stream>_%d.ts` allí.
- El estado por stream permite mantener el pid entre ejecuciones y respetar la
  espera de 60 s tras recuperar el origen.
