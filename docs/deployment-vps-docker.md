# Deploy Toko XYZ ke VPS dengan Docker

Stack: satu container **app** (nginx + php-fpm + queue worker + scheduler via supervisor) + satu container **db** (MySQL 8.4). Nginx app listen di port **8321**, diekspos ke publik lewat Nginx Proxy Manager (network eksternal `nginx-proxy-manager_default`).

## 1. Prasyarat VPS

- Ubuntu 22.04/24.04, RAM ≥ 2 GB, disk ≥ 20 GB
- Docker + Compose plugin
- (Disarankan) Nginx Proxy Manager untuk HTTPS otomatis

```bash
curl -fsSL https://get.docker.com | sh
sudo usermod -aG docker $USER && newgrp docker
```

Pastikan network proxy ada (dipakai `docker-compose.yml`):

```bash
docker network create nginx-proxy-manager_default 2>/dev/null || true
```

> Jika tidak memakai Nginx Proxy Manager, hapus baris `proxynet` dari `docker-compose.yml` dan publish port `8321` di service `app` (`ports: ["8321:8321"]`).

## 2. Ambil kode

```bash
sudo mkdir -p /var/www/tokoxyz && cd /var/www/tokoxyz
git clone <REPO_URL> .
```

## 3. Konfigurasi `.env` (WAJIB disesuaikan untuk Docker)

Gunakan template siap-pakai `.env.production.example` (sudah berisi semua nilai Docker yang benar). Isi placeholder `<...>`:

```bash
cp .env.production.example .env
nano .env   # isi <password_db>, <password_root_mysql>, <secret_key_cloudflare>, kunci Midtrans/Klikresi
```

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://toko.infmys.my.id
APP_KEY=                       # diisi di langkah 5

# Koneksi DB mengarah ke service "db", port internal 3306 (BUKAN 127.0.0.1:3307)
DB_CONNECTION=mysql
DB_HOST=db
DB_PORT=3306
DB_DATABASE=tokoxyz
DB_USERNAME=tokoxyz
DB_PASSWORD=<password_kuat>
DB_ROOT_PASSWORD=<password_root_kuat>   # dipakai container db

SESSION_DRIVER=database
QUEUE_CONNECTION=database
CACHE_STORE=database
FILESYSTEM_DISK=public

# Gateway
MIDTRANS_SERVER_KEY=<...>
MIDTRANS_CLIENT_KEY=<...>
MIDTRANS_IS_PRODUCTION=true
KLIKRESI_KEY=<...>
KLIKRESI_ORIGIN=<...>
KLIKRESI_COURIER=jnt
TRACKING_FAKE=false

# Cloudflare Turnstile (bot protection on login/register)
TURNSTILE_SITE_KEY=0x4AAAAAAGfjiFMvHaLegg4d
TURNSTILE_SECRET=<secret_dari_dashboard_Cloudflare>
TURNSTILE_HOSTNAMES=toko.infmys.my.id
```

> `TURNSTILE_HOSTNAMES` = daftar hostname yang diterima hasil siteverify (dipisah koma). **Jangan** sertakan `localhost`/`127.0.0.1` di production. Jika `TURNSTILE_SECRET` kosong, verifikasi Turnstile dilewati (mode dev).

> `DB_ROOT_PASSWORD` hanya dibaca `docker-compose.yml`, tidak dipakai aplikasi.

## 4. Build image

```bash
docker compose build
```

Tahap build: `node` mengompilasi aset Vite (`public/build`), lalu `php:8.4-fpm` + nginx + composer install production.

## 5. Jalankan & inisialisasi

```bash
docker compose up -d
docker compose exec app php artisan key:generate      # tulis APP_KEY ke .env
docker compose exec app php artisan migrate --force
docker compose exec app php artisan db:seed --force   # opsional: data awal
docker compose exec app php artisan storage:link
```

Cek status:

```bash
docker compose ps
docker compose logs -f app
curl -I http://127.0.0.1:8321
```

## 6. Domain + HTTPS (Nginx Proxy Manager)

Di UI NPM → **Proxy Hosts → Add**:

- Domain: `toko.infmys.my.id`
- Scheme: `http`, Forward Hostname: `app`, Forward Port: `8321`
- Centang **Block Common Exploits**, lalu tab SSL → **Request new certificate**

Setelah domain aktif, pastikan `APP_URL` di `.env` sudah `https://...` lalu `docker compose exec app php artisan config:cache`.

## 7. Update (deploy versi baru)

```bash
cd /var/www/tokoxyz
git pull
docker compose build
docker compose up -d
docker compose exec app php artisan migrate --force
docker compose exec app php artisan optimize:clear   # lalu config/route/view cache dibuat ulang oleh entrypoint
```

## 8. Backup database

```bash
docker compose exec db sh -c 'exec mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' \
  > backup-$(date +%F).sql
```

Restore:

```bash
cat backup-2026-12-04.sql | docker compose exec -T db \
  sh -c 'exec mysql -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'
```

## 9. Perintah rutin

```bash
docker compose logs -f app            # log aplikasi/nginx/queue/scheduler
docker compose restart app            # restart semua proses dalam container
docker compose exec app php artisan tinker
docker compose exec app php artisan orders:reconcile   # reconcile status pengiriman
```

## 10. Troubleshooting

| Gejala | Penyebab | Solusi |
|---|---|---|
| App 500, log `SQLSTATE connection refused` | `DB_HOST` masih `127.0.0.1`/port 3307 | Set `DB_HOST=db`, `DB_PORT=3306`, restart |
| Halaman blank setelah deploy | `APP_KEY` kosong | `docker compose exec app php artisan key:generate` |
| Gambar upload tidak tampil | storage link / volume | `php artisan storage:link`; volume `./storage/app/public` wajib |
| Aset/CSS lama | cache build | `docker compose build --no-cache`, `php artisan view:clear` |
| Queue tidak jalan | worker mati | `docker compose restart app` (supervisor auto-restart) |
| 502 dari NPM | port salah | Forward ke `app:8321` |

## Catatan

- `entrypoint.sh` otomatis: storage:link, `config:cache`, `route:cache`, `view:cache`, lalu menjalankan supervisor (nginx + php-fpm + scheduler `schedule:work` + `queue:work`).
- Jangan ubah `docker/nginx.conf` port kecuali juga menyesuaikan Forward Port di NPM.
- `.env` di-mount ke container; jangan commit `.env` ke git.