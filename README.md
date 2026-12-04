# Toko XYZ — Deployment Guide

Laravel 13 e-commerce app. Deploy on a VPS with a public IP using Docker. No reverse proxy or tunnel required — the `app` container binds directly to host port 80.

## Architecture

```
Browser → http://<PUBLIC_IP> (or domain) → app container (:80 host → :8321 nginx)
                                              ├─ php-fpm
                                              ├─ scheduler (schedule:work)
                                              ├─ queue (queue:work)
                                              └─ MySQL (db container)
```

- `app` container runs nginx + php-fpm + scheduler + queue via supervisor (single unit).
- `db` = mysql:8.4, persisted in named volume `dbdata`.
- App storage (uploads) persisted via bind mount `./storage/app/public`.
- Auto-refund scheduler (`orders:reconcile`) runs hourly via `schedule:work` — **required**, no cron needed.

## Prerequisites

- Docker + Compose on the VPS
- Public IP + port 80 open in firewall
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
```

## Domain (DNS)

- Create an **A record**: `toko.infmys.my.id` → `<PUBLIC_IP>`.
- Verify: `curl -I http://toko.infmys.my.id`
- Update `APP_URL` to match the scheme you actually serve.

### HTTPS (optional)

Port 80 is bound by the container. To serve HTTPS, put **Caddy** (or certbot) in front:

```
toko.infmys.my.id {
    reverse_proxy 127.0.0.1:8080
}
```

Change the compose port mapping to `"127.0.0.1:8080:8321"` so Caddy owns 80/443. Caddy auto-provisions Let's Encrypt certificates.

## Verify

```bash
docker compose ps
docker compose exec app php artisan schedule:list    # 0 * * * * orders:reconcile
docker compose exec app php artisan about            # confirms env + DB
docker compose logs -f app
curl -I http://localhost
```

Then run a live payment flow end-to-end.

## Troubleshooting

- **Midtrans payments fail / refunds stuck** — check live keys and that the Midtrans refund feature is activated on the account (QRIS API refunds return 412 until enabled). App flags failures via `refund_failed_at` instead of falsely marking refunded.
- **Images not loading** — ensure `storage:link` ran and the bind mount is in place.
- **Frontend not reflecting changes** — rebuild image (`docker compose build`) since assets are compiled at build time.
- **Domain unreachable** — open port 80 (`sudo ufw allow 80/tcp`) and confirm the A record points to the public IP.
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
