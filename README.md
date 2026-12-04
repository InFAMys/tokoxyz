# Toko XYZ — Deployment Guide

Laravel 13 e-commerce app. Deploy on a VPS with a public IP using Docker. Caddy provides automatic HTTPS (Let's Encrypt) in front of the app.

## Architecture

```
Browser → https://<domain> → Caddy (80/443, auto TLS) → app:8321 → php-fpm/nginx
                                                                   ├─ scheduler (schedule:work)
                                                                   ├─ queue (queue:work)
                                                                   └─ MySQL (db container)
```

- `caddy` container: reverse proxy + automatic Let's Encrypt certificates (ports 80/443).
- `app` container: nginx + php-fpm + scheduler + queue via supervisor (internal :8321).
- `db` = mysql:8.4, persisted in named volume `dbdata`.
- App storage (uploads) persisted via bind mount `./storage/app/public`.
- Auto-refund scheduler (`orders:reconcile`) runs hourly via `schedule:work` — **required**, no cron needed.

## Prerequisites

- Docker + Compose on the VPS
- Public IP + ports 80 & 443 open in firewall
- Domain pointing (A record) to the VPS IP
- Real Midtrans live keys, SMTP, Klikresi keys for production

## Deploy

```bash
git clone <repo> /var/www/tokoxyz && cd /var/www/tokoxyz
cp .env.production.example .env && vim .env   # fill <...> placeholders
docker compose build
docker compose up -d
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --force
docker compose logs -f app
```

### `.env` (production values)

Use `.env.production.example` as the base. Key values:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://toko.infmys.my.id
DB_HOST=db
DB_PORT=3306
DB_DATABASE=tokoxyz
DB_USERNAME=tokoxyz
DB_PASSWORD=<set>
DB_ROOT_PASSWORD=<set>
SESSION_DRIVER=database
QUEUE_CONNECTION=database
CACHE_STORE=database
FILESYSTEM_DISK=public
MIDTRANS_IS_PRODUCTION=true
MIDTRANS_SERVER_KEY=<live>
MIDTRANS_CLIENT_KEY=<live>
MAIL_MAILER=smtp
MAIL_HOST=<smtp>
MAIL_FROM_ADDRESS=<email>
KLIKRESI_KEY=<live>
KLIKRESI_ORIGIN=<live>
KLIKRESI_COURIER=jnt
TURNSTILE_SITE_KEY=0x4AAAAAAGfjiFMvHaLegg4d
TURNSTILE_SECRET=<cloudflare_secret>
TURNSTILE_HOSTNAMES=toko.infmys.my.id
APP_DOMAIN=toko.infmys.my.id
ACME_EMAIL=admin@toko.infmys.my.id
```

## Domain + HTTPS (Caddy)

- Create an **A record**: `toko.infmys.my.id` → `<PUBLIC_IP>`.
- Open ports 80 & 443: `sudo ufw allow 80/tcp && sudo ufw allow 443/tcp`.
- Set `APP_DOMAIN` + `ACME_EMAIL` in `.env`, then `docker compose up -d`.
- Caddy automatically obtains & renews the Let's Encrypt certificate (stored in `caddydata` volume).
- Verify: `docker compose logs -f caddy` → "certificate obtained successfully"; `curl -I https://toko.infmys.my.id`.

> Let's Encrypt requires the domain to resolve to the VPS and ports 80/443 to be publicly reachable. For testing without a real domain, switch Caddy to `tls internal` (self-signed) in `docker/Caddyfile`.

## Verify

```bash
docker compose ps
docker compose exec app php artisan schedule:list    # 0 * * * * orders:reconcile
docker compose exec app php artisan about            # confirms env + DB
docker compose logs -f app
curl -I https://toko.infmys.my.id
```

Then run a live payment flow end-to-end.

## Troubleshooting

- **Midtrans payments fail / refunds stuck** — check live keys and that the Midtrans refund feature is activated on the account (QRIS API refunds return 412 until enabled). App flags failures via `refund_failed_at` instead of falsely marking refunded.
- **Images not loading** — ensure `storage:link` ran and the bind mount is in place.
- **Frontend not reflecting changes** — rebuild image (`docker compose build`) since assets are compiled at build time.
- **Domain unreachable / no HTTPS** — open ports 80 & 443 (`sudo ufw allow 80/tcp; sudo ufw allow 443/tcp`), confirm the A record points to the public IP, and check `docker compose logs caddy`.
- **App 500, `SQLSTATE connection refused`** — `DB_HOST` must be `db` and `DB_PORT=3306`.

## Update / rebuild

```bash
cd /var/www/tokoxyz
git pull
docker compose build
docker compose up -d
docker compose exec app php artisan migrate --force
docker compose exec app php artisan optimize
```
