# Dokumentasi Teknis Sistem (System Documentation) — SIDATEX

**Sistem:** SIDATEX — Sistem Informasi Data Ekspor–Impor BPS Provinsi Riau
**Versi Arsitektur Teraudit:** Release Candidate + Pembaruan Lanjutan (Pasca-Phase 1–5)

Dokumen ini menjelaskan arsitektur perangkat lunak, struktur direktori, alur pemrosesan data statistik dari berkas sumber hingga visualisasi, kontrol keamanan, serta prosedur pemeliharaan untuk pengembang dan administrator sistem.

---

## 1. Tujuan SIDATEX

SIDATEX dibangun untuk mengotomatisasi dan menjaga akurasi seluruh siklus pengelolaan data statistik perdagangan luar negeri BPS Provinsi Riau:
1. Penerimaan dan validasi ketat berkas sumber resmi (**DBF** dan **Excel `.xlsx`**).
2. Pemetaan terhadap master referensi resmi BPS (HS 8-digit, negara, pelabuhan/UN-LOCODE, provinsi, kabupaten/kota, dan wilayah BPS).
3. Isolasi metodologi antara data **Distribusi** (`distribusi_transactions`) dan **Neraca** (`neraca_transactions`).
4. Agregasi presisi tinggi (`DECIMAL(20,6)` + `BCMath`) menjadi data mart dua tingkat dan ringkasan wilayah asal.
5. Kontrol visibilitas publikasi (`PRIVATE` vs `RILIS`), penelusuran transaksi, ekspor Excel/PDF, audit log, dan tata kelola *Trash*.

---

## 2. Teknologi & Gambaran Arsitektur

| Lapisan | Teknologi / Implementasi Aktual |
|---|---|
| **Backend & Framework** | PHP `^8.3` (teruji `8.4.25`), **Laravel 13** (`laravel/framework ^13.17`, teruji `13.35.0`), Zona waktu `Asia/Jakarta` |
| **Database** | **MySQL 8** (`8.0.30`, InnoDB, `utf8mb4`); pengujian terisolasi memakai **SQLite** (`:memory:` & file sementara) |
| **Parsing & Ekspor** | `phpoffice/phpspreadsheet ^5.10`, streaming OOXML `ZipArchive` + `XMLReader` + `SimpleXMLElement` (`LIBXML_NONET`), parser DBF dBase III kustom (`DbfReaderService`), PDF via `barryvdh/laravel-dompdf` |
| **Frontend & Build** | Blade templates, Tailwind CSS v4 (`@tailwindcss/vite`), Vite v8 (`public/build/manifest.json`), JavaScript terikat *CSP nonce* |
| **Visualisasi CDN (Pinned + SRI)** | `Chart.js` (`4.6.3` di Dashboard/Neraca, `4.4.1` di Analisis Perdagangan), `Leaflet` (`1.9.4`) + raster tiles `OpenStreetMap` |
| **Pengujian** | PHPUnit `^12.5.12` |

### Arsitektur Lapisan Kode
- **Routing (`routes/web.php`):** Seluruh akses bisnis berada di bawah middleware `auth`, dengan rute administratif dikunci lebih lanjut di grup `superadmin` (`EnsureSuperAdmin`).
- **Controllers (`app/Http/Controllers/`):** Menangani validasi permintaan HTTP, otorisasi peran, manajemen file staging/ekspor, serta orkestrasi service tanpa menumpuk logika kalkulasi mentah.
- **Services (`app/Services/`):** Menampung mesin pembacaan DBF/Excel, pembangkit template & panduan kolom upload (`UploadTemplateService`), validasi dan resolusi master (`MasterLookupService`), klasifikasi Migas tunggal (`HsMigasClassifier`), kalkulasi BRS (`BrsDataProcessingService`, `StatisticsCalculationService`, `DistributionStatisticsService`), agregasi data mart (`BrsAggregationService`), dan pembentuk file ekspor (`DashboardExcelExportService`, `DashboardPdfExportService`, `FastExcelExporter`, `ManajemenDataExcelService`).
- **Support & Middleware:** `SecurityHeaders` (CSP nonce + security headers), `EnsureSuperAdmin`, `SafeExceptionMessage`, `ExportFilename`, `ExportTempDirectory`.

---

## 3. Struktur Direktori Utama

- `app/Console/Commands/` — Perintah Artisan pemeliharaan (`sidatex:export-master-snapshot`, `sidatex:sync-master-data`, `trade:backfill-aggregates`, `sidatex:backfill-neraca-kabkota`, `sidatex:reset-super-admin-password`, `app:sync-master-negara`).
- `app/Enums/` — Enum status resmi `BatchStatus` (`PRIVATE`, `RILIS`).
- `app/Http/Controllers/` — Controller web, AJAX, pratinjau, upload, dan ekspor (`Auth/LoginController`, `DashboardController`, `UploadController`, `ExcelPreviewController`, `NeracaController`, `DistributionController`, `FilteringController`, `AnalisisController`, `CommentController`, `ActivityLogController`).
- `app/Http/Middleware/` — `EnsureSuperAdmin.php`, `SecurityHeaders.php`.
- `app/Models/` — Model Eloquent (`User`, `Role`, `DataBatch`, `DistribusiTransaction`, `NeracaTransaction`, `MonthlyTradeSummary`, `BrsIndicatorSummary`, `MasterHs`, `MasterHsMapping`, `MasterNegara`, `MasterProvinsi`, `MasterKabkota`, `MasterPelabuhan`, `MasterWilayahBps`, `Comment`, `ActivityLog`, `Trash`, `Transaction` legacy).
- `app/Services/` — Layanan pemrosesan data, validasi, agregasi, klasifikasi Migas, dan ekspor; subfolder `Parsers/` berisi 4 parser DBF (`ExportDistributionDbfParser`, `ImportDistributionDbfParser`, `ExportNeracaDbfParser`, `ImportNeracaDbfParser`).
- `app/Support/` — Pembantu `SafeExceptionMessage`, `ExportFilename`, `ExportTempDirectory`.
- `bootstrap/app.php` — Registrasi rute, middleware `SecurityHeaders` dan alias `superadmin`, serta penanganan `PostTooLargeException` (`413`).
- `config/` — Konfigurasi Laravel dan `config/boost.php` (memaksa Laravel Boost mati secara default dan non-`local`).
- `database/migrations/` — 36 berkas migrasi pembentuk 28 tabel aktual.
- `database/seeders/` — Seeder dan data referensi JSON/SQLite pengujian (`database/seeders/data/testing_master.sqlite`).
- `docs/` — Dokumentasi teknis, SOP backup/restore/migration, panduan deployment, dan panduan pengguna.
- `resources/views/` & `resources/css/` — Antarmuka Blade (`dashboard.blade.php`, `upload-data.blade.php`, `manajemen-data.blade.php`, `auth/login.blade.php`, `layouts/app.blade.php`, serta `pages/*`).
- `scripts/` — Skrip operasional & isolasi uji (`backup-sidatex-db.ps1`, `start-browser-test-server.ps1`, `browser-test-bootstrap.php`, `browser-test-router.php`, `reset-super-admin-password.ps1`).
- `storage/app/private/` — Penyimpanan arsip batch unggahan (`uploads/excel/`, `uploads/dbf/`) dan berkas staging preview sementara (`temp_staging/`, `temp_neraca_preview/`).
- `tests/` — Suite PHPUnit (`Unit/` dan `Feature/`).

---

## 4. Alur Pemrosesan Upload, Validasi, Penyimpanan, dan Release

### A. Alur Upload DBF (Distribusi & Neraca) melalui `/upload-data`
1. **Deteksi Format:** `ExcelPreviewController::preview()` dan `UploadController::store()` memeriksa ekstensi `.dbf` atau *magic byte* header dBase III (`0x03`, `0x83`, `0x8B`) bila ekstensi hilang (khusus non-Excel).
2. **Preview (`POST /upload-data/preview`):** `BrsDataProcessingService::generatePreview()` memanggil `DbfUploadValidationService::resolveParser($sourceType, $transactionType)` untuk memilih salah satu dari 4 parser spesifik. Setiap parser menjalankan `DbfReaderService::assertValidDbf()` (`file_exists` diperiksa sebelum `isDbf`), mengekstrak metadata periode, serta memvalidasi tiap baris terhadap indeks `MasterLookupService` (`HS`, `Negara`, `Pelabuhan` berbasis **UN/LOCODE** tanpa *fallback* Pekanbaru/kode palsu, serta wilayah).
3. **Staging Preview Aman:** Jika `baris_invalid === 0` dan `baris_valid > 0`, berkas disalin sementara ke disk `local` (`storage/app/private/temp_staging/preview_<uuid>.dbf`, TTL 2 jam) dengan `preview_token` disimpan di sesi pengguna. Jika ada baris `ERROR`, `status_validasi = "ERROR"` dan `preview_token = null`.
4. **Penyimpanan Batch (`POST /upload-data/process`):**
   - Menerima unggahan langsung atau `preview_token` yang terverifikasi milik user & parameter yang sama.
   - `BrsDataProcessingService::storeBatchAndTransactions()` dan `ExcelDistribusiWorkbookService::findConflictingBatchForPeriods()` memverifikasi keunikan periode `(tipe_sumber, LOWER(jenis_data), tahun, bulan)` (termasuk batch multi-periode pada tabel transaksi `distribusi_transactions` & `neraca_transactions`, atomik di dalam `DB::beginTransaction()`) dan menolak duplikasi dengan `\DomainException` (**HTTP 409 Conflict**).
    - Pada halaman `/upload-data`, `UploadTemplateService` menyediakan panduan struktur kolom dan pengunduhan template `.xlsx` terverifikasi untuk 4 skema DBF resmi (`GET /upload-data/template/{schema}`), dan UI menonaktifkan tombol Simpan saat `duplikasi_batch.exists = true`.
   - Dalam transaksi database, mencatat header `data_batches` (status default **`PRIVATE`**, kecuali Super Admin memilih `RILIS`), menyisipkan baris ke `distribusi_transactions` atau `neraca_transactions`, membangun data mart lewat `BrsAggregationService::aggregateBatch()`, dan mencatat `activity_logs`.
   - Frontend juga dapat memanggil `GET /upload-data/check-batch-status` apabila koneksi terputus di tengah penyimpanan untuk mencegah pengiriman ganda.

### B. Alur Upload Excel Distribusi melalui `/upload-data`
1. **Isolasi Metodologi & Format:** Endpoint `/upload-data/preview` dan `/upload-data/process` hanya menerima `.xlsx` untuk `sumber_data_final = distribusi`. Berkas `.xls` lama ditolak (**HTTP 422**), dan unggahan Excel dengan sumber `neraca` ditolak (**HTTP 422**) dan diarahkan ke `/neraca/upload`.
2. **Streaming & Keamanan OOXML (`ExcelDistribusiWorkbookService`):**
   - Validasi magic byte `PK\x03\x04`, batas ZIP (`MAX_WORKSHEETS = 50`, `MAX_ZIP_ENTRIES = 1000`, `MAX_ENTRY_BYTES = 256 MB`, `MAX_UNCOMPRESSED_BYTES = 512 MB`), blokir `TargetMode="External"` dan path traversal `..`, serta parsing XML aman dengan `LIBXML_NONET` (menolak `<!DOCTYPE`/`<!ENTITY`).
   - Memilih hanya worksheet target sesuai `jenis_transaksi` (`Ekspor` / `Impor`) lalu membaca baris secara streaming via `XMLReader::open('zip://...')` di dalam blok `try/finally`. Baris kosong ber-formatting dilewati sejak awal.
3. **Validasi Konsisten Preview & Simpan:**
   - Memvalidasi header wajib (`findMissingExcelColumns()`) serta menolak duplikasi header lintas-alias (seperti `BULAN` dan `MTH` bersamaan, sambil mempertahankan pengecualian resmi pasangan BPS `KODE_NGR` + `NEGARA`).
   - **Resolusi `PROVPOD` vs `PROVORIG` (`MasterLookupService::resolveExcelRegion()`):** `provinsi_id` ditentukan dari provinsi pelabuhan muat/pelaporan (`PROVPOD`, bukan `PROVORIG`), sedangkan `PROVORIG` divalidasi sebagai kode 4 digit wilayah asal komoditas (wajib pada Ekspor, opsional namun tetap divalidasi bila diisi pada Impor; `1400` diperlakukan sebagai agregat Riau dengan `kabkota_id = NULL`; `14xx` dicocokkan ke `master_kabkota` termasuk ekuivalensi Dumai `1472`/`1473`; kode luar Riau wajib terverifikasi di `master_wilayah_bps` dengan `kabkota_id = NULL`).
   - Pelabuhan tidak terdaftar (`not_found`) atau `ambiguous` ditolak (bukan diisi `pelabuhan_id = NULL`).
4. **Penyimpanan:** `ExcelTransactionParser::parseAndInsert()` memakai `parseAndValidateRow(..., $strictThrowAll = true)` yang sama persis dengan preview, melakukan *chunk insert* per 1.000 baris ke `distribusi_transactions`, mengecek konflik periode multi-periode via `findConflictingBatchForPeriods()`, memicu `BrsAggregationService::aggregateBatch()`, dan mencatat `activity_logs`. Kegagalan validasi memicu `DB::rollBack()` penuh, penghapusan file arsip, dan respons **HTTP 422**.

### C. Alur Upload & Preview Excel BRS Neraca (`/neraca/upload`)
1. Dikhususkan bagi Super Admin untuk memvalidasi berkas resmi BPS `Olah Data BRS` `.xlsx` (maks. 100 MB, sheet `RawDataEkspor` atau `RawDataImpor`).
2. `NeracaController::previewUpload()` menyimpan salinan sementara ke `storage/app/private/temp_neraca_preview/` (TTL 2 jam) dan menjalankan `NeracaUploadService::generatePreview()` secara streaming `XMLReader` dalam blok `try/finally`.
3. Halaman `/neraca/upload/rows` menyediakan penelusuran baris *paginated*. **Catatan desain aktual:** modul `/neraca/upload` berhenti pada tahap pratinjau/profil dimensi (tidak menulis batch atau baris transaksi ke database); pemasukan transaksi Neraca ke database dilakukan lewat DBF di `/upload-data`.

### D. Pengelolaan Batch, Penguncian `RILIS`, Release, dan Trash (`UploadController`)
- **Edit Metadata (`POST /manajemen-data/{batchId}/update`):** Terkunci (**HTTP 422**) untuk batch berstatus `RILIS` maupun batch di `trash`. Pada batch `PRIVATE`, hanya `nama_file` dan `jenis_data` yang dapat diperbarui; bila `jenis_data` berubah, transaksi dan data mart batch tersebut disinkronkan ulang dalam transaksi DB (status tetap `PRIVATE`).
- **Rilis / Tarik Rilis (`POST /manajemen-data/{batchId}/toggle-release`):** Memanggil `BrsAggregationService::updateBatchVisibility()` secara transaksional. Menarik batch `RILIS` ke `PRIVATE` wajib menyertakan `alasan_penarikan` (10–500 karakter) dan tercatat ke `activity_logs`.
- **Trash & Hapus Permanen:**
  - `destroy()` / `bulkDestroy()` memasukkan entri ke tabel `trash` (`restored_at = NULL`, status di luar visibilitas aktif) dan mencatat log.
  - `restore()` / `bulkRestore()` menandai `restored_at`, `restored_by`, dan mengembalikan visibilitas batch.
  - `forceDelete()` / `bulkForceDelete()` mewajibkan `alasan_hapus` (10–500 karakter) dan `konfirmasi_hapus === 'HAPUS PERMANEN'`, menghapus agregasi mart, entri `trash`, dan `data_batches` (cascading FK) serta mencatat log permanen per batch sebelum menghapus file fisik.

---

## 5. Data Mart, Klasifikasi Migas, dan Agregasi BRS

1. **Single Source of Truth Migas/Non-Migas (`App\Services\HsMigasClassifier`):**
   - `master_hs.oilgrp_code = 1` dan `COALESCE(is_placeholder, 0) = 0` → **`MIGAS`**.
   - `master_hs.oilgrp_code = 0` dan `COALESCE(is_placeholder, 0) = 0` → **`NON_MIGAS`**.
   - `oilgrp_code IS NULL`, `is_placeholder = 1` (placeholder 6-digit `XXXX0000`), atau transaksi `hs_id IS NULL` (*unmapped*) → **`UNCLASSIFIED`**. Tidak menggunakan tebakan `hs2 = '27'` atau `sektor LIKE '%Gas%'`, sehingga komoditas pertambangan/kimia Bab 27 Non-Migas tetap berada pada sektor dan kelompok resminya.
2. **Arsitektur Mart (`BrsAggregationService`):**
   - **Tier 1 (`monthly_trade_summaries`):** Cube 8 dimensi unik (`tipe_sumber`, `hs_id`, `negara_id`, `provinsi_id`, `pelabuhan_key`, `jenis_transaksi`, `bulan`, `tahun`) dengan presisi `DECIMAL(20,6)`. Baris historis ter-migrasi (`batch_id IS NULL AND pelabuhan_key = 0`) dilindungi agar tidak tertimpa.
   - **Tier 2 (`brs_indicator_summaries`):** Ringkasan KPI siap publikasi per batch & periode (`SEKTOR`, `MIGAS_NONMIGAS`, `BEC`, pertumbuhan MoM/YoY/C-to-C, share %).
   - **Origin Mart (`monthly_origin_trade_summaries`):** Agregasi bulanan khusus batch **Distribusi `RILIS`** berdasarkan `provorig` (kode asal 4 digit), `hs2`, `sektor`, dan `is_migas`.
3. **Pertumbuhan & Neraca:**
   - Indikator **QoQ** menerapkan kebijakan wajib kelengkapan 3 bulan penuh pada triwulan berjalan dan triwulan pembanding sebelumnya (mengembalikan `null` jika belum lengkap); indikator **C-to-C** mewajibkan kelengkapan penuh bulan `1..N` pada **kedua tahun (`Y` dan `Y-1`)** di seluruh modul (`StatisticsCalculationService`, `DashboardController::computeCumulativeCtoc()`, `DistributionStatisticsService`, `ExcelPreviewController`, serta `BrsAggregationService::lookupCumulativeValue()`), mengembalikan `null` beserta keterangan `"Tidak dapat dihitung karena data periode pembanding belum lengkap."` bila pembanding `Y-1` kurang. `StatisticsCalculationService::getAllScopesPeriodSummary()` memantau kelengkapan bulan (`1–12`) dan triwulan (`Tw-I`–`Tw-IV`) secara terpisah untuk 4 cakupan (`distribusi_ekspor`, `distribusi_impor`, `neraca_ekspor`, `neraca_impor`).
   - **Perlindungan Nilai Hilang (`null`) vs Nol Riil (`0.0`) & Alasan Pertumbuhan:** Bulan atau triwulan tanpa batch aktif diwakili sebagai `null` (ditampilkan `'—'` pada tabel/KPI serta celah garis dengan `spanGaps: false` pada Chart.js dan pemutusan segmen SVG pada PDF), dibedakan dari angka `0.0` yang berasal dari perhitungan transaksi riil. Kartu KPI (termasuk tooltip `title`), tabel pertumbuhan, ekspor Excel (`growth_mom` baris `A5`), dan ekspor PDF (`pertumbuhan_mom` subjudul) menyertakan alasan saat `MoM`/`QoQ`/`YoY`/`C-to-C` bernilai `null`, serta peringatan mode `Semua Tahun`.
   - **Neraca Perdagangan** (`DashboardController` dan `NeracaController`) hanya menghitung nilai Surplus/Defisit apabila kedua sisi Ekspor dan Impor tersedia pada cakupan yang sama.

---

## 6. Dashboard, Analisis, Peran, dan Audit Trail

- **Dashboard Terpadu (`/dashboard`) & Manajemen Data (`/manajemen-data`):** Empat tab (*Overview Global & Tren*, *Time Series Komoditas*, *Detail & Pemetaan Daerah*, *Neraca Perdagangan*) mengambil sumber data terpusat dari `DashboardController::compileDashboardPayload()`, memastikan angka kartu KPI, grafik Chart.js, peta Leaflet, tabel, **Ekspor Excel** (`DashboardExcelExportService`), dan **Ekspor PDF** (`DashboardPdfExportService`) konsisten terhadap filter aktif dan visibilitas peran pengguna. Halaman `/manajemen-data` dan ekspor daftar batch menampilkan kolom **Periode Data (`YYYY-MM`)** langsung dari basis data dengan pengurutan dan penyaringan kronologis periode.
- **Role & Otorisasi Terpusat:** Konstanta `Role` (`SUPER_ADMIN = 1`, `PEGAWAI = 2`, `VIEWER_EKSEKUTIF = 3`), metode `User` (`isSuperAdmin()`, `isViewerEksekutif()`, `isPegawai()`, `canViewPrivateData()`, `canManageComments()`, `canManageData()`), `Gate` di `AppServiceProvider`, serta middleware `EnsureSuperAdmin`.
- **Activity Logs (`/activity-logs`):** Mencatat login, logout, rate-limit login, unggahan, perubahan metadata, rilis/tarik rilis, hapus/pulihkan/hapus permanen, komentar, dan seluruh aksi ekspor. Hanya dapat dibuka **Super Admin** (Pegawai menerima HTTP `403`; Viewer Eksekutif menerima redirect `302` pada permintaan HTML dan `403` JSON pada permintaan AJAX/JSON).

---

## 7. Keamanan, CSP Nonce, dan Backup/Restore

- **Rate Limiting Autentikasi:** `LoginController` membatasi maksimal **5 percobaan gagal per 60 detik** per `sha1(lowercase(username) | ip)` (HTTP `429` + `Retry-After`), pesan error generik, dan reset counter saat sukses.
- **Security Headers & Strict CSP (`SecurityHeaders`):** Menyematkan `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, dan membangkitkan *cryptographic nonce* 128-bit per respons untuk `script-src 'self' 'nonce-...' 'strict-dynamic' https://cdn.jsdelivr.net https://unpkg.com 'report-sample'` tanpa `'unsafe-inline'` maupun `'unsafe-eval'`.
- **Subresource Integrity (SRI):** Skrip dan stylesheet CDN (`Chart.js` `4.6.3`/`4.4.1`, `Leaflet` `1.9.4`) dipin versinya dan dilindungi atribut `integrity="sha384-..."`, `crossorigin="anonymous"`, dan `referrerpolicy="no-referrer"`.
- **Perlindungan Data & Exception:** `SafeExceptionMessage` menyaring pesan `SQLSTATE`/`PDOException`/path server dari respons pengguna; `escapeHtml()` diterapkan pada render DOM dinamis; `laravel/boost` dinonaktifkan default lewat `config/boost.php` dan dipaksa mati di lingkungan non-`local` lewat `AppServiceProvider`.
- **Backup & Restore:** Prosedur lengkap pencadangan MySQL aman (`--result-file` ke `.tmp`, validasi exit code & `-- Dump completed on`), cadangan `.env` dan `storage/app/`, serta uji *restore* terisolasi tersedia di [SOP_BACKUP_RESTORE_DAN_MIGRATION.md](file:///d:/laragon/www/sidatex/docs/SOP_BACKUP_RESTORE_DAN_MIGRATION.md), [DEPLOYMENT_AND_MAINTENANCE.md](file:///d:/laragon/www/sidatex/docs/DEPLOYMENT_AND_MAINTENANCE.md), dan [scripts/backup-sidatex-db.ps1](file:///d:/laragon/www/sidatex/scripts/backup-sidatex-db.ps1).

---

## 8. Diagram Arsitektur, ERD Inti, dan Alur Proses Data

Untuk referensi cepat pengembang baru (melengkapi berkas `.drawio` di `documentation/diagrams/`), diagram di bawah merangkum relasi entitas inti dan alur pengolahan data SIDATEX secara aktual.

### A. Entity Relationship Diagram (Entitas Inti)

```mermaid
erDiagram
    roles ||--o{ users : "memiliki"
    users ||--o{ data_batches : "mengunggah / merilis"
    users ||--o{ activity_logs : "mencatat"
    users ||--o{ comments : "menulis"
    users ||--o{ trash : "menghapus / memulihkan"

    master_provinsi ||--o{ master_kabkota : "menaungi"
    master_kabkota ||--o{ master_pelabuhan : "lokasi"
    master_hs ||--o{ master_hs_mappings : "dipetakan_ke"

    data_batches ||--o{ distribusi_transactions : "memuat"
    data_batches ||--o{ neraca_transactions : "memuat"
    data_batches ||--o{ monthly_trade_summaries : "diagregasi_ke"
    data_batches ||--o{ brs_indicator_summaries : "menghasilkan"
    data_batches ||--o{ monthly_origin_trade_summaries : "asal_wilayah"
    data_batches ||--o{ comments : "dikomentari"
    data_batches ||--o| trash : "arsip_hapus"

    master_hs ||--o{ distribusi_transactions : "klasifikasi_hs"
    master_negara ||--o{ distribusi_transactions : "negara_mitra"
    master_provinsi ||--o{ distribusi_transactions : "provinsi_pod"
    master_kabkota ||--o{ distribusi_transactions : "kabkota_asal"
    master_pelabuhan ||--o{ distribusi_transactions : "pelabuhan"
```

> [!NOTE]
> Skema lengkap 28 tabel, 275 kolom, 36 foreign key, dan 107 indeks tercantum di [DATABASE_DICTIONARY.md](file:///d:/laragon/www/sidatex/docs/DATABASE_DICTIONARY.md).

### B. Alur End-to-End Pengolahan Data

```mermaid
flowchart TD
    A["Pilih Sumber & Jenis Data (DBF / Excel .xlsx)"] --> B["Pratinjau & Validasi (Struktur, Master HS/UN-LOCODE/Negara/Wilayah, Cek Duplikasi Periode)"]
    B -->|"Ada Baris ERROR / Duplikat"| C["Tampilkan Baris Gagal & Blokir Simpan (HTTP 422 / 409)"]
    B -->|"100% VALID & Token Staging"| D["Simpan Batch Atomik (DB::transaction)"]
    D --> E["Tabel Transaksi (distribusi_transactions / neraca_transactions)"]
    E --> F["Two-Tier Data Mart (monthly_trade_summaries, brs_indicator_summaries, monthly_origin_trade_summaries)"]
    F --> G{"Status Publikasi"}
    G -->|"PRIVATE"| H["Terlihat oleh Super Admin & Viewer Eksekutif + Komentar Telaah"]
    G -->|"RILIS"| I["Terlihat oleh Semua Role (Dashboard 4 Tab, Filtering, Ekspor Excel/PDF)"]
```
