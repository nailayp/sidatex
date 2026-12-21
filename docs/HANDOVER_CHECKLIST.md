# Daftar Periksa Serah Terima Sistem (Handover Checklist) — SIDATEX

Dokumen ini digunakan saat serah terima proyek **SIDATEX BPS Provinsi Riau** kepada tim pengelola, administrator server, dan pengembang penerus.

---

## 1. Source Code & Lingkungan Pengembangan
- [ ] Seluruh kode sumber aplikasi Laravel 13 berada pada direktori resmi (`D:\laragon\www\sidatex` atau repositori target BPS).
- [ ] Peninjau teknis memeriksa perubahan kerja yang belum di-commit (`git status`) dan merencanakan *commit/tag* rilis terverifikasi bersama tim sebelum *deployment*.
- [ ] Dependensi PHP (`composer install --no-dev --optimize-autoloader` di target produksi) dan aset build frontend (`public/build/manifest.json`) terverifikasi tersedia.
- [ ] File sensitif (`.env`, `storage/backups/*.sql`, arsip eksternal backup) dipastikan **tidak** ikut ter-commit ke Git.

## 2. Konfigurasi & Keamanan Runtime
- [ ] Template [.env.example](file:///d:/laragon/www/sidatex/.env.example) tersedia dan dipahami perbedaannya dengan `.env` lokal saat ini.
- [ ] Pada server produksi: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://...`, `SESSION_ENCRYPT=true`, `SESSION_SECURE_COOKIE=true`, `LOG_CHANNEL=daily`, dan `BOOST_ENABLED=false` diterapkan.
- [ ] Reverse proxy HTTPS/TLS + header `HSTS` dan `$middleware->trustProxies(...)` di [bootstrap/app.php](file:///d:/laragon/www/sidatex/bootstrap/app.php) dikonfigurasi bila aplikasi berada di belakang proxy.
- [ ] `APP_KEY` dan kredensial database produksi disimpan aman secara terpisah (tidak dibagikan melalui dokumen/chat biasa).
- [ ] Izin tulis direktori runtime (`storage/` beserta subfoldernya dan `bootstrap/cache/`) diverifikasi sesuai user web server.

## 3. Database & Migrasi
- [ ] Database MySQL 8 `sidatex` (`28` tabel, `275` kolom, `36` FK, `107` indeks) dalam kondisi utuh dan konsisten (`36/36` migrasi berstatus `Ran`).
- [ ] Kamus struktur database lengkap telah diserahkan di [DATABASE_DICTIONARY.md](file:///d:/laragon/www/sidatex/docs/DATABASE_DICTIONARY.md).
- [ ] Larangan mutlak operasional dipahami tim: tidak menjalankan `migrate:fresh`, `db:wipe`, `TRUNCATE`, `DELETE` massal, atau `db:seed` terhadap database produksi.

## 4. Master Data Referensi BPS
- [ ] Struktur 7 tabel master (`master_provinsi`, `master_kabkota`, `master_pelabuhan`, `master_wilayah_bps`, `master_negara`, `master_hs`, `master_hs_mappings`) dipahami mekanisme sinkronisasinya melalui `php artisan sidatex:sync-master-data` dan `php artisan sidatex:export-master-snapshot`.
- [ ] Tim pengelola data memahami item master yang masih tertunda persetujuan BPS (`master_pelabuhan.un_locode` lanjutan, `master_negara.kode_2`, entri pending `IDBAH`/`IDJYP`, perbedaan ejaan `116`/`572`, dan unggah ulang `Distribusi Impor 2025-12`).

## 5. Role, Akun, & Hak Akses (RBAC)
- [ ] Pemisahan akses 3 peran (`Super Admin`, `Pegawai`, `Viewer Eksekutif`) diuji dan dipahami oleh administrator operasional.
- [ ] Prosedur aman reset password Super Admin (`php artisan sidatex:reset-super-admin-password --stdin`) dan penjadwalan serah terima penggantian password akun demo/awal disiapkan tanpa menuliskan password dalam laporan.
- [ ] Dokumen rujukan rute & kewenangan diserahkan di [API_AND_ROUTE_DOCUMENTATION.md](file:///d:/laragon/www/sidatex/docs/API_AND_ROUTE_DOCUMENTATION.md).

## 6. Backup, Restore, & Rollback
- [ ] Skrip backup atomik [scripts/backup-sidatex-db.ps1](file:///d:/laragon/www/sidatex/scripts/backup-sidatex-db.ps1) teruji dan jadwal eksekusinya ditetapkan.
- [ ] Cadangan SQL terbaru + `.env` + `storage/app/` (di luar root web) **wajib diambil sesaat sebelum go-live** dan diverifikasi *restore* ke database sementara.
- [ ] Panduan [SOP_BACKUP_RESTORE_DAN_MIGRATION.md](file:///d:/laragon/www/sidatex/docs/SOP_BACKUP_RESTORE_DAN_MIGRATION.md) dan prosedur *rollback* di [DEPLOYMENT_AND_MAINTENANCE.md](file:///d:/laragon/www/sidatex/docs/DEPLOYMENT_AND_MAINTENANCE.md) diserahkan kepada tim operasional.

## 7. Dokumentasi Pengguna & Teknis
- [ ] [USER_MANUAL.md](file:///d:/laragon/www/sidatex/docs/USER_MANUAL.md) — Panduan penggunaan untuk Super Admin, Pegawai, dan Viewer Eksekutif.
- [ ] [SYSTEM_DOCUMENTATION.md](file:///d:/laragon/www/sidatex/docs/SYSTEM_DOCUMENTATION.md) — Arsitektur, alur upload/validasi/agregasi, keamanan, dan CSP.
- [ ] [DATABASE_DICTIONARY.md](file:///d:/laragon/www/sidatex/docs/DATABASE_DICTIONARY.md) — Skema lengkap seluruh 28 tabel.
- [ ] [API_AND_ROUTE_DOCUMENTATION.md](file:///d:/laragon/www/sidatex/docs/API_AND_ROUTE_DOCUMENTATION.md) — Daftar 46 rute, middleware, role, dan respons.
- [ ] [KNOWN_LIMITATIONS.md](file:///d:/laragon/www/sidatex/docs/KNOWN_LIMITATIONS.md) — Prasyarat deployment, keterbatasan aktual, dan rencana lanjutan.
- [ ] [RELEASE_NOTES.md](file:///d:/laragon/www/sidatex/docs/RELEASE_NOTES.md) — Rangkuman perubahan Phase 1 s.d. pembaruan lanjutan.
- [ ] [MATERI_PAPARAN_SIDATEX.md](file:///d:/laragon/www/sidatex/docs/MATERI_PAPARAN_SIDATEX.md) — Kerangka dan naskah paparan proyek (KP/SemKP).
- [ ] [DEPLOYMENT_AND_MAINTENANCE.md](file:///d:/laragon/www/sidatex/docs/DEPLOYMENT_AND_MAINTENANCE.md) — Panduan deployment, pemeliharaan rutin, dan rollback.

## 8. Pengujian & Kesiapan Rilis
- [ ] Hasil verifikasi lengkap hingga Phase 8 (PHPUnit full suite `381 passed, 3 skipped`, uji *restore* `sidatex_restore_verify_tmp`, serta live Chromium QA 3 role dengan `0` error/pelanggaran CSP) telah ditinjau pada:
  - [PHASE_7_TESTING_AND_REGRESSION_REPORT.md](file:///d:/laragon/www/sidatex/docs/PHASE_7_TESTING_AND_REGRESSION_REPORT.md)
  - [PHASE_7_1_FINDINGS_RESOLUTION_REPORT.md](file:///d:/laragon/www/sidatex/docs/PHASE_7_1_FINDINGS_RESOLUTION_REPORT.md)
  - [PHASE_7_2_C_TO_C_RULE_REPORT.md](file:///d:/laragon/www/sidatex/docs/PHASE_7_2_C_TO_C_RULE_REPORT.md)
  - [PHASE_8_FINAL_READINESS_REPORT.md](file:///d:/laragon/www/sidatex/docs/PHASE_8_FINAL_READINESS_REPORT.md)
- [ ] Lingkungan server browser terisolasi (`scripts/start-browser-test-server.ps1`) dipahami oleh pengembang penerus agar QA UI tidak pernah menyentuh database operasional.

## 9. Kontak & Tanggung Jawab Penyerahan *(Isi Saat Serah Terima Resmi)*

| Peran Tanggung Jawab | Nama / Jabatan *(Placeholder)* | Unit / Bagian *(Placeholder)* | Kontak Resmi *(Placeholder)* | Paraf / Tanggal *(Placeholder)* |
|---|---|---|---|---|
| **Penanggung Jawab Produk / Data BPS** | `[Nama Penanggung Jawab Data]` | `[Fungsi Statistik Distribusi / Neraca BPS Riau]` | `[Email / Ekstensi Resmi]` | `[Tanggal]` |
| **Administrator Sistem & Database** | `[Nama Administrator Infrastruktur]` | `[Tim TI / Infrastruktur BPS Riau]` | `[Email / Ekstensi Resmi]` | `[Tanggal]` |
| **Operator Super Admin SIDATEX** | `[Nama Operator Utama]` | `[Tim Pengolah Data Ekspor-Impor]` | `[Email / Ekstensi Resmi]` | `[Tanggal]` |
| **Pengembang Penyerah (*Handover*)** | `[Nama Pengembang]` | `[Tim Pengembang SIDATEX]` | `[Email / Repositori]` | `[Tanggal]` |
