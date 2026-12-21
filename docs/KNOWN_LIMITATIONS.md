# Keterbatasan Sistem, Prasyarat Deployment, dan Peningkatan Tertunda (Known Limitations) — SIDATEX

Dokumen ini memisahkan secara tegas antara **Prasyarat Deployment (*Deployment Prerequisites*)**, **Keterbatasan Sistem Aktual (*Known Limitations*)**, dan **Peningkatan yang Ditunda (*Deferred Improvements*)** berdasarkan audit kode, database, dan pengujian hingga Phase 4.14.

---

## 1. Deployment Prerequisites (Wajib Dipenuhi Sebelum Go-Live Produksi)

Item di bawah ini **bukan bug kode**, melainkan langkah wajib lingkungan produksi sebelum aplikasi menerima trafik resmi:

1. **Konfigurasi `.env` Produksi Belum Diterapkan:**
   - `.env` saat ini masih dikonfigurasi untuk mesin lokal (`APP_ENV=local`, `APP_URL=http://localhost:8000`, `SESSION_ENCRYPT=false`, `SESSION_SECURE_COOKIE` belum diisi, `LOG_CHANNEL=stack`).
   - Wajib disesuaikan pada server produksi mengikuti [.env.example](file:///d:/laragon/www/sidatex/.env.example) (`APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://...`, `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`, `LOG_CHANNEL=daily`).
2. **Konfigurasi Reverse Proxy (`trustProxies`) & HTTPS/HSTS:**
   - [bootstrap/app.php](file:///d:/laragon/www/sidatex/bootstrap/app.php) belum mengatur `$middleware->trustProxies(...)`. Jika SIDATEX dijalankan di balik reverse proxy TLS (Nginx/Apache), `trustProxies` harus dikonfigurasi agar HTTPS detection (`SESSION_SECURE_COOKIE`), *rate-limiter* login (`$request->ip()`), dan *signed URL* berjalan benar, disertai header `Strict-Transport-Security` di web server.
3. **Backup Terbaru Sudah Diverifikasi (`2026-12-18`), Wajib Re-Backup Sesaat Sebelum Go-Live Server:**
   - Pada Phase 5 (`2026-12-18`), dump SQL terkini (`storage/backups/sidatex_backup_sidatex_20261218_111826.sql`, `37.276.004` bytes) beserta salinan & snapshot source code bersih di `D:\backups\sidatex_app\phase5_20261218_111826\` telah diambil dan lulus uji *restore* pada database sementara `sidatex_restore_verify_tmp`. Tetap jalankan [backup-sidatex-db.ps1](file:///d:/laragon/www/sidatex/scripts/backup-sidatex-db.ps1) sesaat sebelum jendela *deployment* produksi serta pastikan penyelarasan konfigurasi PHP INI (`upload_max_filesize >= 128M`, `post_max_size >= 128M`, `memory_limit >= 1024M`, `max_execution_time >= 300`, `date.timezone = Asia/Jakarta`) pada server tujuan (mengingat di laptop lokal terdapat perbedaan antara PHP CLI Herd `8.4.25` dan Laragon PHP `8.4.26`).
4. **Rotasi/Pembersihan Log Lokal Sebelum Tayang:**
   - `storage/logs/laravel.log` lokal berukuran `9.526.540` bytes (`~9,09 MB`) karena `LOG_CHANNEL=stack` (`single`). Disarankan mengarsipkan/merotasi log tersebut dan mengaktifkan `LOG_CHANNEL=daily` di produksi.
5. **Kesiapan Cache Konfigurasi Produksi:**
   - Cache produksi (`config:cache`, `route:cache`, `view:cache`) sengaja belum dibangunkan di lingkungan lokal karena skrip uji browser terisolasi membutuhkan kondisi non-cached. Di server produksi, jalankan setelah `.env` final ditetapkan.

---

## 2. Known Limitations (Keterbatasan Aktual Sistem & Data Saat Ini)

1. **Ketergantungan Jaringan Klien ke CDN & OpenStreetMap:**
   - Meskipun aset UI lokal sudah dibundel lewat Vite (`public/build/`) serta Chart.js dan Leaflet sudah dikunci versinya (*pinned*) dengan SRI SHA-384, visualisasi grafik dan peta pada Dashboard/Analisis tetap memuat **Chart.js** (`cdn.jsdelivr.net`), **Leaflet** (`unpkg.com`), dan **raster tiles peta** (`*.tile.openstreetmap.org`) dari internet. Pada jaringan intranet tertutup (*air-gapped*), grafik dan peta tidak akan terender tanpa paket lokal/*self-hosting*.
2. **Tiga Test Eksternal Excel Impor BRS Berstatus `Skipped`:**
   - Berkas resmi `referensi_bps/2. (Olah Data BRS) Impor LN Riau.xlsx` tidak tersedia di repositori. Pada Phase 7.1, `3` skenario real-file (`NeracaUploadServiceTest` dan `NeracaUploadUiIntegrationTest`) dikelompokkan dengan `@group external-bps-fixture` dan berstatus **`skipped`** bila berkas tidak ada (tanpa menghapus assertion aslinya), sementara fungsionalitas parser & UI Impor teruji lewat `3` test sintetis mandiri (`381 passed, 3 skipped, 0 failed` pada PHPUnit penuh).
3. **Data Mart Historis `brs_indicator_summaries` Belum Direkalkulasi Pasca-Phase 7.2:**
   - Sesuai larangan mutasi data mart operasional pada Phase 7–8, tabel `brs_indicator_summaries` di MySQL belum direkalkulasi ulang pasca-pembaruan `lookupCumulativeValue()` pada Phase 7.2. Audit *read-only* mengonfirmasi seluruh `87` baris `TOTAL` eksisting di `brs_indicator_summaries` sudah bernilai `growth_ctc = NULL` (`0` angka C-to-C parsial), sedangkan seluruh tampilan Dashboard/API/ekspor menghitung C-to-C secara *real-time* dari `monthly_trade_summaries`/transaksi mengikuti aturan ketat terbaru (`Y` dan `Y-1` wajib lengkap `1..N`).
4. **Alur `/neraca/upload` Hanya Pratinjau (Preview-Only):**
   - Halaman `/neraca/upload` (`NeracaController::uploadView`, `previewUpload`, `paginatedPreview`) dan `NeracaUploadService` dirancang untuk validasi streaming dan penelusuran baris berkas Excel `Olah Data BRS .xlsx` tanpa penyimpanan ke database. Pemasukan transaksi Neraca ke database operasional dilakukan melalui unggah berkas **DBF Neraca** di `/upload-data`.
5. **Kelengkapan Master Data Operasional & Periode Belum Penuh (`sidatex` MySQL):**
   - Di database operasional `sidatex`, baru `11` dari `40` baris `master_pelabuhan` yang memiliki `un_locode` resmi terisi (dari perbaikan terarah Distribusi Impor 1225), `master_negara.kode_2` belum disinkronkan penuh (`0/259` pada baseline operasional), dan periode `Distribusi Impor 2025-12` belum diunggah ulang setelah penghapusan batch sebelumnya (`21` vs `22` batch).
   - Sejumlah entri referensi eksternal (antara lain pelabuhan `IDBAH`/`IDJYP` yang belum memiliki nama/moda resmi, 10 kode wilayah luar Riau pada DBF referensi, serta perbedaan ejaan negara `116` dan `572`) masih ditahan sebagai *pending confirmation* pada [ExportMasterSnapshot.php](file:///d:/laragon/www/sidatex/app/Console/Commands/ExportMasterSnapshot.php) dan tidak ditebak oleh sistem.
6. **Cakupan Status Endpoint Sekunder (`RILIS` Only):**
   - Endpoint sekunder `/distribusi/metrics`, `/neraca/metrics`, dan `/analisis-perdagangan` (termasuk `/analisis-perdagangan/data`) secara eksplisit hanya mengagregasi batch berstatus `RILIS` (termasuk bagi Viewer Eksekutif), sedangkan Dashboard utama (`/dashboard` & `/dashboard/data`), Filtering (`/filtering-data`), dan Manajemen Data (`/manajemen-data`) menerapkan visibilitas penuh per peran (`RILIS + PRIVATE` bagi Super Admin dan Viewer Eksekutif).
7. **Belum Ada Antarmuka UI CRUD Akun Pengguna / Master Data / Ekspor dari Filtering:**
   - Pembuatan akun dan reset password Super Admin dilakukan via seeder/Artisan CLI (`sidatex:reset-super-admin-password`, `User::assignRole()`/`setActiveStatus()`), pengelolaan master via `sidatex:sync-master-data`, dan ekspor Excel/PDF dilakukan dari Dashboard, Manajemen Data, dan Detail Batch (halaman `/filtering-data` hanya menampilkan hasil query paginasi dan modal detail transaksi).
8. **Keterbatasan Pengujian Skala Besar:**
   - Belum dilaksanakan *load/stress test* konkurensi pengguna ataupun *penetration test* pada lapisan infrastruktur web server/OS target.

---

## 3. Deferred Improvements (Peningkatan Terjadwal / Opsional)

1. **Self-Hosting Aset Visualisasi:** Memaketkan Chart.js, Leaflet JS/CSS, dan layer peta lokal/GeoJSON ke `public/vendor/` apabila sistem akan dioperasikan pada jaringan tertutup tanpa internet.
2. **Pengetatan `style-src` CSP:** Memisahkan 13 blok `<style>` inline Blade ke stylesheet eksternal agar `'unsafe-inline'` pada direktif `style-src` (di luar kebutuhan gaya dinamis Leaflet) dapat dikurangi lebih lanjut.
3. **UI Khusus `UNCLASSIFIED` & Perapian Kosmetik Minor Mobile:** Menambahkan kartu/irisan UI terpisah untuk transaksi berstatus `UNCLASSIFIED` (saat ini `0` baris di operasional) serta penyempurnaan *wrapping* label sumbu Y grafik di layar sempit (catatan Phase 4.11/4.12).
4. **Sinkronisasi Penuh Master Data & Snapshot Produksi:** Menjalankan sinkronisasi penuh `un_locode`, `kode_2`, dan penentuan akhir kode negara/pelabuhan eksternal setelah mendapat persetujuan resmi tim BPS.
5. **Integrasi Penuh SSO BPS:** Kolom `sso_id`, `auth_provider`, dan `sso_synced_at` sudah tersedia pada tabel `users`, namun driver autentikasi saat ini baru mengaktifkan `authenticateLocal()` di `AuthService`.
6. **Pembersihan Tabel Legacy `transactions`:** Tabel `transactions` dipertahankan demi kompatibilitas historis; evaluasi pengarsipan/penghapusan permanen dapat dipertimbangkan di masa mendatang jika dipastikan tidak lagi dirujuk oleh audit apa pun.
