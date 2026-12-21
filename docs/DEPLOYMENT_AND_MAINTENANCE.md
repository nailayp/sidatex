# Panduan Deployment & Pemeliharaan SIDATEX BPS Provinsi Riau

Dokumen ini disusun bagi administrator sistem dan developer baru sebagai acuan standar pemasangan (*deployment*), konfigurasi produksi aman, pemeliharaan rutin, pencadangan, serta pemulihan (*rollback*) aplikasi **SIDATEX** (Laravel 13 + MySQL 8 + Vite).

---

## 1. Prasyarat Lingkungan Server

| Komponen | Spesifikasi Minimum Terverifikasi | Catatan |
|---|---|---|
| **PHP** | `8.4.x` (`8.4.25` teruji) | Ekstensi wajib aktif: `bcmath`, `fileinfo`, `gd`, `mbstring`, `openssl`, `pdo_mysql`, `pdo_sqlite`, `xml`, `xmlreader`, `zip`; OPcache aktif |
| **PHP INI Runtime** | `upload_max_filesize >= 128M`, `post_max_size >= 128M`, `memory_limit >= 1024M`, `max_execution_time >= 300`, `date.timezone = Asia/Jakarta` | Dibutuhkan untuk unggah & streaming Excel Neraca hingga 100 MB (lihat batas validasi [NeracaController.php](file:///d:/laragon/www/sidatex/app/Http/Controllers/NeracaController.php)) |
| **Database** | MySQL `8.0.x` (`8.0.30` teruji) | Charset/Collation: `utf8mb4` / `utf8mb4_unicode_ci`; `max_allowed_packet >= 64M` (lokal teruji `512M`); `STRICT_TRANS_TABLES` aktif |
| **Web Server / Proxy** | Nginx / Apache (Linux) atau Laragon (Windows) | `DocumentRoot` **wajib** menunjuk ke `public/`; Nginx atur `client_max_body_size 128M;` & `fastcgi_read_timeout 300s;` (Apache: `TimeOut 300`) |
| **Aset Frontend** | `public/build/manifest.json` + Node.js/Vite (`v24`/`npm 11`) untuk build ulang | Bundel lokal memuat CSS Tailwind, font, dan `resources/js/app.js` |
| **Koneksi Klien** | Akses HTTPS ke `cdn.jsdelivr.net`, `unpkg.com`, `*.tile.openstreetmap.org` | Atau siapkan *self-hosting* bila server intranet terputus total dari internet |

---

## 2. Daftar Periksa Konfigurasi `.env` Produksi

Jangan pernah menyalin `.env` pengembangan langsung ke produksi. Gunakan template [.env.example](file:///d:/laragon/www/sidatex/.env.example) dan terapkan nilai berikut pada server tayang:

| Variabel | Nilai Wajib Produksi | Alasan Keamanan / Operasional |
|---|---|---|
| `APP_ENV` | `production` | Memastikan *debug hooks* serta Laravel Boost (`/ _boost`) terkunci mati total |
| `APP_DEBUG` | `false` | Mencegah kebocoran *stack trace*, SQL, maupun konfigurasi pada halaman error |
| `APP_KEY` | Nilai acak `base64:...` (32 byte) unik server | Wajib ada; **jangan** pernah mencetak atau mem-*commit* ke Git |
| `APP_URL` | `https://<domain-resmi-bps>` | Menjamin *signed route* dan redirect URL selalu menggunakan HTTPS |
| `LOG_CHANNEL` | `daily` | Memutar log harian (`storage/logs/laravel-YYYY-MM-DD.log`) agar disk tidak penuh |
| `LOG_LEVEL` | `warning` atau `error` | Mengurangi *noise* log sekaligus mempertahankan catatan error penting |
| `DB_CONNECTION` | `mysql` (host, port, database, user, password kuat) | Gunakan akun MySQL dengan *least privilege* khusus database SIDATEX |
| `SESSION_DRIVER` | `database` | Konsisten dengan tabel `sessions` (atau `redis` bila tersedia) |
| `SESSION_ENCRYPT` | `true` | Mengenkripsi payload sesi di penyimpanan |
| `SESSION_SECURE_COOKIE` | `true` | Cookie sesi hanya dikirim lewat koneksi HTTPS (*wajib HTTPS aktif*) |
| `BOOST_ENABLED` / `BOOST_BROWSER_LOGS_WATCHER` | `false` / `false` | Pertahanan berlapis menonaktifkan pemantau log pengembangan |

### Konfigurasi Reverse Proxy & HTTPS
- Jika aplikasi dipasang di balik reverse proxy (Nginx / Apache / Load Balancer) yang menangani terminasi TLS/SSL, aktifkan konfigurasi `$middleware->trustProxies(at: '<IP_PROXY_RESMI>')` pada [bootstrap/app.php](file:///d:/laragon/www/sidatex/bootstrap/app.php) agar deteksi HTTPS (`SESSION_SECURE_COOKIE`), *rate-limiter* login (`$request->ip()`), dan URL *signed route* bekerja akurat.
- Aktifkan header `Strict-Transport-Security: max-age=31536000; includeSubDomains` pada web server setelah HTTPS terverifikasi stabil.

---

## 3. Izin Direktori & Optimasi Cache Laravel

Pastikan user proses PHP-FPM / web server memiliki akses **read-write** hanya pada direktori runtime berikut (direktori kode `app/`, `config/`, `routes/`, `.env` cukup *read-only* bagi worker HTTP):

- `storage/` (`storage/app/private/`, `storage/app/public/`, `storage/logs/`, `storage/framework/sessions/`, `storage/framework/views/`, `storage/framework/cache/`)
- `bootstrap/cache/`

Catatan penyimpanan & *storage link*:
- Seluruh berkas unggahan DBF/Excel dan hasil *staging* preview disimpan secara terisolasi pada disk `local` (`storage/app/private/`) agar **tidak** dapat diakses langsung melalui URL HTTP publik.
- Jalankan `php artisan storage:link` bila `public/storage` belum tersedia pada server Linux/Windows untuk aset publik di `storage/app/public/`.

Setelah `.env` produksi ditetapkan:

```bash
composer install --no-dev --optimize-autoloader
npm ci && npm run build   # jika belum ada public/build/ atau ada pembaruan aset
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

> [!IMPORTANT]
> Jangan pernah menjalankan `php artisan config:cache` pada workstation sebelum mengeksekusi server browser testing terisolasi (`scripts/start-browser-test-server.ps1`), dan selalu bersihkan dengan `php artisan optimize:clear` setelah mengedit `.env` produksi.

---

## 4. Prosedur Deployment Aman (Step-by-Step)

1. **Cadangkan Database & Berkas Saat Ini (Wajib):**
   - Jalankan `powershell -ExecutionPolicy Bypass -File .\scripts\backup-sidatex-db.ps1` untuk membuat dump MySQL tervalidasi di `storage/backups/`.
   - Cadangkan `.env` dan folder `storage/app/` ke luar web root sesuai [SOP_BACKUP_RESTORE_DAN_MIGRATION.md](file:///d:/laragon/www/sidatex/docs/SOP_BACKUP_RESTORE_DAN_MIGRATION.md).
   - Verifikasi file backup dapat dipulihkan pada database sementara terisolasi (`sidatex_restore_verify`), lalu hapus database sementara setelah cocok.
2. **Aktifkan Mode Pemeliharaan:**
   ```bash
   php artisan down --retry=60
   ```
3. **Terapkan Kode Rilis & Dependensi:**
   - Tarik tag/rilis kode terverifikasi (hindari membawa berkas `.env`, `storage/backups/`, atau berkas log).
   - Jalankan `composer install --no-dev --optimize-autoloader` dan pastikan `public/build/manifest.json` tersedia.
4. **Periksa Migrasi (Jangan Gunakan `--seed` atau `migrate:fresh`):**
   ```bash
   php artisan migrate:status
   # Jalankan hanya jika ada migration pending yang telah disetujui penanggung jawab:
   # php artisan migrate --force
   ```
5. **Bangun Cache & Periksa Integritas:**
   ```bash
   php artisan optimize:clear
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   php artisan up
   ```
6. **Verifikasi Pasca-Deployment (Read-Only):**
   - Uji akses `/login`, `/dashboard`, `/filtering-data`, dan `/up` melalui HTTPS.
   - Verifikasi header respons (`Content-Security-Policy` memakai `nonce` acak, `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`).
   - Pastikan **0** error baru pada `storage/logs/laravel-*.log`.

---

## 5. Prosedur Pemeliharaan Rutin

- **Backup Berkala (Database & Off-Laptop):**
  - Pada Windows/Laragon, jalankan [scripts/backup-sidatex-db.ps1](file:///d:/laragon/www/sidatex/scripts/backup-sidatex-db.ps1) secara terjadwal + salin `storage/backups/`, `.env` terpisah aman, dan `storage/app/` ke media eksternal/server cadangan di luar laptop pengembang.
  - Pada server Linux pusat, gunakan `mysqldump --defaults-extra-file=/root/.my.cnf --single-transaction --routines --triggers --events sidatex --result-file=/var/backups/sidatex/sidatex_backup_$(date +%Y%m%d_%H%M%S).sql.tmp`, verifikasi penanda `-- Dump completed on`, lalu ubah nama menjadi `.sql` dan uji *restore* berkala ke database sementara.
  - Cadangkan *source code* melalui `git push` ke repositori resmi (pastikan `.env`, `storage/backups/`, `*.sql`, `*.sqlite*`, dan `referensi_bps/` tetap diabaikan oleh [.gitignore](file:///d:/laragon/www/sidatex/.gitignore)).
- **Rotasi & Pembersihan Log:** Dengan `LOG_CHANNEL=daily`, pantau ukuran folder `storage/logs/` secara berkala; arsipkan log lama sebelum dihapus agar jejak audit tetap terjaga.
- **Pembersihan Staging Preview Sementara:** Hapus berkas preview yatim berusia > 24 jam di `storage/app/private/temp_staging/` dan `storage/app/private/temp_neraca_preview/` bila diperlukan (jangan pernah menghapus berkas batch terarsip atau folder sumber upload).
- **Larangan Mutlak Operasional:** Jangan pernah menjalankan `migrate:fresh`, `db:wipe`, `TRUNCATE`, `DELETE` massal transaksi, atau `db:seed` terhadap database produksi aktif.

---

## 6. Prosedur Rollback Darurat

Apabila setelah *deployment* ditemukan kegagalan kritis fungsional, keamanan, atau integritas data:

1. **Hentikan Trafik ke Aplikasi:**
   ```bash
   php artisan down
   ```
2. **Pulihkan Kode ke Rilis Stabil Sebelumnya:**
   - Kembalikan direktori aplikasi ke tag/arsip rilis sebelum *deployment* (jangan menghapus `storage/app/` atau `.env` produksi kecuali memang rusak).
   - Bersihkan cache lama:
     ```bash
     php artisan optimize:clear
     php artisan config:cache
     php artisan route:cache
     php artisan view:cache
     ```
3. **Rollback Skema/Database (Hanya Jika Migrasi Baru atau Mutasi Data Terjadi):**
   - Ambil dump forensik kondisi bermasalah terlebih dahulu ke nama file baru agar tidak menimpa backup lama.
   - Jika tidak ada perubahan skema/data transaksi, **cukup rollback kode aplikasi** (langkah 2) tanpa menyentuh database.
   - Jika database benar-benar mengalami kerusakan/korupsi skema pasca-deployment:
     1. Pastikan target restore pada perintah MySQL adalah database target yang sah.
     2. Verifikasi berkas backup pra-deployment memiliki penanda `-- Dump completed on` dan SHA-256 yang sesuai.
     3. Pulihkan menggunakan `mysql --defaults-extra-file=... <target_db> -e "SOURCE <path_backup.sql>"` (lihat Bagian 4 di [SOP_BACKUP_RESTORE_DAN_MIGRATION.md](file:///d:/laragon/www/sidatex/docs/SOP_BACKUP_RESTORE_DAN_MIGRATION.md)).
     4. Cocokkan ulang jumlah baris `data_batches`, transaksi, data mart, dan status `RILIS`.
4. **Aktifkan Kembali Layanan & Audit:**
   ```bash
   php artisan up
   ```
   Verifikasi login, dashboard, dan catat kronologi insiden sebelum menjadwalkan perbaikan ulang.
