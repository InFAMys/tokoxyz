# Deploy Toko XYZ ke VPS dengan Docker

Stack: satu container **app** (nginx + php-fpm + queue worker + scheduler via supervisor) + satu container **db** (MySQL 8.4). Nginx app listen di port **8321** di dalam container, dipetakan ke port **80** host (`ports: "80:8321"`) — langsung dapat diakses lewat public IP VPS, tanpa reverse proxy.

## 1. Prasyarat VPS

- Ubuntu 22.04/24.04, RAM ≥ 2 GB, disk ≥ 20 GB
- Docker + Compose plugin
- Public IP VPS + port 80 terbuka di firewall

```bash
curl -fsSL https://get.docker.com | sh
sudo usermod -aG docker $USER && newgrp docker
```

Buka port 80 (jika pakai ufw):

```bash
sudo ufw allow 80/tcp
```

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
curl -I http://localhost
```

## 6. Domain (DNS ke public IP)

Arahkan domain ke IP VPS:

- Buat **A record**: `toko.infmys.my.id` → `<PUBLIC_IP_VPS>`
- Tunggu propagasi DNS, lalu cek: `curl -I http://toko.infmys.my.id`
- Pastikan `APP_URL` di `.env` sudah `https://toko.infmys.my.id` (atau `http://` bila belum pasang TLS), lalu `docker compose exec app php artisan config:cache`

### HTTPS (opsional, disarankan)

Karena port 80 sudah dipakai container, gunakan **Caddy** atau **certbot standalone** untuk TLS. Contoh cepat dengan Caddy sebagai reverse proxy host:

```bash
sudo apt install -y caddy
```

`/etc/caddy/Caddyfile`:

```
toko.infmys.my.id {
    reverse_proxy 127.0.0.1:8080
}
```

Lalu ubah mapping port app ke `127.0.0.1:8080` di `docker-compose.yml` (`ports: "127.0.0.1:8080:8321"`) agar Caddy yang menangani 80/443. Caddy otomatis menerbitkan sertifikat Let's Encrypt.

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
| Domain tidak bisa diakses | port 80 tertutup / DNS salah | `sudo ufw allow 80/tcp`; cek A record ke public IP |

## Catatan

- `entrypoint.sh` otomatis: storage:link, `config:cache`, `route:cache`, `view:cache`, lalu menjalankan supervisor (nginx + php-fpm + scheduler `schedule:work` + `queue:work`).
- Container app dipetakan ke port **80** host. Untuk HTTPS, lihat bagian Caddy di langkah 6.
- `.env` di-mount ke container; jangan commit `.env` ke git.