# Panduan Handover Backend–Frontend SIDATEX

Dokumen ini merupakan referensi resmi serah terima untuk tim pengembang frontend SIDATEX (Sistem Informasi Data Ekspor-Impor BPS Provinsi Riau). Seluruh endpoint, struktur parameter, kebijakan RBAC, dan aturan statistik di bawah ini mengacu langsung pada implementasi backend terkini berbasis **PHP 8.3+**, **Laravel 13.x**, **PHPUnit 12.x**, **Vite 8.x**, dan **Tailwind CSS 4.x**.

---

## 0. Struktur Folder Proyek SIDATEX

| Folder | Tanggung Jawab |
| :--- | :--- |
| `app/` | Kode inti backend Laravel (Console Commands, Middleware, Providers). |
| `app/Http/Controllers/` | Pengendali endpoint HTTP & API JSON (`DashboardController`, `FilteringController`, `UploadController`, `ExcelPreviewController`, `NeracaController`, `AnalisisController`, `ActivityLogController`, `CommentController`, `Auth/LoginController`). |
| `app/Models/` | Model Eloquent untuk tabel batch, transaksi Distribusi/Neraca, data mart, komentar, log, dan pengguna. |
| `app/Services/` | Logika bisnis inti: parser DBF (`DbfReaderService` & `Parsers/`), validasi BRS, agregasi mart, kalkulasi pertumbuhan (`StatisticsCalculationService`), dan generator ekspor PDF/Excel/PPT. |
| `app/Enums/` | Enum PHP terpusat, termasuk `BatchStatus` (`PRIVATE` dan `RILIS`). |
| `app/Support/` | Utilitas ekspor (`ExportFilename`, `ExportTempDirectory`). |
| `config/` | Konfigurasi Laravel, `dompdf.php`, dan `sidatex_regions.php`. |
| `database/migrations/` | Riwayat migrasi skema MySQL/SQLite (33 migrasi aktif). |
| `database/seeders/` | Seeder role, user awal, dan referensi master BPS. |
| `resources/css/` | CSS utama & konfigurasi token Tailwind CSS 4 (`resources/css/app.css`). |
| `resources/js/` | JavaScript antarmuka global (`resources/js/app.js`). |
| `resources/views/` | Seluruh halaman & komponen Blade UI (`layouts/app.blade.php`, `auth/login.blade.php`, `dashboard.blade.php`, `manajemen-data.blade.php`, `upload-data.blade.php`, `pages/*`, `reports/*`). |
| `routes/` | Pendaftaran seluruh route web & middleware (`routes/web.php`). |
| `tests/` | Pengujian otomatis PHPUnit 12 berbasis SQLite `:memory:`. |
| `docs/` | Dokumentasi teknis (`FRONTEND_BACKEND_HANDOVER.md`) dan Manual Book final (`docs/manual-book/`). |

---

## 0A. Area yang Aman Dimodifikasi Tim Frontend

Tim pengembang frontend **bebas bekerja dan menyempurnakan**:
- **Styling & Responsive Layout:** Warna, tipografi, spacing, grid, breakpoint mobile/tablet/desktop, serta konsistensi desain visual.
- **Komponen Visual & Tampilan Dashboard:** Tata letak kartu KPI, panel grafik Chart.js 4, peta Leaflet.js, indikator tren, dan tampilan 4 tab Dashboard.
- **Tabel, Modal, Tab, & Navigasi:** Tampilan tabel tabulasi, modal detail transaksi/komentar (`<dialog>`), tab switcher UI, serta tata letak sidebar/topbar.
- **Interaksi UI:** Animasi transisi, loading state, pagination control tampilan, dan notifikasi toast `SidatexUI`.
- **Tampilan Halaman Login:** Styling visual dan responsivitas halaman masuk (`resources/views/auth/login.blade.php`).

**Area Utama Kerja Frontend:**
- `resources/css/app.css`
- `resources/js/app.js`
- `resources/views/`

> [!CAUTION]
> **Peringatan Kontrak Backend (Dilarang Diubah Tanpa Koordinasi Backend):**
> 1. **ID elemen HTML yang digunakan JavaScript** (terutama pada form upload stepper, grafik Chart.js, peta Leaflet, filter bar Dashboard/Filtering, serta modal detail/komentar).
> 2. **Nama input dan parameter form/query** (seperti `excel_file_final`, `jenis_data_final`, `sumber_data_final`, `status_final`, `preview_token`, `tipe_sumber`, `periode_mode`, `sort_by`, `sort_dir`).
> 3. **CSRF Token** (`<meta name="csrf-token">` dan `@csrf` pada form/header `X-CSRF-TOKEN`).
> 4. **Route dan middleware** di `routes/web.php` (`auth`, `superadmin`, `guest`).
> 5. **Format response JSON** yang dikonsumsi frontend maupun dites oleh PHPUnit.
> 6. **Aturan RBAC** (jangan mengandalkan penyembunyian tombol saja atau mengubah kebijakan role 1/2/3).
> 7. **Switcher Distribusi dan Neraca** (pemisahan metodologi tidak boleh dihapus atau digabung).
> 8. **Logika kalkulasi dan pemrosesan data** (FOB/CIF/Netto, pertumbuhan MoM/QoQ/YoY/C-to-C, pembulatan `DECIMAL(20,6)`, penanganan `unmapped`).

---

## 1. Struktur Halaman & Blade Views

Seluruh antarmuka memakai Vite entry points [`resources/css/app.css`](../resources/css/app.css) dan [`resources/js/app.js`](../resources/js/app.js) dengan layout utama [`resources/views/layouts/app.blade.php`](../resources/views/layouts/app.blade.php).

| Modul / Halaman | File Blade View | Keterangan |
| :--- | :--- | :--- |
| Layout Utama & Sidebar | `resources/views/layouts/app.blade.php` | Sidebar responsif (mobile drawer + desktop collapse rail), topbar, dropdown profil, toast `SidatexUI`. Tidak ada menu khusus halaman ekspor di sidebar. |
| Autentikasi / Login | `resources/views/auth/login.blade.php` | Form login lokal berbasis `username` dan `password`. |
| Single Dashboard (Utama) | `resources/views/dashboard.blade.php` | 4 Tab terintegrasi (Overview Global & Tren, Tabulasi Time Series Komoditas, Detail Analisis & Peta Wilayah Leaflet, Neraca Perdagangan) + switcher Distribusi/Neraca + Export PDF/Excel per panel. |
| Dashboard Distribusi (Khusus) | `resources/views/pages/distribusi-dashboard.blade.php` | Tampilan fokus metodologi Distribusi. |
| Dashboard Neraca (Khusus) | `resources/views/pages/neraca-dashboard.blade.php` | Tampilan fokus Neraca Perdagangan (`neraca`). |
| Upload Data Utama | `resources/views/upload-data.blade.php` | Stepper upload DBF/Excel, pratinjau simulasi dampak, verifikasi rumus BRS, dan penyimpanan via `preview_token`. Hanya Super Admin. |
| Upload Data Neraca | `resources/views/pages/neraca-upload.blade.php` | Antarmuka pratinjau unggah `.xlsx` khusus modul Neraca. Hanya Super Admin. |
| Filtering Data | `resources/views/pages/filtering-data.blade.php` | Penelusuran baris transaksi mikro terfilter (`distribusi` / `neraca`) + modal detail HS. |
| Manajemen Data | `resources/views/manajemen-data.blade.php` | Riwayat batch aktif, filter, bulk delete, toggle status `PRIVATE` ↔ `RILIS`, komentar verifikasi, ekspor Excel daftar batch. |
| Detail Transaksi Batch | `resources/views/pages/batch-detail.blade.php` | Rincian transaksi baris-demi-baris untuk suatu `batch_id` + ringkasan agregat + ekspor Excel batch. |
| Trash Dokumen | `resources/views/pages/trash-data.blade.php` | Daftar batch terhapus lunak, bulk restore, dan force delete permanen. Hanya Super Admin. |
| Analisis Perdagangan | `resources/views/pages/analisis-perdagangan.blade.php` | Visualisasi Top 10 Komoditas, Top 10 Negara, dan Pelabuhan (cakupan Distribusi `RILIS`). |
| Log Aktivitas | `resources/views/pages/activity-logs.blade.php` | Audit trail aktivitas sistem (`Login`, `Upload`, `Ekspor`, `Hapus`, dll.). Hanya Super Admin. |
| Template PDF Grafik | `resources/views/reports/dashboard-chart-pdf.blade.php` | Template HTML/SVG vektor untuk DomPDF (`DashboardPdfExportService`). |

---

## 2. Struktur Route & Middleware

Seluruh route web didefinisikan di [`routes/web.php`](../routes/web.php) menggunakan middleware:
- `guest` / publik: `/` (`home`), `GET /login` (`login`), `POST /login` (`login.process`).
- `auth`: Semua halaman analitik, manajemen data, filtering, komentar, ekspor PDF/Excel.
- `auth` + `superadmin` (`App\Http\Middleware\EnsureSuperAdmin`): Semua endpoint upload, mutasi status batch, soft delete, restore, dan force delete.

> [!NOTE]
> Controller juga menerapkan validasi role di sisi server (`Auth::user()->role_id`, `ALLOWED_STATUSES`, visibilitas `RILIS`/`PRIVATE`, dan pengecualian `trash`), termasuk `ActivityLogController` yang hanya mengizinkan Super Admin (`role_id === 1`).

---

## 3. Daftar API Endpoint Backend, Parameter, & Respons JSON

Semua request `POST` / `DELETE` ke route web wajib menyertakan header `X-CSRF-TOKEN` (tersedia di `<meta name="csrf-token">` pada `layouts/app.blade.php`) dan cookie sesi Laravel.

### A. Single Dashboard & Visualisasi

1. **`GET /dashboard/metrics`** (`dashboard.metrics`)
   - **Query Params:** `tahun` (int / `'ALL'`), `jenis` (`Ekspor`|`Impor`|`Neraca`), `tipe_sumber` (`distribusi`|`neraca`).
   - **Response JSON:**
     ```json
     { "success": true, "data": { "tahun": 2026, "mtom": ..., "qtoq": ..., "yony": ..., "ctoc": ... } }
     ```

2. **`GET /dashboard/data`** (`dashboard.data`) & **`GET /dashboard/default`** (`dashboard.default`)
   - **Query Params:**
     - `tipe_sumber`: `'distribusi'` | `'neraca'`
     - `jenis`: `'Ekspor'` | `'Impor'` | `'Neraca'` | `'ALL'`
     - `periode_mode`: `'bulanan'` | `'triwulanan'` | `'tahunan'`
     - `tahun`: integer 4 digit (contoh `2026`) atau `'ALL'`
     - `bulan`: `1..12` atau `'ALL'` (dipakai saat `periode_mode=bulanan`)
     - `triwulan`: `1..4` (`Tw-I`..`Tw-IV`) atau `'ALL'` (dipakai saat `periode_mode=triwulanan`)
     - `komoditi`: kode `hs2` (misal `'15'`) atau `'ALL'`
     - `provinsi_id`, `kabkota_id`, `negara_id`, `pelabuhan_id`: ID master atau `'ALL'`
     - `migas`: `'Migas'` | `'Non-Migas'` | `'ALL'`
   - **Top-Level Response JSON Keys:**
     - `success`, `tipe_sumber`, `jenis`, `periode_mode`
     - `filter_context`: `{ tipe_sumber_label, jenis_label, periode_label, periode_slug, filename_slug, filter_summary, source_label, exported_at }`
     - `summary`: `{ total_fob, total_netto, avg_per_transaksi, total_negara, total_komoditi, migas_fob, non_migas_fob, migas_netto, non_migas_netto, mtom, qtoq, yony, yony_volume, volume_unit, ctoc }`
     - `period_analysis`, `quarterly_yoy`
     - `monthly`: `{ labels, fobValues, nettoValues, migasFob, nonMigasFob, migasNetto, nonMigasNetto }`
     - `quarterly`: `{ labels, fobValues, nettoValues, migasFob, nonMigasFob, migasNetto, nonMigasNetto }`
     - `top_komoditi`, `top_negara`, `top_pelabuhan`, `kabkota_distribusi`
     - `pivot_bulan_fob`, `pivot_bulan_netto`, `pivot_triwulan_fob`, `pivot_triwulan_netto`
     - `growth_tables`: `{ mom, qoq }`
     - `trade_balance`: `{ total_ekspor, total_impor, net_trade, status, has_complete, monthly, is_asymmetric_cumulative, max_ekspor_bulan, max_impor_bulan, max_ekspor_nama_bulan, max_impor_nama_bulan }`

3. **`GET /distribusi/metrics`** & **`GET /neraca/metrics`**
   - Parameter: `tahun` (dan `bulan` untuk `/distribusi/metrics`). Mengembalikan metrik ringkasan spesifik metodologi berstatus `RILIS`.

### B. Filtering Transaksi Mikro & Analisis Perdagangan

4. **`GET /filtering-data/query`** (`filtering-data.query`)
   - **Query Params:** `tipe_sumber` (`distribusi`|`neraca`, wajib valid), `jenis_transaksi` (`Ekspor`|`Impor`), `status` (`RILIS`|`PRIVATE`, khusus Super Admin), `tahun`, `bulan`, `triwulan`, `provinsi_id`, `kabkota_id`, `negara_id`, `pelabuhan_id`, `hs2`, `q`, `per_page` (`10`|`25`|`50`|`100`), `sort_by`, `sort_dir` (`asc`|`desc`), `page`.
   - **Response JSON:**
     ```json
     {
       "success": true,
       "summary": {
         "tipe_sumber": "distribusi",
         "nilai_label": "FOB (US$)",
         "total_rows": 799,
         "total_nilai_fob": 1848879934.1616,
         "total_nilai_fob_exact": "1848879934.161600",
         "total_nilai_fob_juta": 1848.88,
         "total_berat_netto": 2308245144.226,
         "total_berat_netto_exact": "2308245144.226000",
         "total_berat_ribu_ton": 2308.25
       },
       "data": { "current_page": 1, "per_page": 10, "total": 799, "data": [ ... ] }
     }
     ```

5. **`GET /analisis-perdagangan/data`** (`analisis-perdagangan.data`)
   - **Query Params:** `tahun`, `jenis` (`Ekspor`|`Impor`). Mengembalikan Top 10 Komoditas, Negara, Pelabuhan untuk data Distribusi `RILIS`.

### C. Upload, Pratinjau, & Manajemen Data

6. **`POST /upload-data/preview`** (`upload.preview`, khusus `superadmin`)
   - **Multipart Body:** `excel_file_final` (`.dbf` / `.xlsx` / `.xls`, max 50 MB), `jenis_data_final` (`Ekspor`|`Impor`), `sumber_data_final` (`distribusi`|`neraca`).
   - **Response JSON:** Menghasilkan `preview_token` (disimpan di session), `jumlah_baris`, `tahun`, `bulan`, `total_nilai`, `total_berat`, `historical_monthly`, `data` (`preview_sample`, `unmapped`, `errors`, `duplikasi_batch`, `*_exact`), dan `simulated_dashboard`.

7. **`POST /upload-data/process`** (`upload.process`, khusus `superadmin`)
   - **Body:** `preview_token` (atau ulang file `excel_file_final`), `jenis_data_final` (`Ekspor`|`Impor`), `sumber_data_final` (`distribusi`|`neraca`), `status_final` (`PRIVATE` default | `RILIS`).
   - **Response JSON (jika AJAX/JSON):** `{ "success": true, "message": "...", "data": { "batch_id": ..., "status": "PRIVATE", ... }, "redirect_url": "/manajemen-data" }`.

8. **`GET /upload-data/check-batch-status`** (`upload.check-status`, khusus `superadmin`)
   - Memeriksa apakah batch untuk kombinasi sumber/jenis/periode tertentu sudah tersimpan (berguna untuk pemulihan jika request simpan terputus).

9. **`POST /neraca/upload/preview`** (`neraca.upload.preview`) & **`GET /neraca/upload/rows`** (`neraca.upload.rows`) — khusus `superadmin`.

10. **Manajemen Batch & Trash:**
    - `GET /manajemen-data/{batchId}` (`manajemen-data.show`): Detail batch + transaksi terfilter (`q`, `kabkota_id`, `negara_id`, `pelabuhan_id`, `per_page`).
    - `POST /manajemen-data/{batchId}/toggle-release` (`superadmin`): Toggle `PRIVATE` ↔ `RILIS`.
    - `POST /manajemen-data/{batchId}/update` (`superadmin`): Ubah metadata batch (mis. `nama_file`, `status` `PRIVATE`/`RILIS`).
    - `POST /manajemen-data/{batchId}/delete` & `POST /manajemen-data/bulk-delete` (`superadmin`): Soft delete ke `trash`.
    - `GET /trash-data`, `POST /manajemen-data/{batchId}/restore`, `POST /trash-data/bulk-restore`, `POST /manajemen-data/{batchId}/force-delete`, `POST /trash-data/bulk-force-delete` (`superadmin`).

11. **Komentar Verifikasi Batch:**
    - `GET /comments/batch/{batchId}`, `POST /comments`, `DELETE /comments/{commentId}`: Hanya Super Admin (Role 1) dan Viewer Eksekutif (Role 3). Pegawai BPS (Role 2) selalu ditolak (`403`).

### D. Ekspor Langsung

12. **`GET /dashboard/export/pdf`** (`dashboard.export.pdf`)
    - Menerima seluruh parameter filter dashboard + `chart` (salah satu dari `CHART_DEFINITIONS`: `tren_nilai`, `tren_netto`, `migas_nilai`, `migas_netto`, `top_negara`, `top_komoditi`, `pertumbuhan_mom`, `peta_kabkota`, `kabkota_bar`, `neraca_compare`, `proporsi_migas`, atau `'all'`). Mengembalikan `application/pdf` attachment.

13. **`GET /dashboard/export/excel`** (`dashboard.export.excel`)
    - Menerima seluruh parameter filter dashboard + `table` (`ts_bulan_fob`, `ts_bulan_netto`, `ts_triwulan_fob`, `negara_detail`, `komoditi_detail`, `pelabuhan_detail`, `growth_mom`, `growth_qoq`, `trade_balance_monthly`). Mengembalikan `.xlsx` attachment.

14. **`GET /manajemen-data/export-list`** (`manajemen-data.export-list`) & **`GET /manajemen-data/{batchId}/export`** (`manajemen-data.export`)
    - Mengembalikan daftar batch terfilter / rincian transaksi batch dalam format `.xlsx`.

*(Catatan: Generator PowerPoint otomatis telah dihapus dari sistem; staf menyusun slide PowerPoint BRS secara manual menggunakan aset ekspor PDF & Excel resmi SIDATEX).*

---

## 4. Perbedaan Metodologi **Distribusi** vs **Neraca**

| Aspek | Distribusi (`distribusi`) | Neraca (`neraca`) |
| :--- | :--- | :--- |
| **Definisi Ekspor** | Komoditas yang dimuat melalui pelabuhan muat di wilayah Riau (`POD` = Riau). | Komoditas yang berasal/diproduksi di Provinsi Riau (`PROVORIG` = Riau), terlepas dari pelabuhan muat. |
| **Definisi Impor** | Komoditas yang dibongkar di pelabuhan Riau (`KDPROV` = Riau). | Komoditas yang melalui kantor pengawasan Bea Cukai Riau (`KPPBC` Riau). |
| **Tabel Transaksi** | `distribusi_transactions` | `neraca_transactions` |
| **Penanganan HS Unmapped** | Diterima/dipetakan lewat `master_hs` | Disimpan dengan `mapping_status = 'unmapped'` plus `hs_code_raw` & `hs_desc_raw` (tidak boleh dihapus). |

**ATURAN MUTLAK:** Angka Distribusi dan Neraca **DILARANG DIGABUNG ATAU DIJUMLAHKAN** ke dalam satu total. Seluruh UI wajib menjaga switcher eksplisit `tipe_sumber`.

---

## 5. Status Data & Kebijakan Role (RBAC)

Status batch aktif hanya memiliki dua nilai resmi via Enum `App\Enums\BatchStatus`:
- **`PRIVATE`**: Data hasil simpan batch untuk telaah internal BPS.
- **`RILIS`**: Data resmi yang sudah disetujui untuk publikasi umum.
*(Status `DRAFT` telah dihapus seluruhnya dari database, model, validasi, dan tampilan).*

| Role (`role_id`) | Visibilitas Data | Upload / Edit / Hapus / Trash | Ekspor PDF & Excel | Komentar & Log Aktivitas |
| :--- | :--- | :--- | :--- | :--- |
| **Super Admin (`1`)** | `RILIS` + `PRIVATE` | Ya (Penuh) | Ya (`RILIS` & `PRIVATE`) | Komentar: Ya · Log Aktivitas: Ya |
| **Pegawai BPS (`2`)** | Hanya `RILIS` | Tidak (`403 Forbidden`) | Ya (Hanya `RILIS`) | Komentar: `403` · Log Aktivitas: `403` |
| **Viewer Eksekutif (`3`)** | `RILIS` + `PRIVATE` | Tidak (`403 Forbidden`) | Ya (`RILIS` & `PRIVATE`) | Komentar: Ya · Log Aktivitas: Redirect ke Dashboard |

> Kebijakan RBAC ditegakkan di server (middleware & controller), sehingga frontend cukup menyesuaikan tampilan tombol/badge secara konsisten tanpa mengandalkan penyembunyian UI sebagai pengaman tunggal.

---

## 6. Alur Data: Upload → Preview → Simpan → Manajemen → Rilis → Dashboard

1. Super Admin memilih berkas (`.dbf`/`.xlsx`) + `sumber_data_final` (`distribusi`/`neraca`) + `jenis_data_final` (`Ekspor`/`Impor`) di `/upload-data`.
2. Frontend mengirim `POST /upload-data/preview` → backend memvalidasi struktur DBF/Excel tanpa menulis ke tabel transaksi, menyimpan berkas sementara ke staging terisolasi, dan mengembalikan `preview_token` + hasil simulasi BRS.
3. Super Admin memverifikasi angka preview lalu submit `POST /upload-data/process` dengan `preview_token` dan `status_final` (`PRIVATE` default atau `RILIS`).
4. `BrsDataProcessingService` menyimpan `data_batches`, transaksi ke `distribusi_transactions` atau `neraca_transactions`, lalu menjalankan `TradeAggregationService` untuk mengisi `monthly_trade_summaries` dan `brs_indicator_summaries` secara atomik.
5. Di `/manajemen-data`, tim menelaah batch `PRIVATE` (termasuk melihat detail di `/manajemen-data/{batchId}` dan diskusi melalui panel komentar `/comments/batch/{batchId}`).
6. Setelah disetujui, Super Admin mempublikasikan batch via `POST /manajemen-data/{batchId}/toggle-release` menjadi `RILIS`, sehingga otomatis terlihat oleh Pegawai BPS dan muncul pada dashboard resmi.

---

## 7. Mekanisme Ekspor PDF & Excel (Tanpa Halaman Khusus di Sidebar)

- Menu khusus halaman ekspor pada sidebar telah dihapus; fitur ekspor tertanam langsung di **Dashboard** dan **Manajemen Data**.
- **PDF Dashboard (`/dashboard/export/pdf`):** Menggunakan `barryvdh/laravel-dompdf` (`DashboardPdfExportService`) berbasis HTML/SVG dari payload `compileDashboardPayload()` (Single Source of Truth sesuai filter aktif), **bukan** screenshot browser. Temp/font directory diarahkan ke `storage/app/tmp` dan `storage/fonts` via `ExportTempDirectory`.
- **Excel Dashboard (`/dashboard/export/excel`):** Menggunakan `PhpSpreadsheet` (`DashboardExcelExportService`) langsung dari payload terfilter yang sama dengan UI Dashboard.
- **Excel Manajemen Data:** Menggunakan `FastExcelExporter` & `ManajemenDataExcelService` (daftar batch & detail transaksi per batch) dengan pembatasan RBAC server-side (`RILIS` vs `PRIVATE`).

---

## 8. Daftar Tabel Database Utama & Fungsinya

- **`data_batches`**: Metadata batch unggahan (`batch_id`, `nama_file`, `jenis_data`, `tipe_sumber` ['distribusi'|'neraca'], `status` ['PRIVATE'|'RILIS'], `total_baris`, `ukuran_file`, `uploaded_by`).
- **`distribusi_transactions`**: Transaksi mentah cakupan Distribusi (`POD`/`KDPROV`), `nilai` dan `berat` bertipe `DECIMAL(20,6)`, `tahun` `VARCHAR(4)`, `bulan` `VARCHAR(2)`.
- **`neraca_transactions`**: Transaksi mentah cakupan Neraca (`PROVORIG`/`KPPBC`), menyimpan `hs_code_raw`, `hs_desc_raw`, `mapping_status` (`mapped`/`unmapped`), `nilai` dan `berat` `DECIMAL(20,6)`.
- **`monthly_trade_summaries`**: Data mart agregasi bulanan 8 dimensi untuk performa dashboard & historis.
- **`monthly_origin_trade_summaries`**: Data mart agregasi origin wilayah (`is_riau`, `is_migas`).
- **`brs_indicator_summaries`**: Ringkasan indikator makro BRS (`MoM`, `QoQ`, `YoY`, `C-to-C`).
- **`brs_release_metadata`**: Metadata rilis BRS (nomor rilis, tanggal rilis, catatan peristiwa, sumber catatan peristiwa, nilai ekspor/impor nasional pembanding).
- **`master_hs`**, **`master_hs_mappings`**, **`master_negara`**, **`master_provinsi`**, **`master_kabkota`**, **`master_pelabuhan`**, **`master_wilayah_bps`**: Tabel referensi baku BPS dengan kode bertipe `VARCHAR` agar leading zero tidak hilang.
- **`trash`**: Pencatatan soft-delete batch (`deleted_by`, `deleted_at`, `restored_at`).
- **`comments`**: Catatan verifikasi internal antar Super Admin & Viewer Eksekutif per `batch_id`.
- **`activity_logs`**: Audit trail aktivitas pengguna.
- **`users`**, **`roles`**, **`sessions`**, **`cache`**, **`cache_locks`**, **`jobs`**, **`failed_jobs`**: Autentikasi, RBAC, sesi, cache, dan antrean.
- **`transactions`**: Tabel historis lama **diarsipkan** — tidak boleh dipakai menulis transaksi baru.

---

## 9. Panduan Setup Lokal untuk Tim Frontend

```bash
git clone https://github.com/nailayp/sidatex.git
cd sidatex
composer install
npm install
copy .env.example .env   # Linux/macOS: cp .env.example .env
php artisan key:generate
```

1. Buat database MySQL kosong lokal (mis. `sidatex_dev` sesuai `.env.example`), sesuaikan `.env` (`DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`).
2. Jalankan migrasi & seeder master data:
   ```bash
   php artisan migrate
   php artisan db:seed
   ```
   - *(Jangan lupa memperbarui password akun Super Admin hasil seeder atau gunakan `php artisan sidatex:reset-super-admin-password`)*
   - *(Opsional — Command CLI `app:sync-master-negara`)*: `App\Console\Commands\SyncMasterNegara` membaca berkas lokal `storage/app/master_negara.json` (harus berupa tepat 259 entri `kode_negara` 3-digit + `nama_negara`). Berkas JSON ini diabaikan oleh Git (`storage/app/.gitignore`) dan **tidak dibutuhkan** untuk menjalankan aplikasi web maupun `php artisan migrate --seed`.
3. Jalankan server pengembangan dan Vite HMR:
   ```bash
   php artisan serve
   npm run dev
   ```
4. Sebelum commit / PR perubahan frontend, selalu verifikasi build aset dan test suite:
   ```bash
   npm run build
   php artisan test
   ```

---

## 10. Batasan Keras (Yang Tidak Boleh Diubah Tanpa Persetujuan Tim Backend/Data)

1. **Jangan pernah mengarahkan automated test ke database operasional `sidatex`:** `phpunit.xml` terkunci ke SQLite `:memory:`. Jangan ubah `phpunit.xml` menjadi koneksi MySQL operasional dan jangan pernah menjalankan `migrate:fresh` / `migrate:refresh` / `db:wipe` pada database operasional.
2. **Jangan mencampur data Distribusi dan Neraca** baik di komponen chart, summary card, maupun kalkulasi total frontend.
3. **Jangan membulatkan nilai sebelum diterima dari backend atau mengubah tipe presisi** `DECIMAL(20,6)` maupun kode `VARCHAR` (`hs_code`, `tahun`, `bulan`, `kode_provinsi`, `kode_kabkota`, `kode_pelabuhan`, `kode_negara`).
4. **Jangan mengembalikan status `DRAFT` atau `NON-RILIS`** di filter dropdown, badge UI, payload form, ataupun skema database (`status` hanya `PRIVATE` dan `RILIS`).
5. **Jangan menghapus atau melewati validasi `preview_token`** pada alur upload → preview → process.
6. **Jangan menonaktifkan atau melonggarkan enforcement RBAC server-side** maupun menulis baris baru ke tabel arsip `transactions`.
