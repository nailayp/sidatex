# Kamus Data Basis Data (Database Dictionary) — SIDATEX

**Database:** MySQL 8 (`sidatex`, Engine `InnoDB`, Collation `utf8mb4_unicode_ci`)
**Sumber Audit:** Kueri langsung *read-only* `information_schema` & 36 berkas migrasi di `database/migrations/`
**Ringkasan Skema Aktual:** **28 tabel**, **275 kolom**, **36 foreign key**, **107 indeks**

> [!NOTE]
> Dokumen ini hanya memuat struktur skema, tipe data, kunci, relasi, dan kegunaan fungsional tiap tabel tanpa menyertakan data pribadi pengguna, hash password, credential, maupun isi transaksi aktual.

---

## 1. Pengelompokan Tabel

| Kelompok | Daftar Tabel | Jumlah |
|---|---|---:|
| **A. Autentikasi & Hak Akses** | `roles`, `users`, `password_reset_tokens`, `sessions` | 4 |
| **B. Master Data Referensi BPS** | `master_provinsi`, `master_kabkota`, `master_pelabuhan`, `master_wilayah_bps`, `master_negara`, `master_hs`, `master_hs_mappings` | 7 |
| **C. Operasional Batch & Transaksi** | `data_batches`, `distribusi_transactions`, `neraca_transactions`, `transactions` *(legacy)* | 4 |
| **D. Data Mart & Indikator BRS** | `monthly_trade_summaries`, `monthly_origin_trade_summaries`, `brs_indicator_summaries`, `brs_release_metadata` | 4 |
| **E. Tata Kelola, Komentar & Audit** | `comments`, `activity_logs`, `trash` | 3 |
| **F. Infrastruktur Laravel** | `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations` | 6 |

---

## 2. Kamus Rinci Seluruh Tabel Aktual (28 Tabel)

### A. Autentikasi & Hak Akses

#### 1. `roles`
**Fungsi:** Menyimpan daftar peran resmi akses pengguna (`1 = Super Admin`, `2 = Pegawai`, `3 = Viewer Eksekutif`).
- **Primary Key:** `role_id`
- **Unique Index:** `roles_nama_role_unique` (`nama_role`)

| Kolom | Tipe Data | Null | Default | Kunci / Ekstra | Keterangan |
|---|---|---|---|---|---|
| `role_id` | `int unsigned` | NO | `NULL` | `PRI`, `auto_increment` | ID peran |
| `nama_role` | `varchar(50)` | NO | `NULL` | `UNI` | Nama peran resmi |

#### 2. `users`
**Fungsi:** Menyimpan akun pengguna SIDATEX (autentikasi lokal dan persiapan atribut sinkronisasi SSO BPS).
- **Primary Key:** `id`
- **Foreign Key:** `users_role_id_foreign` (`role_id` → `roles.role_id`, `ON UPDATE NO ACTION`, `ON DELETE SET NULL`)
- **Unique / Index:** `users_email_unique` (`email`), `users_nip_unique` (`nip`), `users_sso_id_unique` (`sso_id`), `users_username_unique` (`username`), `users_role_id_foreign` (`role_id`)

| Kolom | Tipe Data | Null | Default | Kunci / Ekstra |
|---|---|---|---|---|
| `id` | `int unsigned` | NO | `NULL` | `PRI`, `auto_increment` |
| `name` | `varchar(255)` | NO | `NULL` | — |
| `email` | `varchar(255)` | NO | `NULL` | `UNI` |
| `email_verified_at` | `timestamp` | YES | `NULL` | — |
| `password` | `varchar(255)` | NO | `NULL` | Disembunyikan pada serialisasi model |
| `remember_token` | `varchar(100)` | YES | `NULL` | — |
| `created_at` | `timestamp` | YES | `NULL` | — |
| `updated_at` | `timestamp` | YES | `NULL` | — |
| `role_id` | `int unsigned` | YES | `NULL` | `MUL` (`FK -> roles.role_id`) |
| `nip` | `varchar(30)` | YES | `NULL` | `UNI` |
| `nama` | `varchar(255)` | YES | `NULL` | — |
| `username` | `varchar(255)` | YES | `NULL` | `UNI` |
| `sso_id` | `varchar(100)` | YES | `NULL` | `UNI` |
| `auth_provider` | `varchar(30)` | NO | `local` | — |
| `sso_synced_at` | `timestamp` | YES | `NULL` | — |
| `is_active` | `tinyint(1)` | NO | `1` | Flag status aktif akun |

#### 3. `password_reset_tokens`
**Fungsi:** Penyimpanan standar token reset kata sandi Laravel.
- **Primary Key:** `email`

| Kolom | Tipe Data | Null | Default | Kunci |
|---|---|---|---|---|
| `email` | `varchar(255)` | NO | `NULL` | `PRI` |
| `token` | `varchar(255)` | NO | `NULL` | — |
| `created_at` | `timestamp` | YES | `NULL` | — |

#### 4. `sessions`
**Fungsi:** Penyimpanan sesi pengguna ketika `SESSION_DRIVER=database`.
- **Primary Key:** `id`
- **Index:** `sessions_user_id_index` (`user_id`), `sessions_last_activity_index` (`last_activity`)

| Kolom | Tipe Data | Null | Default | Kunci |
|---|---|---|---|---|
| `id` | `varchar(255)` | NO | `NULL` | `PRI` |
| `user_id` | `int unsigned` | YES | `NULL` | `MUL` |
| `ip_address` | `varchar(45)` | YES | `NULL` | — |
| `user_agent` | `text` | YES | `NULL` | — |
| `payload` | `longtext` | NO | `NULL` | — |
| `last_activity` | `int` | NO | `NULL` | `MUL` |

---

### B. Master Data Referensi BPS

#### 5. `master_provinsi`
**Fungsi:** Referensi 34 provinsi resmi Indonesia beserta kode 2 digit BPS (`14` = Riau).
- **Primary Key:** `provinsi_id`
- **Unique Index:** `master_provinsi_kode_provinsi_unique` (`kode_provinsi`)

| Kolom | Tipe Data | Null | Default | Kunci / Ekstra |
|---|---|---|---|---|
| `provinsi_id` | `int unsigned` | NO | `NULL` | `PRI`, `auto_increment` |
| `kode_provinsi` | `varchar(2)` | NO | `NULL` | `UNI` |
| `nama_provinsi` | `varchar(255)` | NO | `NULL` | — |

#### 6. `master_kabkota`
**Fungsi:** Referensi 12 kabupaten/kota resmi di Provinsi Riau (`1401` s.d. `1472`).
- **Primary Key:** `kabkota_id`
- **Foreign Key:** `master_kabkota_provinsi_id_foreign` (`provinsi_id` → `master_provinsi.provinsi_id`, `ON UPDATE CASCADE`, `ON DELETE RESTRICT`)
- **Unique / Index:** `master_kabkota_kode_kabkota_unique` (`kode_kabkota`), `master_kabkota_provinsi_id_foreign` (`provinsi_id`)

| Kolom | Tipe Data | Null | Default | Kunci / Ekstra |
|---|---|---|---|---|
| `kabkota_id` | `int unsigned` | NO | `NULL` | `PRI`, `auto_increment` |
| `provinsi_id` | `int unsigned` | NO | `NULL` | `MUL` |
| `kode_kabkota` | `varchar(4)` | NO | `NULL` | `UNI` |
| `nama_kabkota` | `varchar(255)` | NO | `NULL` | — |

#### 7. `master_pelabuhan`
**Fungsi:** Referensi pelabuhan muat/bongkar ekspor-impor beserta kode pelabuhan BPS (3 & 5 digit), kode UN/LOCODE, moda transportasi, dan relasi opsional ke `master_kabkota` (`NULL` untuk pelabuhan nasional di luar Provinsi Riau).
- **Primary Key:** `pelabuhan_id`
- **Foreign Key:** `master_pelabuhan_kabkota_id_foreign` (`kabkota_id` → `master_kabkota.kabkota_id`, `ON UPDATE CASCADE`, `ON DELETE RESTRICT`)
- **Unique / Index:** `master_pelabuhan_un_locode_unique` (`un_locode`), `master_pelabuhan_kabkota_id_foreign` (`kabkota_id`), `master_pelabuhan_kode_provinsi_index` (`kode_provinsi`), `master_pelabuhan_kode_pelabuhan_index` (`kode_pelabuhan`), `master_pelabuhan_kode_bps_5_index` (`kode_bps_5`), `master_pelabuhan_kode_bps_3_index` (`kode_bps_3`)

| Kolom | Tipe Data | Null | Default | Kunci / Ekstra |
|---|---|---|---|---|
| `pelabuhan_id` | `int unsigned` | NO | `NULL` | `PRI`, `auto_increment` |
| `kabkota_id` | `int unsigned` | YES | `NULL` | `MUL` (`NULL` untuk luar Riau) |
| `kode_provinsi` | `varchar(2)` | YES | `NULL` | `MUL` |
| `kode_pelabuhan` | `varchar(30)` | NO | `NULL` | `MUL` (mempertahankan variasi kode seperti `243.a`) |
| `kode_bps_5` | `varchar(10)` | YES | `NULL` | `MUL` |
| `kode_bps_3` | `varchar(10)` | YES | `NULL` | `MUL` |
| `un_locode` | `varchar(10)` | YES | `NULL` | `UNI` (mis. `IDDUM`, `IDPER`, `IDPWG`) |
| `kode_kab` | `varchar(10)` | YES | `NULL` | — |
| `moda` | `varchar(5)` | YES | `NULL` | — |
| `nama_pelabuhan` | `varchar(255)` | NO | `NULL` | — |

#### 8. `master_wilayah_bps`
**Fungsi:** Referensi kode wilayah BPS 4 digit (kabupaten/kota Riau, agregat `1400`, serta wilayah luar Riau yang terverifikasi untuk pencocokan `PROVORIG`).
- **Primary Key:** `kode_wilayah` *(natural key, non auto-increment)*
- **Index:** `master_wilayah_bps_kode_provinsi_is_riau_index` (`kode_provinsi`, `is_riau`)

| Kolom | Tipe Data | Null | Default | Kunci |
|---|---|---|---|---|
| `kode_wilayah` | `varchar(10)` | NO | `NULL` | `PRI` |
| `nama_wilayah` | `varchar(100)` | NO | `NULL` | — |
| `level` | `int` | NO | `NULL` | — |
| `kode_provinsi` | `varchar(10)` | YES | `NULL` | `MUL` |
| `is_riau` | `tinyint(1)` | NO | `0` | — |
| `created_at` | `timestamp` | YES | `NULL` | — |
| `updated_at` | `timestamp` | YES | `NULL` | — |

#### 9. `master_negara`
**Fungsi:** Referensi negara tujuan/asal perdagangan luar negeri beserta kode BPS dan kode ISO-2 (`kode_2`).
- **Primary Key:** `negara_id`
- **Unique Index:** `master_negara_kode_negara_unique` (`kode_negara`), `master_negara_kode_2_unique` (`kode_2`)

| Kolom | Tipe Data | Null | Default | Kunci / Ekstra |
|---|---|---|---|---|
| `negara_id` | `int unsigned` | NO | `NULL` | `PRI`, `auto_increment` |
| `kode_negara` | `varchar(20)` | NO | `NULL` | `UNI` |
| `kode_2` | `varchar(2)` | YES | `NULL` | `UNI` |
| `nama_negara` | `varchar(255)` | NO | `NULL` | — |
| `nation` | `varchar(255)` | YES | `NULL` | Nama Inggris/internasional negara |

#### 10. `master_hs`
**Fungsi:** Referensi kode Harmonized System (HS 2022 8-digit dan placeholder HS6) beserta atribut resmi BPS (`oilgrp_code` sebagai *Single Source of Truth* klasifikasi Migas/Non-Migas, sektor, BEC, komoditi, KBLI, SITC, dan kode HS 2017).
- **Primary Key:** `hs_id`
- **Unique / Index:** `master_hs_hs_code_unique` (`hs_code`), `master_hs_is_placeholder_index` (`is_placeholder`), `master_hs_hs17_index` (`hs17`)

| Kolom | Tipe Data | Null | Default | Kunci / Ekstra |
|---|---|---|---|---|
| `hs_id` | `int unsigned` | NO | `NULL` | `PRI`, `auto_increment` |
| `hs_code` | `varchar(20)` | NO | `NULL` | `UNI` |
| `is_placeholder` | `tinyint(1)` | NO | `0` | `MUL` (`1` = placeholder HS6) |
| `hs2` | `varchar(10)` | YES | `NULL` | Bab HS 2 digit |
| `hs2_desc` | `varchar(255)` | YES | `NULL` | — |
| `bec_code` | `varchar(20)` | YES | `NULL` | — |
| `bec_desc` | `varchar(255)` | YES | `NULL` | — |
| `oilgrp_code` | `int` | YES | `NULL` | `1` = Migas, `0` = Non-Migas, `NULL` = Unclassified |
| `oilgrp_desc` | `varchar(20)` | YES | `NULL` | — |
| `sektor_code` | `int` | YES | `NULL` | — |
| `sektor` | `varchar(255)` | YES | `NULL` | — |
| `commgrp_code` | `varchar(20)` | YES | `NULL` | — |
| `commgrp_desc` | `varchar(255)` | YES | `NULL` | — |
| `comm_code` | `varchar(20)` | YES | `NULL` | — |
| `comm_desc` | `varchar(255)` | YES | `NULL` | — |
| `kbli2015` | `varchar(20)` | YES | `NULL` | — |
| `desk_kbli20` | `varchar(255)` | YES | `NULL` | — |
| `sitc_code` | `varchar(10)` | YES | `NULL` | — |
| `hs_desc` | `text` | YES | `NULL` | — |
| `hs17` | `varchar(8)` | YES | `NULL` | `MUL` |

#### 11. `master_hs_mappings`
**Fungsi:** Tabel korespondensi kode HS 2022 (`hs22`) ke HS 2017 (`hs17`).
- **Primary Key:** `mapping_id`
- **Unique / Index:** `master_hs_mappings_hs22_hs17_unique` (`hs22`, `hs17`), `master_hs_mappings_hs22_index` (`hs22`), `master_hs_mappings_hs17_index` (`hs17`)

| Kolom | Tipe Data | Null | Default | Kunci / Ekstra |
|---|---|---|---|---|
| `mapping_id` | `int unsigned` | NO | `NULL` | `PRI`, `auto_increment` |
| `hs22` | `varchar(8)` | NO | `NULL` | `MUL` |
| `hs17` | `varchar(8)` | NO | `NULL` | `MUL` |
| `created_at` | `timestamp` | YES | `NULL` | — |
| `updated_at` | `timestamp` | YES | `NULL` | — |

---

### C. Operasional Batch & Transaksi

#### 12. `data_batches`
**Fungsi:** Tabel induk (*header*) untuk setiap berkas unggahan data Ekspor/Impor beserta metodologi (`distribusi`/`neraca`), periode, ukuran berkas, dan status publikasi (`PRIVATE`/`RILIS`).
- **Primary Key:** `batch_id`
- **Foreign Key:**
  - `data_batches_uploaded_by_foreign` (`uploaded_by` → `users.id`, `ON DELETE RESTRICT`)
  - `data_batches_released_by_foreign` (`released_by` → `users.id`, `ON DELETE SET NULL`)
- **Index:** `data_batches_uploaded_by_foreign` (`uploaded_by`), `data_batches_released_by_foreign` (`released_by`)

| Kolom | Tipe Data | Null | Default | Kunci / Ekstra |
|---|---|---|---|---|
| `batch_id` | `int unsigned` | NO | `NULL` | `PRI`, `auto_increment` |
| `nama_file` | `varchar(255)` | NO | `NULL` | — |
| `jenis_data` | `varchar(20)` | NO | `NULL` | `Ekspor` / `Impor` |
| `periode_tahun` | `varchar(4)` | YES | `NULL` | Tahun 4 digit (`YYYY`), `NULL` jika multi-periode |
| `periode_bulan` | `varchar(2)` | YES | `NULL` | Bulan 2 digit (`01`–`12`), `NULL` jika multi-periode |
| `tipe_sumber` | `varchar(20)` | NO | `distribusi` | `distribusi` / `neraca` |
| `ukuran_file` | `decimal(8,2)` | YES | `NULL` | Ukuran dalam MB |
| `status` | `varchar(20)` | NO | `PRIVATE` | `PRIVATE` atau `RILIS` |
| `uploaded_by` | `int unsigned` | NO | `NULL` | `MUL` (`FK -> users.id`) |
| `uploaded_at` | `timestamp` | NO | `CURRENT_TIMESTAMP` | `DEFAULT_GENERATED` |
| `released_by` | `int unsigned` | YES | `NULL` | `MUL` (`FK -> users.id`) |
| `released_at` | `timestamp` | YES | `NULL` | — |
| `created_at` | `timestamp` | YES | `NULL` | — |
| `updated_at` | `timestamp` | YES | `NULL` | — |

#### 13. `distribusi_transactions`
**Fungsi:** Menyimpan seluruh baris transaksi terisolasi untuk metodologi **Distribusi** (sumber DBF maupun Excel `.xlsx`).
- **Primary Key:** `transaction_id`
- **Foreign Key:**
  - `dist_tx_batch_id_fk` (`batch_id` → `data_batches.batch_id`, `ON DELETE CASCADE`)
  - `dist_tx_hs_id_fk` (`hs_id` → `master_hs.hs_id`, `ON DELETE RESTRICT`)
  - `dist_tx_negara_id_fk` (`negara_id` → `master_negara.negara_id`, `ON DELETE RESTRICT`)
  - `dist_tx_provinsi_id_fk` (`provinsi_id` → `master_provinsi.provinsi_id`, `ON DELETE RESTRICT`)
  - `dist_tx_kabkota_id_fk` (`kabkota_id` → `master_kabkota.kabkota_id`, `ON DELETE RESTRICT`)
  - `dist_tx_pelabuhan_id_fk` (`pelabuhan_id` → `master_pelabuhan.pelabuhan_id`, `ON DELETE RESTRICT`)
- **Index:** 6 indeks FK + `dist_tx_period_idx` (`tahun`, `bulan`, `jenis_transaksi`)

| Kolom | Tipe Data | Null | Default | Kunci / Ekstra |
|---|---|---|---|---|
| `transaction_id` | `int unsigned` | NO | `NULL` | `PRI`, `auto_increment` |
| `batch_id` | `int unsigned` | NO | `NULL` | `MUL` |
| `hs_id` | `int unsigned` | NO | `NULL` | `MUL` |
| `negara_id` | `int unsigned` | NO | `NULL` | `MUL` |
| `provinsi_id` | `int unsigned` | NO | `NULL` | `MUL` (dari `PROVPOD`/provinsi muat) |
| `kabkota_id` | `int unsigned` | YES | `NULL` | `MUL` (`NULL` untuk `1400`/luar Riau) |
| `provorig` | `varchar(10)` | YES | `NULL` | Kode wilayah asal komoditas 4 digit |
| `pelabuhan_id` | `int unsigned` | YES | `NULL` | `MUL` |
| `jenis_transaksi` | `varchar(20)` | NO | `NULL` | `Ekspor` / `Impor` |
| `tipe_sumber` | `varchar(20)` | NO | `distribusi` | — |
| `bulan` | `varchar(2)` | NO | `NULL` | `01`–`12` |
| `tahun` | `varchar(4)` | NO | `NULL` | `MUL` (`YYYY`) |
| `berat` | `decimal(20,6)` | NO | `0.000000` | Berat bersih (kg) |
| `nilai` | `decimal(20,6)` | NO | `0.000000` | Nilai FOB/CIF (US\$) |
| `created_at` | `timestamp` | YES | `NULL` | — |
| `updated_at` | `timestamp` | YES | `NULL` | — |

#### 14. `neraca_transactions`
**Fungsi:** Menyimpan seluruh baris transaksi terisolasi untuk metodologi **Neraca Perdagangan** (`hs_id` boleh `NULL` jika kode HS belum terpetakan, dengan audit trail `hs_code_raw`, `mapping_status`, dan KPPBC).
- **Primary Key:** `transaction_id`
- **Foreign Key:**
  - `neraca_tx_batch_id_fk` (`batch_id` → `data_batches.batch_id`, `ON DELETE CASCADE`)
  - `neraca_tx_hs_id_fk` (`hs_id` → `master_hs.hs_id`, `ON DELETE RESTRICT`)
  - `neraca_tx_negara_id_fk` (`negara_id` → `master_negara.negara_id`, `ON DELETE RESTRICT`)
  - `neraca_tx_provinsi_id_fk` (`provinsi_id` → `master_provinsi.provinsi_id`, `ON DELETE RESTRICT`)
  - `neraca_tx_kabkota_id_fk` (`kabkota_id` → `master_kabkota.kabkota_id`, `ON DELETE RESTRICT`)
  - `neraca_tx_pelabuhan_id_fk` (`pelabuhan_id` → `master_pelabuhan.pelabuhan_id`, `ON DELETE RESTRICT`)
- **Index:** 6 indeks FK + `neraca_tx_period_idx` (`tahun`, `bulan`, `jenis_transaksi`) + `neraca_tx_hs_raw_idx` (`hs_code_raw`, `mapping_status`)

| Kolom | Tipe Data | Null | Default | Kunci / Ekstra |
|---|---|---|---|---|
| `transaction_id` | `int unsigned` | NO | `NULL` | `PRI`, `auto_increment` |
| `batch_id` | `int unsigned` | NO | `NULL` | `MUL` |
| `hs_id` | `int unsigned` | YES | `NULL` | `MUL` |
| `hs_code_raw` | `varchar(20)` | NO | `NULL` | `MUL` |
| `hs_desc_raw` | `varchar(255)` | YES | `NULL` | — |
| `mapping_status` | `varchar(20)` | NO | `mapped` | `mapped` / `unmapped` |
| `negara_id` | `int unsigned` | NO | `NULL` | `MUL` |
| `provinsi_id` | `int unsigned` | NO | `NULL` | `MUL` |
| `kabkota_id` | `int unsigned` | YES | `NULL` | `MUL` |
| `pelabuhan_id` | `int unsigned` | YES | `NULL` | `MUL` |
| `kode_kppbc` | `varchar(10)` | YES | `NULL` | Kode KPPBC Bea Cukai |
| `nama_kppbc` | `varchar(100)` | YES | `NULL` | — |
| `jenis_transaksi` | `varchar(20)` | NO | `NULL` | `Ekspor` / `Impor` |
| `tipe_sumber` | `varchar(20)` | NO | `neraca` | — |
| `bulan` | `varchar(2)` | NO | `NULL` | `01`–`12` |
| `tahun` | `varchar(4)` | NO | `NULL` | `MUL` (`YYYY`) |
| `berat` | `decimal(20,6)` | NO | `0.000000` | Berat bersih (kg) |
| `nilai` | `decimal(20,6)` | NO | `0.000000` | Nilai FOB/CIF (US\$) |
| `created_at` | `timestamp` | YES | `NULL` | — |
| `updated_at` | `timestamp` | YES | `NULL` | — |

#### 15. `transactions` *(Tabel Legacy / Pra-Pemisahan)*
**Fungsi:** Tabel transaksi gabungan lama sebelum pemisahan penuh ke `distribusi_transactions` dan `neraca_transactions` pada migrasi `2026_11_13_000001`. Dipertahankan di skema demi kompatibilitas historis; operasi aktif memakai dua tabel terpisah.
- **Primary Key:** `transaction_id`
- **Foreign Key:** 6 FK (`batch_id` cascade, `hs_id`/`negara_id`/`provinsi_id`/`kabkota_id`/`pelabuhan_id` restrict)

| Kolom Kunci & Tipe |
|---|
| `transaction_id` (`int unsigned`, PRI), `batch_id`, `hs_id`, `negara_id`, `provinsi_id`, `kabkota_id` (NULL), `provorig` (`varchar(10)`, NULL), `pelabuhan_id` (NULL), `jenis_transaksi` (`varchar(20)`), `tipe_sumber` (`varchar(20)`, DEF `distribusi`), `bulan` (`varchar(2)`), `tahun` (`varchar(4)`), `berat` (`decimal(20,3)`), `nilai` (`decimal(20,2)`), `created_at`, `updated_at` |

---

### D. Data Mart & Indikator BRS

#### 16. `monthly_trade_summaries`
**Fungsi:** Data mart granular **Tier 1** (OLAP cube 8 dimensi) untuk mempercepat query Dashboard pada jutaan kombinasi HS × Negara × Provinsi × Pelabuhan × Jenis × Periode.
- **Primary Key:** `summary_id`
- **Foreign Key:** `batch_id` (`ON DELETE CASCADE`), `hs_id` (`ON DELETE RESTRICT`), `negara_id` (`ON DELETE RESTRICT`), `provinsi_id` (`ON DELETE RESTRICT`), `pelabuhan_id` (`ON DELETE SET NULL`)
- **Unique Index:** `uq_mts_8_dimensi` (`tipe_sumber`, `hs_id`, `negara_id`, `provinsi_id`, `pelabuhan_key`, `jenis_transaksi`, `bulan`, `tahun`)
- **Index Pendukung:** `idx_mts_hs_id`, `idx_mts_pel_periode`, `idx_mts_periode_jenis`, `idx_mts_prov_periode`, `idx_mts_vis_period`, FK indexes.

| Kolom | Tipe Data | Null | Default | Kunci / Ekstra |
|---|---|---|---|---|
| `summary_id` | `int unsigned` | NO | `NULL` | `PRI`, `auto_increment` |
| `batch_id` | `int unsigned` | YES | `NULL` | `MUL` (`NULL` untuk baris historis sebelum backfill) |
| `status_visibilitas` | `varchar(20)` | NO | `PRIVATE` | `MUL` (`PRIVATE` / `RILIS`) |
| `hs_id` | `int unsigned` | YES | `NULL` | `MUL` |
| `negara_id` | `int unsigned` | NO | `NULL` | `MUL` |
| `provinsi_id` | `int unsigned` | NO | `NULL` | `MUL` |
| `pelabuhan_id` | `int unsigned` | YES | `NULL` | `MUL` |
| `pelabuhan_key` | `int unsigned` | NO | `0` | Kunci non-null `COALESCE(pelabuhan_id, 0)` |
| `jenis_transaksi` | `varchar(20)` | NO | `NULL` | — |
| `tipe_sumber` | `varchar(20)` | NO | `distribusi` | `MUL` |
| `bulan` | `varchar(2)` | NO | `NULL` | — |
| `hs2` | `varchar(2)` | YES | `UN` | — |
| `hs_code_raw` | `varchar(20)` | YES | `NULL` | — |
| `mapping_status` | `varchar(20)` | NO | `mapped` | — |
| `is_migas` | `tinyint(1)` | NO | `0` | Mengikuti `HsMigasClassifier` |
| `sektor` | `varchar(50)` | YES | `NULL` | — |
| `bec_category` | `varchar(50)` | YES | `NULL` | — |
| `provorig_key` | `varchar(10)` | NO | `''` | — |
| `tahun` | `varchar(4)` | NO | `NULL` | `MUL` |
| `total_berat` | `decimal(20,6)` | NO | `0.000000` | — |
| `total_nilai` | `decimal(20,6)` | NO | `0.000000` | — |
| `jumlah_transaksi` | `int unsigned` | NO | `0` | — |
| `created_at` / `updated_at` | `timestamp` | YES | `NULL` | — |

#### 17. `monthly_origin_trade_summaries`
**Fungsi:** Data mart ringkasan perdagangan bulanan menurut wilayah asal komoditas (`provorig` 4 digit) khusus batch **Distribusi `RILIS`**.
- **Primary Key:** `summary_id`
- **Foreign Key:** Tidak ada FK tabel langsung (agregat terkelola oleh `BrsAggregationService`).
- **Unique Index:** `unique_origin_summary_fixed` (`tahun`, `bulan`, `jenis_transaksi`, `provorig`, `hs2`, `sektor`, `is_migas`)
- **Index:** `monthly_origin_trade_summaries_provorig_index`, `monthly_origin_trade_summaries_hs2_index`, `monthly_origin_trade_summaries_sektor_index`, `monthly_origin_trade_summaries_is_migas_index`.

| Kolom | Tipe Data | Null | Default | Kunci / Ekstra |
|---|---|---|---|---|
| `summary_id` | `int unsigned` | NO | `NULL` | `PRI`, `auto_increment` |
| `tahun` | `varchar(4)` | NO | `NULL` | `MUL` |
| `bulan` | `varchar(2)` | NO | `NULL` | — |
| `jenis_transaksi` | `varchar(20)` | NO | `ekspor` | — |
| `provorig` | `varchar(10)` | NO | `NULL` | `MUL` |
| `is_riau` | `tinyint(1)` | NO | `1` | — |
| `hs2` | `varchar(2)` | YES | `NULL` | `MUL` |
| `sektor` | `varchar(50)` | YES | `NULL` | `MUL` |
| `is_migas` | `tinyint(1)` | NO | `0` | `MUL` |
| `total_berat` | `decimal(20,6)` | NO | `0.000000` | — |
| `total_nilai` | `decimal(20,6)` | NO | `0.000000` | — |
| `jumlah_transaksi` | `int unsigned` | NO | `0` | — |
| `created_at` / `updated_at` | `timestamp` | YES | `NULL` | — |

#### 18. `brs_indicator_summaries`
**Fungsi:** Data mart **Tier 2** berisi indikator siap rilis BRS (total, sektor, Migas/Non-Migas, BEC, share %, pertumbuhan MoM/YoY/C-to-C) per batch dan periode.
- **Primary Key:** `id`
- **Foreign Key:** `brs_indicator_summaries_batch_id_foreign` (`batch_id` → `data_batches.batch_id`, `ON DELETE CASCADE`)
- **Unique Index:** `uq_brs_indicator_scope` (`tipe_sumber`, `jenis_transaksi`, `tahun`, `bulan`, `periode_tipe`, `kategori_dimensi`, `kode_dimensi`)
- **Index:** `idx_brs_lookup` (`status_visibilitas`, `tipe_sumber`, `jenis_transaksi`, `tahun`, `bulan`, `periode_tipe`), `brs_indicator_summaries_batch_id_foreign`.

| Kolom | Tipe Data | Null | Default | Kunci / Ekstra |
|---|---|---|---|---|
| `id` | `int unsigned` | NO | `NULL` | `PRI`, `auto_increment` |
| `batch_id` | `int unsigned` | NO | `NULL` | `MUL` |
| `status_visibilitas` | `varchar(20)` | NO | `PRIVATE` | `MUL` |
| `tipe_sumber` | `varchar(20)` | NO | `NULL` | `MUL` |
| `jenis_transaksi` | `varchar(30)` | NO | `NULL` | — |
| `tahun` | `varchar(4)` | NO | `NULL` | — |
| `bulan` | `varchar(2)` | NO | `NULL` | — |
| `periode_tipe` | `varchar(20)` | NO | `BULANAN` | — |
| `kategori_dimensi` | `varchar(30)` | NO | `NULL` | — |
| `kode_dimensi` | `varchar(50)` | NO | `NULL` | — |
| `nama_dimensi` | `varchar(150)` | NO | `NULL` | — |
| `nilai_usd` | `decimal(20,6)` | NO | `0.000000` | — |
| `nilai_juta_usd` | `decimal(15,2)` | NO | `0.00` | — |
| `volume_ribu_ton` | `decimal(15,2)` | NO | `0.00` | — |
| `share_percentage` | `decimal(6,2)` | YES | `NULL` | — |
| `growth_mtom` / `growth_yoy` / `growth_ctc` | `decimal(10,2)` | YES | `NULL` | — |
| `created_at` / `updated_at` | `timestamp` | YES | `NULL` | — |

#### 19. `brs_release_metadata`
**Fungsi:** Menyimpan metadata pelengkap Berita Resmi Statistik (nomor BRS, tanggal rilis, catatan peristiwa penting, serta pembanding nasional) per periode dan sumber.
- **Primary Key:** `id`
- **Foreign Key:** `brs_release_metadata_updated_by_foreign` (`updated_by` → `users.id`, `ON DELETE SET NULL`)
- **Unique Index:** `brs_release_meta_period_source_unique` (`periode_tahun`, `periode_bulan`, `tipe_sumber`)

| Kolom Kunci & Tipe |
|---|
| `id` (`int unsigned`, PRI), `periode_tahun` (`varchar(4)`), `periode_bulan` (`varchar(2)`), `tipe_sumber` (`varchar(20)`, DEF `distribusi`), `nomor_brs` (`varchar(120)` NULL), `tanggal_rilis` (`date` NULL), `catatan_peristiwa_1`/`2` (`text` NULL), `sumber_peristiwa_1`/`2` (`varchar(255)` NULL), `ekspor_nasional_usd`, `ekspor_nasional_prev_usd`, `impor_nasional_usd`, `impor_nasional_prev_usd` (`decimal(20,6)` NULL), `updated_by` (`int unsigned` NULL), `created_at`, `updated_at` |

---

### E. Tata Kelola, Komentar, dan Audit Trail

#### 20. `comments`
**Fungsi:** Menyimpan catatan/komentar verifikasi batch antara **Super Admin** dan **Viewer Eksekutif**.
- **Primary Key:** `comment_id`
- **Foreign Key:** `comments_batch_id_foreign` (`batch_id` → `data_batches.batch_id`, `ON DELETE CASCADE`), `comments_user_id_foreign` (`user_id` → `users.id`, `ON DELETE RESTRICT`)
- **Index:** `comments_batch_id_created_at_index` (`batch_id`, `created_at`), `comments_user_id_foreign`

| Kolom | Tipe Data | Null | Default | Kunci / Ekstra |
|---|---|---|---|---|
| `comment_id` | `int unsigned` | NO | `NULL` | `PRI`, `auto_increment` |
| `user_id` | `int unsigned` | NO | `NULL` | `MUL` |
| `batch_id` | `int unsigned` | NO | `NULL` | `MUL` |
| `komentar` | `text` | NO | `NULL` | Maks. 2.000 karakter saat validasi |
| `created_at` / `updated_at` | `timestamp` | YES | `NULL` | — |

#### 21. `activity_logs`
**Fungsi:** Jejak audit permanen seluruh aktivitas pengguna (login, unggah, ubah, rilis/tarik, trash/restore/hapus permanen, komentar, ekspor).
- **Primary Key:** `log_id`
- **Foreign Key:** `activity_logs_user_id_foreign` (`user_id` → `users.id`, `ON DELETE RESTRICT`)
- **Index:** `activity_logs_user_id_created_at_index` (`user_id`, `created_at`)

| Kolom | Tipe Data | Null | Default | Kunci / Ekstra |
|---|---|---|---|---|
| `log_id` | `int unsigned` | NO | `NULL` | `PRI`, `auto_increment` |
| `user_id` | `int unsigned` | NO | `NULL` | `MUL` |
| `aktivitas` | `varchar(50)` | NO | `NULL` | — |
| `modul` | `varchar(100)` | YES | `NULL` | — |
| `deskripsi` | `text` | YES | `NULL` | — |
| `ip_address` | `varchar(45)` | YES | `NULL` | — |
| `created_at` | `timestamp` | NO | `CURRENT_TIMESTAMP` | `DEFAULT_GENERATED` |

#### 22. `trash`
**Fungsi:** Menyimpan status *soft delete* batch data beserta snapshot JSON metadata sebelum dipulihkan atau dihapus permanen.
- **Primary Key:** `trash_id`
- **Foreign Key:**
  - `trash_batch_id_foreign` (`batch_id` → `data_batches.batch_id`, `ON DELETE RESTRICT`)
  - `trash_deleted_by_foreign` (`deleted_by` → `users.id`, `ON DELETE RESTRICT`)
  - `trash_restored_by_foreign` (`restored_by` → `users.id`, `ON DELETE SET NULL`)
- **Index:** `trash_deleted_at_restored_at_index` (`deleted_at`, `restored_at`) + 3 indeks FK.

| Kolom | Tipe Data | Null | Default | Kunci / Ekstra |
|---|---|---|---|---|
| `trash_id` | `int unsigned` | NO | `NULL` | `PRI`, `auto_increment` |
| `batch_id` | `int unsigned` | NO | `NULL` | `MUL` |
| `data_snapshot` | `json` | NO | `NULL` | Snapshot metadata batch saat dihapus |
| `deleted_by` | `int unsigned` | NO | `NULL` | `MUL` |
| `deleted_at` | `timestamp` | NO | `CURRENT_TIMESTAMP` | `MUL`, `DEFAULT_GENERATED` |
| `restored_by` | `int unsigned` | YES | `NULL` | `MUL` |
| `restored_at` | `timestamp` | YES | `NULL` | `NULL` = masih aktif berada di Trash |

---

### F. Infrastruktur Standar Laravel (6 Tabel)

| Tabel | Primary Key | Fungsi & Kolom Utama |
|---|---|---|
| `migrations` | `id` (`int unsigned`) | Riwayat eksekusi 36 migrasi (`migration` varchar(255), `batch` int). |
| `cache` | `key` (`varchar(255)`) | Penyimpanan cache aplikasi & rate limiter (`value` mediumtext, `expiration` int unsigned, idx `expiration`). |
| `cache_locks` | `key` (`varchar(255)`) | Lock atomik cache (`owner` varchar(255), `expiration` int unsigned, idx `expiration`). |
| `jobs` | `id` (`int unsigned`) | Antrean tugas background (`queue`, `payload`, `attempts`, `reserved_at`, `available_at`, `created_at`). |
| `job_batches` | `id` (`varchar(255)`) | Pengelompokan antrean tugas Laravel (`name`, `total_jobs`, `pending_jobs`, `failed_jobs`, `failed_job_ids`, `options`, timestamps unix). |
| `failed_jobs` | `id` (`int unsigned`) | Log job antrean gagal (`uuid` UNI, `connection`, `queue`, `payload`, `exception`, `failed_at`). |

---

## 3. Diagram Ringkas Relasi Inti

```mermaid
erDiagram
    roles ||--o{ users : "role_id"
    users ||--o{ data_batches : "uploaded_by / released_by"
    users ||--o{ comments : "user_id"
    users ||--o{ activity_logs : "user_id"
    users ||--o{ trash : "deleted_by / restored_by"
    data_batches ||--o{ distribusi_transactions : "batch_id (CASCADE)"
    data_batches ||--o{ neraca_transactions : "batch_id (CASCADE)"
    data_batches ||--o{ monthly_trade_summaries : "batch_id (CASCADE)"
    data_batches ||--o{ brs_indicator_summaries : "batch_id (CASCADE)"
    data_batches ||--o{ comments : "batch_id (CASCADE)"
    data_batches ||--o{ trash : "batch_id (RESTRICT)"
    master_provinsi ||--o{ master_kabkota : "provinsi_id"
    master_kabkota ||--o{ master_pelabuhan : "kabkota_id (nullable)"
    master_hs ||--o{ distribusi_transactions : "hs_id"
    master_hs ||--o{ neraca_transactions : "hs_id (nullable)"
    master_negara ||--o{ distribusi_transactions : "negara_id"
    master_negara ||--o{ neraca_transactions : "negara_id"
    master_pelabuhan ||--o{ distribusi_transactions : "pelabuhan_id (nullable)"
    master_pelabuhan ||--o{ neraca_transactions : "pelabuhan_id (nullable)"
```
