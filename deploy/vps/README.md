# Native nginx TLS + rate limiting

These are the files installed on the current VPS (Ubuntu nginx 1.24).

## Rate limits

`nginx-rate-limits.conf` goes in `/etc/nginx/conf.d/`:

- login: 5 req/min, burst 10
- panel API: 30 req/s, burst 60
- media/grants: 60 req/s, burst 120
- concurrent connections: 40 per IP

All violations return **429**, not 503.

## TLS

`nginx-tls-selfsigned.conf` is a temporary certificate for the IP address. It
keeps the panel usable over HTTPS, but browsers and IPTV clients will show a
certificate warning. Keep HTTP available for IPTV clients.

For a trusted certificate you need a domain:

```bash
# DNS: panel.example.com A 81.181.198.198
apt install certbot
certbot certonly --webroot -w /var/www/certbot -d panel.example.com
```

Then replace in the 443 server:

```nginx
ssl_certificate     /etc/letsencrypt/live/panel.example.com/fullchain.pem;
ssl_certificate_key /etc/letsencrypt/live/panel.example.com/privkey.pem;
server_name panel.example.com;
```

and optionally redirect HTTP to HTTPS. Do not enable HSTS until a trusted
certificate is working.

## Install

```bash
cp nginx-rate-limits.conf /etc/nginx/conf.d/fork-panel-core-limits.conf
cp nginx-locations.conf /etc/nginx/snippets/fork-panel-core-locations.conf
cp nginx-media.conf /etc/nginx/snippets/fork-panel-core-media.conf
# HTTP + HTTPS sites, then:
nginx -t && systemctl reload nginx
```
