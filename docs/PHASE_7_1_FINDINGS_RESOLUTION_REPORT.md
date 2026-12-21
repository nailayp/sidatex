# Laporan Penyelesaian Temuan Phase 7.1 — SIDATEX BPS Provinsi Riau

**Proyek:** SIDATEX — Sistem Informasi Data Ekspor–Impor BPS Provinsi Riau
**Tanggal:** 19 Desember 2026
**Status:** **`SELESAI & SIAP UNTUK PENINJAUAN PHASE 8`**

---

## 1. Temuan Awal dari Phase 7

Pada akhir [PHASE_7_TESTING_AND_REGRESSION_REPORT.md](file:///d:/laragon/www/sidatex/docs/PHASE_7_TESTING_AND_REGRESSION_REPORT.md), terdapat tiga temuan terkait lingkungan pengujian:
1. **`[P7-L01]` 3 Test Integrasi Excel Impor Neraca Gagal:** Ketiganya bergantung langsung pada berkas eksternal non-repositori `referensi_bps/2. (Olah Data BRS) Impor LN Riau.xlsx`.
2. **`[P7-M01]` `php artisan test` Default Mengalami OOM (`128M`):** Perintah standar `php artisan test` (maupun `php -d memory_limit=1024M artisan test`) gagal *Out of Memory* (`134.217.728` bytes) di [BackfillNeracaKabkotaCommandTest.php](file:///d:/laragon/www/sidatex/tests/Feature/BackfillNeracaKabkotaCommandTest.php#L689).
3. **`Tahap D` Browser QA Belum Terlaksana:** Sesi browser tertahan oleh *timeout* izin akses URL `http://127.0.0.1:8099`.

---

## 2. Analisis Penyebab

### A. Ketergantungan File Referensi `2. (Olah Data BRS) Impor LN Riau.xlsx`
- **Status ketergantungan aplikasi:** Pemeriksaan *read-only* terhadap `app/`, `config/`, `routes/`, dan `database/` mengonfirmasi **`0` referensi** terhadap `Impor LN Riau.xlsx` pada kode runtime maupun konfigurasi produksi. Berkas tersebut **bukan dependensi runtime wajib**, melainkan hanya *fixture* historis pengujian untuk `NeracaUploadServiceTest` dan `NeracaUploadUiIntegrationTest`.
- **Sumber kegagalan test:**
  1. `NeracaUploadServiceTest::test_impor_parser_reads_rawdata_impor_worksheet_precisely` — memanggil `$this->assertFileExists($filePath)` terhadap berkas yang tidak ada.
  2. `NeracaUploadServiceTest::test_parser_rejects_missing_worksheet` — mengharapkan exception `"Worksheet 'RawDataEkspor' tidak ditemukan"`, tetapi berkas tidak ditemukan terlebih dahulu sehingga melempar `"Berkas tidak ditemukan atau tidak dapat dibaca: ..."`.
  3. `NeracaUploadUiIntegrationTest::test_superadmin_can_preview_real_impor_file` — memanggil `$this->assertFileExists($realFile)` terhadap berkas yang sama.

### B. Penyebab Subprocess Tidak Mewarisi `-d memory_limit`
- Perintah `php artisan test` di Laravel menggunakan wrapper Artisan (`Collision` / `ParaTest` process launcher) yang meluncurkan proses PHP anak (*subprocess*) `vendor/phpunit/phpunit/phpunit` menggunakan biner PHP CLI tanpa meneruskan argumen runtime `-d memory_limit=...` dari proses induk.
- Pada mesin pengembangan ini, konfigurasi `php.ini` Herd CLI (`C:\Users\M-SI\.config\herd\bin\php84\php.ini`) memakai `memory_limit=128M`, sementara fixture uji pada `BackfillNeracaKabkotaCommandTest` membangun ribuan record DBF + dataset baris uji dalam satu proses PHPUnit.
- Sebaliknya, `phpunit.xml` dibaca langsung oleh proses PHPUnit itu sendiri (termasuk ketika diluncurkan oleh `php artisan test`), sehingga `<ini name="memory_limit" value="1024M"/>` di dalam `<php>` pada `phpunit.xml` langsung berlaku di level konfigurasi testing tanpa mengubah `php.ini` global maupun runtime operasional web.

### C. Kendala Browser QA Sebelumnya
- Server uji SQLite terisolasi aktif, namun pemanggilan pertama ke `http://127.0.0.1:8099` membutuhkan persetujuan izin origin dari pengguna agar webview browser dapat mengakses localhost.

---

## 3. Perbaikan yang Dilakukan (Terisolasi Testing Saja)

Seluruh perbaikan hanya menyentuh konfigurasi testing dan berkas uji PHPUnit — **tidak mengubah kode produksi, aturan bisnis, database operasional, maupun `php.ini` global**:

1. **[phpunit.xml](file:///d:/laragon/www/sidatex/phpunit.xml#L20-L22) — Penyetelan Memori Khusus Testing:**
   - Menambahkan `<ini name="memory_limit" value="1024M"/>` di dalam blok `<php>`.
2. **[NeracaUploadServiceTest.php](file:///d:/laragon/www/sidatex/tests/Feature/NeracaUploadServiceTest.php#L47-L95) & [NeracaUploadServiceTest.php](file:///d:/laragon/www/sidatex/tests/Feature/NeracaUploadServiceTest.php#L176-L220) — Pemisahan Test File Eksternal vs Uji Mandiri Data Sintetis:**
   - Menandai kedua test berkas BPS asli (`test_impor_parser_reads_rawdata_impor_worksheet_precisely` dan `test_parser_rejects_missing_worksheet`) dengan `@group external-bps-fixture` dan mekanisme `markTestSkipped(...)` yang eksplisit **tanpa menghapus assertion aslinya** apabila `referensi_bps/2. (Olah Data BRS) Impor LN Riau.xlsx` tersedia.
   - Menambahkan 2 test mandiri berlabel **DATA SINTETIS** (`test_synthetic_impor_parser_reads_rawdata_impor_worksheet_precisely` dan `test_synthetic_parser_rejects_missing_worksheet`) menggunakan berkas `.xlsx` sementara dengan sheet `RawDataImpor` guna menguji alur `XMLReader`, validasi header/worksheet hilang, normalisasi periode, serta presisi desimal `BCMath`.
3. **[NeracaUploadUiIntegrationTest.php](file:///d:/laragon/www/sidatex/tests/Feature/NeracaUploadUiIntegrationTest.php#L124-L202) — Pemisahan Uji UI Real-File vs Data Sintetis:**
   - Menandai `test_superadmin_can_preview_real_impor_file` dengan `@group external-bps-fixture` + `markTestSkipped(...)` bila berkas BPS eksternal tidak tersedia, tetap menjaga seluruh assertion aslinya utuh.
   - Menambahkan `test_synthetic_superadmin_can_preview_impor_file` berlabel **DATA SINTETIS** untuk menguji endpoint `POST /neraca/upload/preview` (`source_type = impor`), pagination `GET /neraca/upload/rows`, serta verifikasi bahwa tabel transaksi & `data_batches` tidak termutasi (`0` perubahan).

### Dokumentasi Test yang Membutuhkan File Eksternal Non-Repo (`@group external-bps-fixture`)
1. `Tests\Feature\NeracaUploadServiceTest::test_impor_parser_reads_rawdata_impor_worksheet_precisely`
2. `Tests\Feature\NeracaUploadServiceTest::test_parser_rejects_missing_worksheet`
3. `Tests\Feature\NeracaUploadUiIntegrationTest::test_superadmin_can_preview_real_impor_file`

Ketiga test tersebut otomatis dilewati secara eksplisit (*skipped*) ketika `referensi_bps/2. (Olah Data BRS) Impor LN Riau.xlsx` tidak ada, dan kembali menjalankan seluruh asersi BPS aslinya bila berkas resmi tersebut diletakkan di `referensi_bps/`.

---

## 4. Hasil Pengujian Ulang PHPUnit (`php artisan test`)

Eksekusi standar `php artisan test` (tanpa flag `-d memory_limit`) pada SQLite `:memory:` berjalan tuntas tanpa OOM dengan hasil:

| Metrik | Hasil |
|---|---|
| **Perintah** | `php artisan test` |
| **Total Test** | **`379`** (`376` eksisting + `3` test sintetis baru) |
| **Passed** | **`376`** |
| **Failed** | **`0`** |
| **Skipped** | **`3`** *(ke-3 test `@group external-bps-fixture` akibat tidak adanya file eksternal BPS)* |
| **Assertions** | **`9.942`** |
| **Durasi** | `160.168 ms` (wall `3m49s`, exit code `0`) |

---

## 5. Hasil Browser & UI Regression QA (`http://127.0.0.1:8099`, SQLite Terisolasi)

Pengujian browser dilaksanakan pada server terisolasi [start-browser-test-server.ps1](file:///d:/laragon/www/sidatex/scripts/start-browser-test-server.ps1) yang menggunakan snapshot SQLite sementara (`C:\Users\M-SI\AppData\Local\Temp\sidatex_browser_snapshot\sidatex_snapshot.sqlite`), kemudian server (`task-5056`) dihentikan bersih setelah pengujian selesai.

- **Bukti Host Terverifikasi (`BROWSER_HOST_FACTS`):**
  - `visited_origins`: `http://127.0.0.1:8099`
  - `blocked_origins`: `none`
  - `latest_screenshot`: [final_step_57.png](file:///C:/Users/M-SI/.gemini/antigravity/brain/76835688-1338-4742-b6e2-ffb6b6644504/browser_evidence/9c9a7b46-4aae-4ea6-8504-4441219022cb/final_step_57.png)
- **Ringkasan Kesalahan Browser:**
  - **Console Errors:** **`0`**
  - **CSP Violations:** **`0`**
  - **JS Page Errors:** **`0`**
  - **HTTP Errors tak terduga:** **`0`** *(4 respons `403` yang tercatat murni berasal dari pengujian penolakan akses RBAC Pegawai & Viewer Eksekutif)*.

| Skenario Uji | Hasil Terverifikasi |
|---|---|
| **Super Admin (`Desktop 1440×900`)** | Login ke `/upload-data` (`200`), `#bannerDuplikasi` & `#btnSimpanDatabase` tampil, 4 skema Petunjuk Kolom DBF dan 4 unduhan template `.xlsx` sukses (`9.237 B` / `9.131 B` / `8.792 B` / `8.640 B`). `/manajemen-data` menampilkan `Periode Data` berformat `YYYY-MM` dan detail `/manajemen-data/74` (`2026-10`, HTTP `200`). `/trash-data`, `/neraca/upload`, `/filtering-data`, `/activity-logs` semua HTTP `200`. `/dashboard` 4 tab berfungsi; filter `Distribusi + Impor + 2025` menampilkan banner `#periodComparisonNotice` bersih tanpa frasa ganda, Tab 2 `Des = —`, Tab 4 `Desember = Data Impor Belum Tersedia`; switch `Neraca` merender 7 canvas Chart.js berdimensi non-nol. |
| **Responsive Tablet (`768×1024`)** | Pada `/dashboard` & `/manajemen-data`, kontainer halaman tidak overflow secara horizontal (`html`/`body`/`main` `862,4px` batas minimum jendela webview Chromium), tabel lebar berada dalam wrapper `.table-responsive-box`/`region` yang dapat di-scroll (`2027,2px` di `791,2px`; `1098,3px` di `834,4px`), toggle sidebar & filter drawer berfungsi. |
| **Responsive Mobile (`390×844`)** | Hamburger sidebar toggle dan `Panel Filter` buka/tutup berfungsi (`Sembunyikan panel filter`), seluruh 4 tab Dashboard tetap muat dalam `tablist` (`784,8px`) tanpa label terpotong, tabel Manajemen Data terisolasi dalam region scroll horizontal, `0` error konsol/JS. *(Catatan teknis lingkungan: webview Electron host mempertahankan lebar render fisik minimum ~`862,4px` saat ukuran viewport logis disetel `390×844` / `768×1024`, sehingga aturan media query CSS aktif dan dicek terhadap lebar elemen kontainer; untuk inspeksi DOM tidak memakai `page.evaluate` karena metode tersebut tidak didukung sandbox browser.)* |
| **Pegawai (`pegawai_sidatex`) RBAC** | `/dashboard` HTTP `200` (`Data Resmi Publik (Status: RILIS)`, tanpa `PRIVATE`); `/manajemen-data` hanya memuat `Rilis` dengan `Periode Data YYYY-MM` tanpa tombol aksi admin/Trash; kunjungan langsung ke `/upload-data`, `/trash-data`, dan `/activity-logs` ditolak **HTTP `403`**. |
| **Viewer Eksekutif (`viewer_sidatex`) RBAC** | `/dashboard` HTTP `200` (`Mode Eksekutif: Data RILIS + INTERNAL (PRIVATE)`); `/manajemen-data` menampilkan modal `Catatan Verifikasi & Telaah` tanpa tombol upload/rilis/hapus; `/upload-data` ditolak **HTTP `403`** dan `/activity-logs` diarahkan `302 → 200` ke `/dashboard` dengan pesan penolakan akses. |

---

## 6. Audit Database Operasional (`sidatex` MySQL — Read-Only Sebelum vs Sesudah)

| Tabel / Pemeriksaan | Baseline Phase 7 (18 Des 2026) | Pasca-Phase 7.1 (19 Des 2026) | Selisih & Keterangan |
|---|---:|---:|---|
| `data_batches` *(semua `RILIS`)* | `87` | `87` | **`0`** — Utuh |
| `distribusi_transactions` | `37.679` | `37.679` | **`0`** — Utuh (`SUM(nilai) = 44206616329.897500`, `SUM(berat) = 60620611806.562100`) |
| `neraca_transactions` | `45.846` | `45.846` | **`0`** — Utuh (`SUM(nilai) = 44582285267.389400`, `SUM(berat) = 61430433894.115800`) |
| `monthly_trade_summaries` | `82.152` | `82.152` | **`0`** — Cocok 100% dengan transaksi Distribusi & Neraca |
| `monthly_origin_trade_summaries` | `1.399` | `1.399` | **`0`** — Utuh |
| `brs_indicator_summaries` | `3.738` | `3.738` | **`0`** — Utuh |
| `trash` | `0` | `0` | **`0`** — Utuh |
| `duplicate_batch_groups` & FK Orphan (`5` tabel) | `0` | `0` | **`0`** — Bersih |
| `activity_logs` | `460` | **`462`** *(+2 entri login)* | **Catatan investigasi read-only:** `log_id 463` (`2026-12-18 16:18:09`) dan `log_id 464` (`2026-12-19 14:11:54`) keduanya merupakan login `admin_sidatex` di luar pengujian Phase 7.1 (sebelum server browser uji `task-5056` dinyalakan pukul `14:17:07`; pengujian browser 3 role sendiri tidak menulis satu pun entri `pegawai_sidatex`/`viewer_sidatex` ke MySQL). |

---

## 7. Temuan yang Belum Terselesaikan / Menunggu Keputusan

1. **`[P7-L01 — Eksternal Non-Repo]` 3 Test `@group external-bps-fixture` berstatus `Skipped`:** Akan otomatis berjalan penuh apabila berkas asli `referensi_bps/2. (Olah Data BRS) Impor LN Riau.xlsx` tersedia di disk; hingga saat itu fungsionalitas parser & UI Impor Neraca tercover oleh 3 test sintetis mandiri.
2. **`[P7-M02]` Keputusan Aturan Bisnis `C-to-C` ketika Hanya `Y-1` Memiliki Kekosongan Bulan Ujung Rentang:** Masih menunggu konfirmasi apakah `C-to-C` perlu diperketat menjadi `null` bila `Y-1` kurang di bulan ujung rentang `1..N` (selain saat tahun berjalan memiliki celah).
3. **`Commit / Push Git` & Prasyarat Go-Live Produksi:** Seluruh perubahan masih tertahan lokal sesuai larangan `commit`/`push`, dan konfigurasi server produksi mengacu pada [DEPLOYMENT_AND_MAINTENANCE.md](file:///d:/laragon/www/sidatex/docs/DEPLOYMENT_AND_MAINTENANCE.md).
