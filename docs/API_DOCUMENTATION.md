# DOKUMENTASI API & KESIAPAN INTEGRASI FRONTEND SIDATEX
**Sistem Informasi Data Ekspor-Impor (SIDATEX) — BPS Provinsi Riau**

Dokumen ini disusun berdasarkan audit kode aktual (`routes/web.php`, `app/Http/Controllers/*`, `app/Services/*`, `app/Http/Middleware/EnsureSuperAdmin.php`, `app/Models/*`) agar tim Frontend memiliki kontrak integrasi yang akurat antara antarmuka dan backend Laravel 11.

> **Catatan Data Contoh:** Seluruh nilai numerik maupun teks pada contoh JSON di dokumen ini semata-mata **contoh ilustratif struktur payload** untuk integrasi tipe data, dan **bukan** angka statistik resmi BPS.

---

## 1. Mekanisme Autentikasi, Sesi, CSRF, & Role (RBAC)

- **Transport & Autentikasi:** Seluruh rute saat ini berada pada grup `web` (`routes/web.php`), menggunakan **session cookie Laravel** + **CSRF token** (belum menggunakan Bearer Token / `routes/api.php`).
- **Header Wajib untuk Request AJAX / Fetch:**
  ```http
  Accept: application/json
  X-Requested-With: XMLHttpRequest
  X-CSRF-TOKEN: <csrf_token_dari_meta_atau_session>
  ```
- **Peran Pengguna (`users.role_id`):**
  1. **Role 1 — Super Admin**: Akses penuh seluruh modul (baca `RILIS` + `PRIVATE`, upload/preview/simpan, manajemen batch, toggle rilis, trash/restore/hapus permanen, komentar, activity logs).
  2. **Role 2 — Pegawai BPS**: Akses baca (*read-only*) terbatas pada data berstatus **`RILIS` saja** (Dashboard, Ekspor Dashboard PDF/Excel, Filtering Data, Analisis Perdagangan, Manajemen Data & Detail/Export Batch `RILIS`). Ditolak (`403`) untuk upload, modifikasi/hapus batch, trash, activity logs, serta modul komentar (`/comments/*`).
  3. **Role 3 — Viewer Eksekutif**: Akses baca data **`RILIS` & `PRIVATE`** (Dashboard, Ekspor Dashboard PDF/Excel, Filtering Data, Manajemen Data & Detail/Export Batch non-Trash), serta **baca/tulis/hapus komentar miliknya** di `/comments/*`. Ditolak (`403`) untuk upload, modifikasi/hapus batch, dan trash; akses `/activity-logs` dialihkan `302` ke `/dashboard` dengan pesan error.
- **Standar Error Global (`bootstrap/app.php`):**
  - Payload upload melewati `post_max_size` / `upload_max_filesize`: **`413`** `{ "success": false, "message": "..." }` bila `expectsJson()`/`ajax()`.
  - Belum login: **`401`** `{ "message": "Unauthenticated." }` pada request JSON, atau `302 Redirect` ke `/login` pada navigasi browser.
  - Akses `superadmin` oleh non-Super Admin: **`403`** `{ "success": false, "message": "Akses ditolak. Tindakan ini hanya diizinkan bagi Super Admin." }`.

---

## 2. Daftar Endpoint yang Tersedia & Siap Digunakan

### 2.1. Autentikasi (Web Form / Session)

| Method | URL | Name Route | Role | Tipe Response |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/login` | `login` | Publik | Blade View (`auth.login`) |
| `POST` | `/login` | `login.process` | Publik | `302 Redirect` (`/upload-data` untuk Role 1, `/dashboard` untuk Role 2/3) + flash `welcome_toast` |
| `POST` | `/logout` | `logout` | Auth (1, 2, 3) | `302 Redirect` ke `/login` |

**Detail `POST /login`:**
- **Format Request:** `application/x-www-form-urlencoded` / `multipart/form-data`.
- **Parameter Wajib:** `username` (string), `password` (string), `_token`.
- **Error:** Validasi Laravel (`422` JSON bila header `Accept: application/json`, atau `302` back dengan error `username`: *"Username atau password tidak sesuai."*).

---

### 2.2. Dashboard Tunggal & Ekspor Laporan

| Method | URL | Name Route | Role | Tipe Response |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/dashboard` | `dashboard` | Auth (1, 2, 3) | Blade View (`dashboard`) + props opsi filter awal |
| `GET` | `/distribusi/dashboard` | `distribusi.dashboard` | Auth (1, 2, 3) | Blade View (`dashboard`, `sumber=distribusi`) |
| `GET` | `/neraca/dashboard` | `neraca.dashboard` | Auth (1, 2, 3) | Blade View (`dashboard`, `sumber=neraca`) |
| `GET` | `/dashboard/data` | `dashboard.data` | Auth (1, 2, 3) | **JSON** (4 Tab Dashboard lengkap terfilter) |
| `GET` | `/dashboard/metrics` | `dashboard.metrics` | Auth (1, 2, 3) | **JSON** (ringkasan metrik makro per tahun/sumber/jenis) |
| `GET` | `/dashboard/export/pdf` | `dashboard.export.pdf` | Auth (1, 2, 3) | Binary `application/pdf` (`download`) |
| `GET` | `/dashboard/export/excel` | `dashboard.export.excel` | Auth (1, 2, 3) | Binary `.xlsx` (`download`) |

#### `GET /dashboard/data` (Endpoint Utama 4 Tab Dashboard)
- **Parameter Query (semua opsional, memiliki default):**
  - `tipe_sumber`: `'distribusi'` (default) | `'neraca'`
  - `jenis`: `'Ekspor'` (default) | `'Impor'` | `'Neraca'` | `'ALL'`
  - `periode_mode`: `'bulanan'` | `'triwulanan'` | `'tahunan'` *(jika kosong, otomatis `'triwulanan'` bila `triwulan` terisi tanpa `bulan`, selain itu `'bulanan'`)*
  - `tahun`: `YYYY` (mis. `2026`) atau `'ALL'` *(default mengikuti tahun terbaru yang tersedia pada cakupan role)*
  - `bulan`: `1`..`12` atau `'ALL'` *(hanya aktif pada `periode_mode=bulanan`)*
  - `triwulan`: `1`..`4` atau `'Q1'`..`'Q4'` atau `'ALL'` *(aktif pada `periode_mode=bulanan` sebagai filter atau `periode_mode=triwulanan`)*
  - `komoditi`: kode digit HS2 (`'15'`) / HS8 eksak, deskripsi teks, atau `'ALL'`
  - `migas`: `'Migas'` | `'Non-Migas'` | `'ALL'`
  - `provinsi_id`: integer ID atau `'ALL'`
  - `kabkota_id`: integer ID atau `'ALL'`
  - `negara_id`: integer ID atau `'ALL'`
  - `pelabuhan_id`: integer ID atau `'ALL'`
- **Contoh Response JSON (`200 OK`):**
  ```json
  {
      "success": true,
      "tipe_sumber": "distribusi",
      "jenis": "Ekspor",
      "periode_mode": "bulanan",
      "filter_context": {
          "tipe_sumber_label": "Distribusi (POD/KDPROV)",
          "jenis_label": "Ekspor (FOB)",
          "periode_label": "September 2026",
          "periode_slug": "September_2026",
          "filename_slug": "Ekspor_September_2026",
          "filter_summary": "Bulan: September",
          "active_filters": [
              { "key": "tipe_sumber", "label": "Distribusi", "color": "#017a87" },
              { "key": "jenis", "label": "Ekspor", "color": "#0d425a" },
              { "key": "bulan", "label": "September", "color": "#2563eb" }
          ],
          "source_label": "SIDATEX BPS Provinsi Riau (Data RILIS)",
          "exported_at": "11 Desember 2026, 15:50 WIB"
      },
      "summary": {
          "total_fob": 1200000.5,
          "total_netto": 850000.25,
          "avg_per_transaksi": 24000.01,
          "total_negara": 12,
          "total_komoditi": 18,
          "migas_fob": 200000.0,
          "non_migas_fob": 1000000.5,
          "migas_netto": 150000.0,
          "non_migas_netto": 700000.25,
          "mtom": 4.12,
          "mtom_volume": 2.35,
          "qtoq": null,
          "qtoq_volume": null,
          "yony": 6.8,
          "yony_volume": 3.1,
          "volume_unit": "kg",
          "ctoc": 5.4,
          "ctoc_volume": 1.9
      },
      "growth_highlights": {
          "nilai_mtom": {
              "growth": 4.12,
              "available": true,
              "direction": "up",
              "current_value": 1200000.5,
              "previous_value": 1152516.8,
              "comparison_period": "September 2026 vs Agustus 2026",
              "unit": "US$ FOB",
              "status_text": "Naik"
          },
          "nilai_yoy": { "growth": 6.8, "available": true, "direction": "up", "current_value": 1200000.5, "previous_value": 1123595.9, "comparison_period": "September 2026 vs September 2025", "unit": "US$ FOB", "status_text": "Naik" },
          "volume_mtom": { "growth": 2.35, "available": true, "direction": "up", "current_value": 850000.25, "previous_value": 830483.8, "comparison_period": "September 2026 vs Agustus 2026", "unit": "Netto (kg)", "status_text": "Naik" },
          "volume_yoy": { "growth": null, "available": false, "direction": "unavailable", "current_value": 850000.25, "previous_value": null, "comparison_period": "September 2026 vs September 2025", "unit": "Netto (kg)", "status_text": "Data pembanding belum tersedia" }
      },
      "period_analysis": {
          "mode": "bulanan",
          "tahun": 2026,
          "prev_tahun": 2025,
          "mtom": 4.12,
          "mtom_volume": 2.35,
          "qtoq": null,
          "qtoq_volume": null,
          "ctoc": 5.4,
          "ctoc_volume": 1.9,
          "yony_fob": 6.8,
          "yony_volume": 3.1,
          "quarterly_yoy": [],
          "annual_yoy": {
              "fob_yoy": 5.4,
              "volume_yoy": 1.9,
              "curr_months": ["01", "02"],
              "prev_months": ["01", "02"],
              "matched_months": ["01", "02"],
              "is_partial": true,
              "comparison_note": "Perbandingan tahunan berbasis 2 bulan setara (2026 vs 2025)."
          }
      },
      "monthly": {
          "labels": ["Januari", "Februari"],
          "fobValues": [500000.0, 700000.5],
          "nettoValues": [350000.0, 500000.25],
          "migasFob": [100000.0, 100000.0],
          "nonMigasFob": [400000.0, 600000.5],
          "migasNetto": [70000.0, 80000.0],
          "nonMigasNetto": [280000.0, 420000.25]
      },
      "quarterly": {
          "labels": ["Q1", "Q2", "Q3", "Q4"],
          "fobValues": [1200000.5, 0, 0, 0],
          "nettoValues": [850000.25, 0, 0, 0]
      },
      "top_komoditi": [{ "item": "Lemak dan Minyak Hewani/Nabati", "fob": 900000.0, "netto": 600000.0 }],
      "top_negara": [{ "item": "Tiongkok", "fob": 500000.0, "netto": 300000.0 }],
      "top_pelabuhan": [{ "item": "Dumai", "fob": 800000.0, "netto": 550000.0 }],
      "kabkota_distribusi": [{ "kabkota": "Kota Dumai", "fob": 800000.0, "netto": 550000.0 }],
      "pivot_bulan_fob": [],
      "pivot_bulan_netto": [],
      "pivot_triwulan_fob": [],
      "pivot_triwulan_netto": [],
      "growth_tables": { "mom": [], "qoq": [] },
      "trade_balance": {
          "total_ekspor": 1200000.5,
          "total_impor": 450000.0,
          "net_trade": 750000.5,
          "status": "Surplus",
          "has_complete": true,
          "monthly": [
              { "bulan": 1, "nama_bulan": "Januari", "ekspor": 500000.0, "impor": 200000.0, "neraca": 300000.0, "status": "Surplus", "has_complete": true, "kumulatif": 300000.0 }
          ],
          "is_asymmetric_cumulative": false,
          "max_ekspor_bulan": 9,
          "max_impor_bulan": 9
      }
  }
  ```
- **Catatan Nilai Kosong (`null`)**: Apabila periode pembanding tidak tersedia atau penyebut `<= 0`, nilai pertumbuhan mengembalikan `null` (bukan `0`) dan frontend wajib menampilkan `"—"` atau pesan status tidak tersedia.

#### `GET /dashboard/metrics`
- **Parameter Query:** `tahun` (YYYY | `'ALL'`), `jenis` (`'Ekspor'` | `'Impor'`), `tipe_sumber` (`'distribusi'` | `'neraca'`).
- **Response JSON (`200 OK`):** `{ "success": true, "data": { "has_data": true, "tahun": 2026, "bulan_terakhir": 9, "kode_bulan_terakhir": "09", "nama_bulan_terakhir": "Sep", "jenis": "Ekspor", "total_fob": ..., "total_fob_juta_usd": ..., "total_netto": ..., "total_netto_ribu_ton": ..., "mtom": ..., "mtom_volume": ..., "qtoq": ..., "qtoq_volume": ..., "yony": ..., "yony_volume": ..., "ctoc": ..., "ctoc_volume": ..., "volume_unit": "kg", "quarterly_yoy": [...], "monthly_trend": [...] } }`.

#### `GET /dashboard/export/pdf` & `GET /dashboard/export/excel`
- Menerima seluruh parameter filter yang sama dengan `GET /dashboard/data`.
- Parameter tambahan PDF: `chart` = `'all'` (default) | `'tren_nilai'` | `'tren_netto'` | `'migas_nilai'` | `'migas_netto'` | `'top_negara'` | `'top_komoditi'` | `'pertumbuhan_mom'` | `'peta_kabkota'` | `'kabkota_bar'` | `'neraca_compare'` | `'proporsi_migas'`.
- Parameter tambahan Excel: `table` = `'ts_bulan_fob'` (default) | `'ts_bulan_netto'` | `'ts_triwulan_fob'` | `'negara_detail'` | `'komoditi_detail'` | `'pelabuhan_detail'` | `'growth_mom'` | `'growth_qoq'` | `'trade_balance_monthly'`.
- **Error:** `401` (belum login), `422` bila `chart` atau `table` di luar daftar (`abort(422)`).

---

### 2.3. Filtering Data Transaksi

| Method | URL | Name Route | Role | Tipe Response |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/filtering-data` | `filtering-data` | Auth (1, 2, 3) | Blade View (`pages.filtering-data`) |
| `GET` | `/filtering-data/query` | `filtering-data.query` | Auth (1, 2, 3) | **JSON** (summary presisi 6 desimal + paginator) |

#### `GET /filtering-data/query`
- **Parameter Query (opsional):**
  - `tipe_sumber`: `'distribusi'` (default) | `'neraca'`
  - `status`: `'ALL'` | `'PRIVATE'` | `'RILIS'` *(Role 2 tetap dikunci ke `RILIS`; bila meminta `PRIVATE` menghasilkan 0 baris)*
  - `jenis_transaksi` (atau alias `jenis`): `'Ekspor'` | `'Impor'` | `'ALL'` | `'NERACA'`
  - `periode_mode`: `'bulanan'` (default) | `'triwulanan'` | `'tahunan'`
  - `tahun`: `YYYY` | `'ALL'`
  - `bulan`: `1..12` | `'ALL'` *(aktif bila `periode_mode=bulanan`)*
  - `triwulan`: `1..4` | `'Q1'..'Q4'` | `'ALL'` *(aktif bila `periode_mode != 'tahunan'`)*
  - `migas`: `'Migas'` | `'Non-Migas'` | `'ALL'`
  - `provinsi_id`, `kabkota_id`, `negara_id`, `pelabuhan_id`: integer ID | `'ALL'`
  - `hs2` (atau alias `komoditi`): 2 digit HS (`'03'`) | `'ALL'`
  - `per_page`: `10` (default) | `25` | `50` | `100`
  - `sort_by`: `'periode'` (default) | `'jenis'` | `'hs_code'` | `'komoditas'` | `'negara'` | `'pelabuhan'` | `'berat'` | `'nilai'` | `'status'`
  - `sort_dir`: `'desc'` (default) | `'asc'`
  - `page`: integer nomor halaman
- **Contoh Response JSON (`200 OK`):**
  ```json
  {
      "success": true,
      "summary": {
          "tipe_sumber": "distribusi",
          "nilai_label": "FOB (US$)",
          "total_rows": 120,
          "total_nilai_fob": 543210.123456,
          "total_nilai_fob_exact": "543210.123456",
          "total_nilai_fob_juta": 0.54,
          "total_berat_netto": 98765.432,
          "total_berat_netto_exact": "98765.432000",
          "total_berat_ribu_ton": 0.1
      },
      "data": {
          "current_page": 1,
          "per_page": 10,
          "total": 120,
          "last_page": 12,
          "data": [
              {
                  "transaction_id": 1001,
                  "batch_id": 66,
                  "jenis_transaksi": "Ekspor",
                  "bulan": "06",
                  "tahun": "2026",
                  "berat": "1250.000000",
                  "nilai": "4500.500000",
                  "hs_code": "03011195",
                  "hs2_desc": "Ikan dan krustasea",
                  "hs_desc": "Ikan hidup...",
                  "kode_negara": "124",
                  "nama_negara": "Malaysia",
                  "nama_provinsi": "RIAU",
                  "nama_kabkota": "Kota Dumai",
                  "nama_pelabuhan": "Dumai",
                  "nama_file": "14_Atap_ekspor_2606_POD_based.DBF",
                  "batch_status": "RILIS"
              }
          ]
      }
  }
  ```
- **Error Validasi (`422 Unprocessable Entity`):** `{ "success": false, "message": "Parameter tipe_sumber / status / jenis transaksi / tahun / kategori Migas tidak valid." }`.

---

### 2.4. Upload Data, Pratinjau, & Cek Status Batch (Khusus Super Admin)

| Method | URL | Name Route | Role | Tipe Response |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/upload-data` | `upload-data` | Super Admin (`1`) | Blade View (`pages.upload-data`) |
| `POST` | `/upload-data/preview` | `upload.preview` | Super Admin (`1`) | **JSON** (`DBF` atau `EXCEL`, *read-only* + `preview_token`) |
| `POST` | `/upload-data/process` | `upload.process` | Super Admin (`1`) | **JSON** (jika `expectsJson`/`ajax`) atau `302 Redirect` |
| `GET` | `/upload-data/check-batch-status` | `upload.check-status` | Super Admin (`1`) | **JSON** status keberadaan batch periode aktif |
| `GET` | `/neraca/upload` | `neraca.upload` | Super Admin (`1`) | Blade View (`pages.neraca-upload`) |
| `POST` | `/neraca/upload/preview` | `neraca.upload.preview` | Super Admin (`1`) | **JSON** pratinjau Excel Neraca streaming (`file`, `source_type`) |
| `GET` | `/neraca/upload/rows` | `neraca.upload.rows` | Super Admin (`1`) | **JSON** pagination baris Excel Neraca dari sesi preview |

#### `POST /upload-data/preview`
- **Format Request (`multipart/form-data`):**
  - `excel_file_final`: File `.dbf`, `.xlsx`, atau `.xls` (wajib, maks `51200` KB / 50 MB).
  - `jenis_data_final`: `'Ekspor'` | `'Impor'` (wajib).
  - `sumber_data_final`: `'Distribusi'` | `'Neraca'` | `'distribusi'` | `'neraca'` *(opsional, default `'distribusi'`)*.
- **Response JSON (`200 OK`, format `'DBF'` atau `'EXCEL'`):**
  - Menyertakan `preview_token` (UUID staging di session yang berlaku 2 jam agar tahap simpan tidak perlu mengunggah ulang berkas), `format` (`'DBF'`|`'EXCEL'`), `tahun`, `bulan`, `duplikasi_batch` (`{ "exists": true, "batch_id": ... }` atau `null`), `historical_monthly`, serta detail pada `data` (`total_baris`, `baris_valid`, `baris_invalid`, `total_nilai_usd_exact`, `total_berat_kg_exact`, `ringkasan_error`, `errors`, `preview_sample`). Pada DBF juga menyertakan `simulated_dashboard`.
- **Error (`422` / `403` / `413`):**
  - `422`: Kolom wajib tidak ditemukan, kode HS bukan HS8 resmi / placeholder HS2 (`010000`), kode negara tidak ditemukan pada Master Negara, pelabuhan `ambiguous`, atau format berkas tidak valid.
  - `403`: Bukan Super Admin.

#### `POST /upload-data/process`
- **Format Request (`multipart/form-data` atau JSON bila menggunakan `preview_token`):**
  - `excel_file_final`: File `.dbf`/`.xlsx`/`.xls` *(wajib bila `preview_token` tidak disertakan; jika menggunakan `preview_token`, pastikan `jenis_data_final` dan `sumber_data_final` cocok dengan sesi preview)*.
  - `preview_token`: string UUID hasil `POST /upload-data/preview` *(opsional)*.
  - `jenis_data_final`: `'Ekspor'` | `'Impor'` (wajib).
  - `sumber_data_final`: `'distribusi'` | `'neraca'` *(opsional, default `'distribusi'`)*.
  - `status_final`: `'PRIVATE'` (default) | `'RILIS'` *(selain `'PRIVATE'`/`'RILIS'` ditolak validasi `422`)*.
- **Response Sukses (`200 OK` JSON bila `expectsJson`/`ajax`):**
  - Jalur DBF: `{ "success": true, "message": "...", "data": { "batch_id": 92, "nama_file": "...", "sumber_data": "distribusi", "status": "PRIVATE", "total_transactions": 912, "total_nilai_juta_usd": ..., "total_berat_ribu_ton": ..., "unmapped_count": 0, "aggregation": {...} }, "redirect_url": "/manajemen-data" }`.
  - Jalur Excel: `{ "success": true, "message": "...", "data": { "batch_id": 93, "nama_file": "...", "ukuran_file": 0.12, "status": "PRIVATE", "total_transactions": 150 }, "redirect_url": "/manajemen-data" }`.
- **Error:** `422` (validasi DBF/token/status gagal atau duplikasi periode), `500` (gagal transaksi Excel; otomatis rollback + hapus berkas *orphan*), `403`.

#### `GET /upload-data/check-batch-status`
- **Parameter Query:** `sumber_data` (`distribusi`|`neraca`), `jenis_data` (`ekspor`|`impor`), `tahun` (YYYY), `bulan` (`1..12`).
- **Response JSON (`200 OK`):**
  - Belum ada / parameter invalid: `{ "success": true, "exists": false }`.
  - Sudah ada: `{ "success": true, "exists": true, "batch_id": 92, "status": "PRIVATE", "nama_file": "...", "total_transactions": 912, "total_nilai_juta_usd": 12.34, "uploaded_at": "2026-12-11 10:00:00" }`.

---

### 2.5. Manajemen Data Batch, Trash, & Ekspor Batch

| Method | URL | Name Route | Role | Tipe Response |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/manajemen-data` | `manajemen-data` | Auth (1, 2, 3) *(terfilter per role)* | Blade View (`manajemen-data`) |
| `GET` | `/manajemen-data/export-list` | `manajemen-data.export-list` | Auth (1, 2, 3) *(terfilter per role)* | Binary `.xlsx` |
| `GET` | `/manajemen-data/{batchId}` | `manajemen-data.show` | Auth (1, 2, 3) *(Role 2 hanya `RILIS`)* | Blade View (`pages.batch-detail`) |
| `GET` | `/manajemen-data/{batchId}/export` | `manajemen-data.export` | Auth (1, 2, 3) *(Role 2 hanya `RILIS`)* | Binary `.xlsx` |
| `POST` | `/manajemen-data/{batchId}/toggle-release` | `manajemen-data.toggle-release` | Super Admin (`1`) | **JSON** / Redirect |
| `POST` | `/manajemen-data/{batchId}/update` | `manajemen-data.update` | Super Admin (`1`) | **JSON** / Redirect |
| `POST` | `/manajemen-data/{batchId}/delete` | `manajemen-data.destroy` | Super Admin (`1`) | **JSON** / Redirect |
| `POST` | `/manajemen-data/bulk-delete` | `manajemen-data.bulk-delete` | Super Admin (`1`) | **JSON** / Redirect |
| `GET` | `/trash-data` | `trash-data` | Super Admin (`1`) | Blade View (`pages.trash-data`) |
| `POST` | `/manajemen-data/{batchId}/restore` | `manajemen-data.restore` | Super Admin (`1`) | **JSON** / Redirect |
| `POST` | `/trash-data/bulk-restore` | `trash-data.bulk-restore` | Super Admin (`1`) | **JSON** / Redirect |
| `POST` | `/manajemen-data/{batchId}/force-delete` | `manajemen-data.force-delete` | Super Admin (`1`) | **JSON** / Redirect |
| `POST` | `/trash-data/bulk-force-delete` | `trash-data.bulk-force-delete` | Super Admin (`1`) | **JSON** / Redirect |

**Kontrak JSON Aksi Manajemen Batch (`expectsJson()` / `X-Requested-With: XMLHttpRequest`):**
- `POST /manajemen-data/{batchId}/toggle-release`:
  - `200 OK`: `{ "success": true, "message": "...", "new_status": "RILIS"|"PRIVATE", "new_status_label": "Rilis"|"Private" }`.
  - `404` bila batch tidak ada; `422` bila berada di Trash; `403` non-Super Admin.
- `POST /manajemen-data/{batchId}/update`:
  - Body: `nama_file` (required, regex `^[^\/\\]+$`, tanpa `..`), `jenis_data` (`Ekspor`|`Impor`), `status` (nullable, `PRIVATE`|`RILIS`).
  - `200 OK`: `{ "success": true, "message": "...", "data": { "batch_id": 92, "nama_file": "...", "jenis_data": "Ekspor", "status": "PRIVATE" } }`.
- `POST /manajemen-data/{batchId}/delete` / `restore` / `force-delete`:
  - `200 OK`: `{ "success": true, "message": "..." }`.
- Endpoint `bulk-*` (`/manajemen-data/bulk-delete`, `/trash-data/bulk-restore`, `/trash-data/bulk-force-delete`):
  - Body: `{ "batch_ids": [10, 11] }` (`array`, `min:1`, `max:500`, `integer`).
  - Mengembalikan `processed_count`, `failed_count`, `processed_ids`, `failed_items`, dan status `422`/`404`/`409` bila `processed_count === 0`.

---

### 2.6. Komentar / Catatan Verifikasi Batch

| Method | URL | Name Route | Role | Tipe Response |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/comments/batch/{batchId}` | `comments.batch` | Super Admin (`1`), Viewer (`3`) | **JSON** daftar komentar batch |
| `POST` | `/comments` | `comments.store` | Super Admin (`1`), Viewer (`3`) | **JSON** `201 Created` |
| `DELETE` | `/comments/{commentId}` | `comments.destroy` | Super Admin (`1`), Pemilik Viewer (`3`) | **JSON** `200 OK` |

**Contoh Response Aktual `GET /comments/batch/{batchId}` (`CommentController::getByBatch`):**
```json
{
    "success": true,
    "data": [
        {
            "comment_id": 1,
            "batch_id": 66,
            "komentar": "Catatan verifikasi nilai periode berjalan.",
            "created_at": "2026-12-11 10:15:00",
            "user_id": 3,
            "user_name": "Viewer Eksekutif",
            "nama_role": "Viewer Eksekutif"
        }
    ]
}
```
- **Catatan Penting**: Bentuk JSON komentar **flat** (`user_id`, `user_name`, `nama_role`), **bukan** objek bersarang `user: { ... }`. Role 2 (`Pegawai BPS`) ditolak `403` bahkan jika batch berstatus `RILIS`. Viewer Eksekutif ditolak `403` jika batch berada di Trash atau berstatus di luar `RILIS`/`PRIVATE`.

---

### 2.7. Endpoint Statistik Sekunder & Audit Trail

| Method | URL | Name Route | Role | Status / Catatan Penting |
| :--- | :--- | :--- | :--- | :--- |
| `GET` | `/analisis-perdagangan` | `analisis-perdagangan` | Auth (1, 2, 3) | Blade View |
| `GET` | `/analisis-perdagangan/data` | `analisis-perdagangan.data` | Auth (1, 2, 3) | **JSON** (`distribusi` & `RILIS` only; param: `tahun`, `jenis`) |
| `GET` | `/distribusi/metrics` | `distribusi.metrics` | Auth (1, 2, 3) | **JSON** (`RILIS` only; param: `tahun`, `bulan`) |
| `GET` | `/neraca/metrics` | `neraca.metrics` | Auth (1, 2, 3) | **JSON** (`RILIS` only; param: `tahun`) |
| `GET` | `/activity-logs` | `activity-logs` | Super Admin (`1`) | Blade View (`302` ke `/dashboard` utk Role 3; `403` utk Role 2) |

---

## 3. Relasi Model Aktual (`app/Models/*`)

- `User`: `belongsTo(Role)`, `hasMany(ActivityLog)`, `hasMany(Comment)`, `hasMany(DataBatch, 'uploaded_by')`, `hasMany(DataBatch, 'released_by')`.
- `DataBatch` (`batch_id`): `belongsTo(User, 'uploaded_by')`, `belongsTo(User, 'released_by')`, `hasMany(DistribusiTransaction)`, `hasMany(NeracaTransaction)`, `hasMany(Comment)`, scope `rilis()`, scope `visibleForUser(?User)`.
- `DistribusiTransaction` (`transaction_id`, `distribusi_transactions`): `belongsTo(DataBatch)`, `belongsTo(MasterHs)`, `belongsTo(MasterNegara)`, `belongsTo(MasterProvinsi)`, `belongsTo(MasterKabkota)`, `belongsTo(MasterPelabuhan)`.
- `NeracaTransaction` (`transaction_id`, `neraca_transactions`): relasi dimensi identik dengan `DistribusiTransaction`, tetapi **`hs_id`, `kabkota_id`, dan `pelabuhan_id` bersifat nullable** (`hs_code_raw`, `hs_desc_raw`, `mapping_status`, `kode_kppbc`, `nama_kppbc`).
- Master referensi: `MasterProvinsi`, `MasterKabkota`, `MasterPelabuhan` (`kabkota_id` nullable, `kode_provinsi`, `kode_bps_5`, `kode_bps_3`, `un_locode`, `moda`), `MasterNegara` (`kode_negara`, `kode_2`), `MasterHs` (`is_placeholder`), `MasterWilayahBps`, `MasterHsMapping`.

---

## 4. Endpoint Belum Tersedia atau Belum Konsisten (Gap Integrasi)

1. **Belum Ada Endpoint JSON Opsi Filter & Master Referensi (`GET /dashboard/filter-options` / `GET /master/*`):**
   - Daftar `years`, `komoditis`, `kabkotas`, `kabkotas_by_jenis`, `negaras`, `pelabuhans`, dan `migas_options` saat ini hanya dikirim sebagai variabel Blade pada `GET /dashboard` dan `GET /filtering-data` melalui `StatisticsCalculationService::getAvailableFilterOptions()`. Frontend SPA atau komponen dinamis belum memiliki API JSON untuk memuat ulang opsi filter secara terpisah (mis. setelah unggah/rilis batch baru tanpa reload halaman).
2. **Belum Ada Endpoint JSON Daftar Batch / Status Batch Lengkap (`GET /manajemen-data/list` atau `GET /batches`):**
   - `GET /manajemen-data` mengembalikan Blade HTML. Untuk JSON, saat ini hanya tersedia `GET /upload-data/check-batch-status` (khusus Super Admin dan hanya memeriksa satu periode `sumber_data + jenis_data + tahun + bulan`).
3. **Inkonsistensi Visibilitas Role pada Endpoint Metrik Sekunder:**
   - `/dashboard/data`, `/dashboard/metrics`, dan `/filtering-data/query` menghormati visibilitas `RILIS + PRIVATE` untuk Super Admin & Viewer Eksekutif.
   - Sebaliknya, `GET /analisis-perdagangan/data`, `GET /distribusi/metrics`, dan `GET /neraca/metrics` masih mengunci query hanya ke status `RILIS`, serta tidak mendukung seluruh dimensi filter (komoditas, kab/kota, pelabuhan, negara, migas). **Disarankan frontend memakai `GET /dashboard/data` sebagai sumber tunggal.**
4. **Inkonsistensi Endpoint Excel Neraca (`POST /neraca/upload/preview` vs `POST /upload-data/process`):**
   - `NeracaController::previewUpload()` (`file`, `source_type`) dan `paginatedPreview()` hanya membaca/pratinjau Excel Neraca berbasis streaming (`RawDataEkspor` / `RawDataImpor`), tanpa endpoint `store/process` tersendiri di `NeracaController`. Proses simpan DBF & Excel umum masuk melalui `POST /upload-data/process`.
5. **Belum Ada Endpoint JSON Profil Pengguna Aktif (`/me` atau `/auth/user`):**
   - Identitas & `role_id` pengguna aktif saat ini dibaca dari Blade/session server (`Auth::user()`).
6. **Inkonsistensi Penanganan Error Format HTML vs JSON pada Route Tertentu:**
   - `GET /dashboard/export/pdf`, `GET /dashboard/export/excel`, `GET /manajemen-data/{batchId}`, dan `GET /manajemen-data/{batchId}/export` memanggil `abort(403/404/422)` yang menghasilkan halaman HTML (kecuali request menyertakan `Accept: application/json`).
   - `POST /login` & `POST /logout` selalu mengembalikan `302 Redirect`, bukan JSON.

---

## 5. Catatan Integrasi & Potensi Kendala Teknis Frontend

1. **Jangan Menggabungkan Angka Distribusi dan Neraca:** Frontend wajib menjaga switcher `tipe_sumber` (`distribusi` vs `neraca`) tetap eksplisit dan tidak menjumlahkan nilai kedua sumber.
2. **Penanganan Nilai Pertumbuhan `null`:** Pada `summary`, `growth_highlights`, dan `period_analysis`, bila data pembanding belum tersedia atau penyebut `<= 0`, backend mengembalikan `null` (`available: false`, `direction: "unavailable"`). Jangan ubah `null` menjadi `0` atau `0%`; tampilkan `"—"` beserta `comparison_period` dan `status_text`.
3. **Presisi Angka Besar (`DECIMAL(20,6)`):** Pada `filtering-data/query` dan `upload-data/preview`, gunakan field `*_exact` (`total_nilai_fob_exact`, `total_berat_netto_exact`, `nilai`, `berat` bertipe string) bila memerlukan perhitungan lanjutan tanpa *floating-point drift*.
4. **Filter Kabupaten/Kota pada Sumber Neraca & Data "Daerah Lain":**
   - Untuk **Neraca Impor**, `kabkota_id` selalu `NULL` (berbasis KPPBC, bukan kab/kota). Frontend perlu menyembunyikan/menonaktifkan dropdown `kabkota_id` saat `tipe_sumber=neraca` dan `jenis=Impor` (atau menyesuaikan `kabkotas_by_jenis` dari backend).
   - Pada `kabkota_distribusi` (Tab 3 Peta Leaflet), transaksi dengan `kabkota_id = NULL` (termasuk `PROVORIG = 1400` pada Neraca Ekspor) dikelompokkan sebagai `'Daerah Lain'` — frontend tidak boleh memetakan `'Daerah Lain'` sebagai marker kota Pekanbaru.
5. **Upload Staging Token (`preview_token`):** Simpan `preview_token` dari `POST /upload-data/preview` dan kirimkan bersama `jenis_data_final`, `sumber_data_final`, dan `status_final` saat memanggil `POST /upload-data/process` agar berkas berukuran hingga 50 MB tidak diunggah ulang. Pastikan parameter `jenis_data_final` dan `sumber_data_final` tidak berubah di antara tahap preview dan process (jika berubah, lakukan preview ulang).
6. **Ketidaksinkronan Kolom Master Operasional Sebelum Migrasi Tahap 1 & Sync Tahap 3:** Database operasional MySQL `sidatex` **belum dimigrasikan** ke skema Tahap 1 dan belum disinkronkan (`MasterDataSyncService` Tahap 3). Selama migrasi belum dijalankan, jangan mengasumsikan kolom baru (`master_pelabuhan.kode_bps_5`, `kode_bps_3`, `kode_provinsi`, `master_negara.kode_2`, `master_hs.is_placeholder`) sudah ada di MySQL runtime. Backend `MasterLookupService` sudah memiliki guard kompatibilitas `Schema::hasColumn` untuk kondisi transisi ini.
