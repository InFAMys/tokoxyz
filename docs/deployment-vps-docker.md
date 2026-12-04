# Deploy Toko XYZ ke VPS dengan Docker

Stack: container **caddy** (reverse proxy + HTTPS otomatis via Let's Encrypt, port 80/443), container **app** (nginx + php-fpm + queue worker + scheduler via supervisor), dan container **db** (MySQL 8.4). Caddy meneruskan trafik ke `app:8321` (internal).

## 1. Prasyarat VPS

- Ubuntu 22.04/24.04, disk ≥ 20 GB
- **RAM: disarankan 2 GB.** Minimum 1 GB **hanya jika** memakai swap (lihat di bawah) — build image butuh memori lebih besar dari runtime.
- Docker + Compose plugin
- Public IP VPS + port 80 & 443 terbuka di firewall
- Domain yang mengarah (A record) ke IP VPS

```bash
curl -fsSL https://get.docker.com | sh
sudo usermod -aG docker $USER && newgrp docker
```

Buka port (jika pakai ufw):

```bash
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
```

### VPS 1 GB RAM — WAJIB tambah swap

Tanpa swap, build (`npm` + `vite` + `composer`) dan MySQL bisa OOM. Tambah 2 GB swap:

```bash
sudo fallocate -l 2G /swapfile
sudo chmod 600 /swapfile
sudo mkswap /swapfile
sudo swapon /swapfile
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
free -h   # pastikan Swap: 2.0Gi
```

Stack sudah dikonfigurasi hemat memori untuk 1 GB: MySQL buffer pool 128 MB, php-fpm maksimal 3 worker, opcache 64 MB, JIT off. Runtime aman; **build tetap berat** — build bisa memakan 5–10 menit dan swap aktif.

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

> Di VPS 1 GB: pastikan swap aktif sebelum build. Bila build gagal dengan `signal: killed` / exit 137, itu OOM — tambah swap lalu ulangi. Alternatif: build image di mesin lokal lalu `docker save`/`docker load` ke VPS.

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
docker compose logs -f caddy
curl -I https://toko.infmys.my.id
```

## 6. Domain + HTTPS otomatis (Caddy)

Stack sudah menyertakan container **Caddy** yang menerbitkan & memperbarui sertifikat Let's Encrypt secara otomatis. Cukup:

- Buat **A record**: `toko.infmys.my.id` → `<PUBLIC_IP_VPS>` (tunggu propagasi DNS)
- Set di `.env`:
  ```dotenv
  APP_DOMAIN=toko.infmys.my.id
  ACME_EMAIL=admin@toko.infmys.my.id   # email notifikasi Let's Encrypt
  APP_URL=https://toko.infmys.my.id
  ```
- Buka port 80 + 443 di firewall (lihat langkah 1)
- Restart stack agar Caddy membaca env:
  ```bash
  docker compose up -d
  docker compose logs -f caddy   # tunggu "certificate obtained successfully"
  ```

Caddy listen di port **80/443** host dan meneruskan ke `app:8321` (internal). Sertifikat disimpan di volume `caddydata`, tidak hilang saat rebuild.

> Syarat Let's Encrypt: domain **harus** sudah mengarah ke IP VPS dan port 80/443 dapat diakses publik. Untuk uji tanpa domain asli, jalankan Caddy dengan `tls internal` (self-signed) — edit `docker/Caddyfile`.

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

> **Migrasi DB + gambar dari lokal ke VPS** (termasuk cara transfer pakai rsync / scp / tar): lihat [docs/migrasi-db-dan-gambar.md](migrasi-db-dan-gambar.md).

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
| Domain / HTTPS gagal | port 80/443 tertutup, DNS salah, atau A record belum propagasi | `sudo ufw allow 80/tcp; sudo ufw allow 443/tcp`; cek A record; `docker compose logs caddy` |
| Build mati `exit 137` / `signal: killed` | OOM (RAM 1 GB tanpa swap) | Tambah swap 2 GB (lihat langkah 1), build ulang |
| Container `db` restart terus | MySQL kehabisan memori | Pastikan `docker/mysql.cnf` ter-mount; kurangi `innodb_buffer_pool_size` |

## Catatan

- `entrypoint.sh` otomatis: storage:link, `config:cache`, `route:cache`, `view:cache`, lalu menjalankan supervisor (nginx + php-fpm + scheduler `schedule:work` + `queue:work`).
- Container **caddy** memegang port **80/443** host dan meneruskan ke `app:8321` (internal). Sertifikat HTTPS diurus Caddy (Let's Encrypt).
- `.env` di-mount ke container; jangan commit `.env` ke git.