# Migrasi Database + Gambar ke VPS

Panduan lengkap memindahkan data dari mesin lokal ke VPS produksi: **database** (isi tabel) dan **gambar upload** (`storage/app/public`).

> Gambar **tidak** disimpan di database. DB hanya menyimpan *path* relatif (mis. `brands/5Yfp...png`, `barangs/BRG-XXX/foto1.jpg`). File aslinya ada di `storage/app/public/`. Karena itu DB dan folder gambar harus dipindah **bersama-sama**, dengan struktur path yang sama.

---

## 0. Ringkasan

| Yang dipindah | Sumber lokal | Tujuan VPS | Cara |
|---|---|---|---|
| Database | `mysqldump` | container `db` | `mysql < dump.sql` |
| Gambar | `storage/app/public/` | `/var/www/tokoxyz/storage/app/public/` | `rsync` / `scp` / `tar` |

Di VPS, `storage/app/public` adalah **bind mount** (`docker-compose.yml`) → file yang disalin langsung terbaca aplikasi, tanpa rebuild image.

---

## 1. Ekspor database dari lokal

```bash
cd /home/infmys/Project/tokoxyz
mysqldump -h127.0.0.1 -P3307 -uinfmys -p \
  --single-transaction --routines --triggers --set-gtid-purged=OFF \
  tokoxyz > tokoxyz-db-export-$(date +%F).sql
```

- `-P3307` = port MySQL lokal (sesuaikan; default 3306).
- `--set-gtid-purged=OFF` mencegah warning GTID saat restore ke server lain.
- Hasil ± beberapa ratus KB–MB di `tokoxyz-db-export-YYYY-MM-DD.sql`.

> Jika VPS baru dibuat dari `migrate --force`, **kosongkan dulu** DB di VPS sebelum import agar tidak bentrok (lihat langkah 4b).

---

## 2. Cek gambar lokal

```bash
du -sh storage/app/public/*
# contoh:
# 39M   storage/app/public/barangs
# 1.2M  storage/app/public/brands
```

Semua yang perlu dipindah ada di dalam `storage/app/public/`.

---

## 3. Pindahkan gambar ke VPS

Pilih **satu** cara. Semua contoh memakai koneksi SSH dengan private key.

| Cara | Butuh di VPS | Incremental | Resume | Cocok untuk |
|---|---|---|---|---|
| **A. rsync** | `rsync` | ✅ | ✅ | folder besar, sync berulang |
| **B. scp** | tidak ada (bawaan SSH) | ❌ | ❌ | sekali kirim, simpel |
| **C. tar over SSH** | `tar` (bawaan) | ❌ | ❌ | cepat, tanpa rsync di VPS |

> **rsync harus ada di kedua mesin** (lokal *dan* VPS) karena programnya berjalan di dua sisi. `scp` & `tar` cukup di sisi lokal + SSH bawaan VPS.

### Prasyarat SSH key

```bash
chmod 600 ~/.ssh/id_ed25519          # private key harus 600
# opsional, agar tidak ketik passphrase berulang:
eval $(ssh-agent) && ssh-add ~/.ssh/id_ed25519
```

Ganti `user@VPS_IP` dan path key sesuai milik Anda. Jika SSH pakai port non-default, tambah `-p 2222`.

---

### Cara A — rsync (paling baik: incremental & resumable)

**Butuh `rsync` terpasang di LOKAL dan di VPS.**

Cek di VPS:
```bash
ssh -i ~/.ssh/id_ed25519 user@VPS_IP 'command -v rsync || echo "NO RSYNC"'
```

Jika `NO RSYNC`, pasang dulu:
```bash
ssh -i ~/.ssh/id_ed25519 user@VPS_IP 'sudo apt-get update && sudo apt-get install -y rsync'
```

Jalankan dari folder proyek lokal:
```bash
rsync -avz --progress -e "ssh -i ~/.ssh/id_ed25519" \
  storage/app/public/ user@VPS_IP:/var/www/tokoxyz/storage/app/public/
```

- `-a` arsip (pertahankan permission/timestamp), `-v` verbose, `-z` kompresi, `--progress` bar progres.
- **Slash di akhir sumber** (`public/`) = salin *isi* folder, bukan foldernya.
- Port SSH kustom: `-e "ssh -i ~/.ssh/id_ed25519 -p 2222"`.

Sync ulang (mis. setelah ada upload baru) cukup jalankan perintah sama — hanya file baru/berubah yang dikirim. Tambahkan `--delete` bila ingin VPS **persis sama** dengan lokal (hati-hati: file yang tidak ada di lokal akan dihapus di VPS):

```bash
rsync -avz --delete -e "ssh -i ~/.ssh/id_ed25519" \
  storage/app/public/ user@VPS_IP:/var/www/tokoxyz/storage/app/public/
```

---

### Cara B — scp (tanpa perlu rsync di VPS)

`scp` sudah tersedia di hampir semua distro (bagian dari OpenSSH).

```bash
scp -r -i ~/.ssh/id_ed25519 \
  storage/app/public/* user@VPS_IP:/var/www/tokoxyz/storage/app/public/
```

- `-r` rekursif. Ini **bukan** incremental — setiap kali menyalin ulang semua file.
- Port kustom: `scp -P 2222 -r -i ~/.ssh/id_ed25519 ...` (perhatikan `-P` kapital untuk scp).

---

### Cara C — tar over SSH (cepat, tanpa rsync di VPS)

Streaming arsip lewat SSH, tidak butuh `rsync` di VPS:

```bash
tar czf - -C storage/app/public . \
  | ssh -i ~/.ssh/id_ed25519 user@VPS_IP \
    'mkdir -p /var/www/tokoxyz/storage/app/public && tar xzf - -C /var/www/tokoxyz/storage/app/public'
```

- `-C storage/app/public .` = arsipkan isi folder (titik = isi).
- Tujuan diekstrak ke folder yang sama di VPS.

---

## 4. Import database di VPS

### 4a. Kirim file dump ke VPS

Dump berupa satu file kecil, jadi `scp` paling simpel. Pilih salah satu:

```bash
# Cara B — scp (paling simpel)
scp -i ~/.ssh/id_ed25519 tokoxyz-db-export-*.sql user@VPS_IP:/var/www/tokoxyz/

# Cara A — rsync (jika sudah dipakai untuk gambar)
rsync -avz -e "ssh -i ~/.ssh/id_ed25519" \
  tokoxyz-db-export-*.sql user@VPS_IP:/var/www/tokoxyz/

# Cara C — tar over SSH (tanpa rsync di VPS)
cat tokoxyz-db-export-*.sql \
  | ssh -i ~/.ssh/id_ed25519 user@VPS_IP 'cat > /var/www/tokoxyz/tokoxyz-db-export.sql'
```

> Di langkah-langkah import di bawah, ganti nama file `tokoxyz-db-export.sql` dengan nama file asli hasil ekspor (lihat `ls tokoxyz-db-export-*.sql`). Hindari memakai `$(date +%F)` saat import karena tanggal bisa berbeda dengan saat ekspor.

### 4b. (Opsional) Kosongkan DB VPS bila sudah ada data lama

> **PERINGATAN: menghapus semua data.** Hanya jika DB VPS berisi data lama/uji yang ingin diganti total.

```bash
cd /var/www/tokoxyz
docker compose exec -T db sh -c 'exec mysql -u root -p"$MYSQL_ROOT_PASSWORD" -e "DROP DATABASE IF EXISTS $MYSQL_DATABASE; CREATE DATABASE $MYSQL_DATABASE;"'
```

### 4c. Import dump

```bash
cd /var/www/tokoxyz
docker compose exec -T db sh -c 'exec mysql -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' \
  < tokoxyz-db-export.sql
```

Atau pakai user aplikasi (bukan root):

```bash
docker compose exec -T db sh -c 'exec mysql -u "$MYSQL_USER" -p"$MYSQL_PASSWORD" "$MYSQL_DATABASE"' \
  < tokoxyz-db-export.sql
```

> `-T` penting: menonaktifkan TTY agar `stdin` (file dump) bisa masuk lewat pipe.

### 4d. Verifikasi isi

```bash
docker compose exec -T db sh -c 'exec mysql -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE" -e "SHOW TABLES; SELECT COUNT(*) AS barang FROM barangs; SELECT COUNT(*) AS pesanan FROM pesanan;"'
```

---

## 5. Finalisasi di VPS

```bash
cd /var/www/tokoxyz

# pastikan symlink public/storage ada
docker compose exec app php artisan storage:link

# segarkan cache config (env berubah)
docker compose exec app php artisan config:cache

# (opsional) bersihkan cache view/route
docker compose exec app php artisan optimize:clear
```

### Perbaiki kepemilikan & permission gambar

Container menjalankan **www-data (uid 33)**. Jika upload baru gagal atau gambar tidak terbaca:

```bash
sudo chown -R 33:33 /var/www/tokoxyz/storage/app/public
sudo chmod -R 775 /var/www/tokoxyz/storage/app/public
```

---

## 6. Verifikasi akhir

1. Buka situs `https://toko.infmys.my.id`.
2. Cek halaman produk / detail barang → gambar harus muncul (URL `.../storage/barangs/...`).
3. Login, buka keranjang, cek riwayat pesanan → data dari dump tampil.
4. Uji upload gambar baru (tambah brand/barang) → harus sukses (bukti permission benar).

---

## 7. Troubleshooting

| Gejala | Penyebab | Solusi |
|---|---|---|
| `rsync: command not found` di sisi remote | rsync tak ada di VPS | Pasang di VPS, atau pakai Cara B/C |
| `Permission denied (publickey)` | key salah / permission key | `chmod 600` key, cek `user@IP`, tambah `-i` path benar |
| Gambar 404 | `storage:link` belum / path beda | `php artisan storage:link`; pastikan struktur `barangs/`, `brands/` sama |
| Upload baru gagal (permission) | owner folder bukan www-data | `chown -R 33:33 storage/app/public` |
| Import error `Unknown database` | DB belum dibuat | Buat DB dulu (langkah 4b) |
| Import error `Table already exists` | DB belum dikosongkan | Kosongkan (4b) lalu import ulang |
| Data ada tapi gambar lama tak muncul | folder gambar belum disalin | Ulangi langkah 3 |
| `mysql: [Warning] Using a password on the command line` | normal | abaikan |

---

## 8. Ringkasan perintah (TL;DR)

```bash
# LOKAL — ekspor DB
mysqldump -h127.0.0.1 -P3307 -uinfmys -p --single-transaction --routines --triggers \
  --set-gtid-purged=OFF tokoxyz > tokoxyz-db-export-$(date +%F).sql

# LOKAL — kirim gambar (pilih SATU)
# A) rsync (butuh rsync di VPS, incremental)
rsync -avz --progress -e "ssh -i ~/.ssh/id_ed25519" \
  storage/app/public/ user@VPS_IP:/var/www/tokoxyz/storage/app/public/
# B) scp (tanpa rsync di VPS)
scp -r -i ~/.ssh/id_ed25519 \
  storage/app/public/* user@VPS_IP:/var/www/tokoxyz/storage/app/public/
# C) tar over SSH (tanpa rsync di VPS)
tar czf - -C storage/app/public . | ssh -i ~/.ssh/id_ed25519 user@VPS_IP \
  'mkdir -p /var/www/tokoxyz/storage/app/public && tar xzf - -C /var/www/tokoxyz/storage/app/public'

# LOKAL — kirim dump
scp -i ~/.ssh/id_ed25519 tokoxyz-db-export-*.sql user@VPS_IP:/var/www/tokoxyz/tokoxyz-db-export.sql

# VPS — import DB
cd /var/www/tokoxyz
docker compose exec -T db sh -c 'exec mysql -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' \
  < tokoxyz-db-export.sql

# VPS — finalisasi
docker compose exec app php artisan storage:link
docker compose exec app php artisan config:cache
sudo chown -R 33:33 storage/app/public && sudo chmod -R 775 storage/app/public
```
