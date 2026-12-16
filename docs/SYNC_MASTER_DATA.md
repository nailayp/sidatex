# Panduan Instalasi & Sinkronisasi Master Data SIDATEX

Dokumen ini menjelaskan prosedur sinkronisasi tabel master referensi SIDATEX setelah anggota tim melakukan `git pull`, agar database lokal tetap konsisten tanpa menghapus atau merusak data transaksi maupun batch yang sudah ada.

---

## 1. Daftar Tabel Master & Urutan Relasi Foreign Key

Sinkronisasi dijalankan secara berurutan oleh `App\Services\MasterDataSyncService` agar seluruh relasi foreign key terpenuhi:

1. `master_provinsi` (induk wilayah provinsi; `kode_provinsi` unik)
2. `master_kabkota` (`provinsi_id` merujuk `master_provinsi.provinsi_id`; `kode_kabkota` unik)
3. `master_pelabuhan` (`kabkota_id` merujuk `master_kabkota.kabkota_id`; `kode_pelabuhan` unik)
4. `master_wilayah_bps` (`kode_wilayah` primary key; mencakup `1400` dan wilayah asal BPS)
5. `master_negara` (`kode_negara` 3-digit BPS unik + `nation` kode ISO 2-huruf uppercase)
6. `master_hs` (`hs_code` unik; mencakup HS2 `xx0000` dan HS 8-digit)
7. `master_hs_mappings` (`hs22` + `hs17` unik)

Seluruh proses menggunakan **`updateOrInsert` / `upsert` berbasis kode unik**, **tanpa `TRUNCATE`**, **tanpa `DELETE` massal**, dan **tidak menyentuh** `data_batches`, `distribusi_transactions`, `neraca_transactions`, `monthly_trade_summaries`, `brs_indicator_summaries`, maupun `activity_logs`.

---

## 2. Sumber Data Resmi & Ketersediaan di Repository

| Tabel Master | Sumber di Repository | Status Ketersediaan Saat Ini |
| :--- | :--- | :--- |
| `master_provinsi` | `MasterDataSeeder` (34 provinsi Indonesia) | **Lengkap (34 baris)** |
| `master_kabkota` | `MasterDataSeeder` (12 Kab/Kota Provinsi Riau) | **Lengkap (12 baris)** |
| `master_hs_mappings` | `database/seeders/data/master_hs_mapping.csv` | **Lengkap (11.555 pemetaan HS22–HS17)** |
| `master_hs` | `daftar_hs2_sidatex.csv` (97 HS2) + `master_hs_mapping.csv` (11.555 kode 8-digit) | **Parsial:** kode HS 8-digit tersedia penuh, tetapi atribut klasifikasi rinci (`sektor`, `bec_desc`, `oilgrp_code`, `oilgrp_desc`, `comm_desc`) membutuhkan snapshot `master_hs.json` dari DB pengembang |
| `master_negara` | Baseline terverifikasi (`config/sidatex_regions.php` + kode ISO 2-huruf) | **Parsial (41 negara):** daftar lengkap 259 negara membutuhkan `master_negara.json` dari DB pengembang |
| `master_wilayah_bps` | `MasterWilayahRiau1400Seeder` (`1400`) + 12 Kab/Kota Riau | **Parsial (13 wilayah Riau):** kode luar Riau membutuhkan `master_wilayah_bps.json` dari DB pengembang |
| `master_pelabuhan` | Tidak tersedia di repository saat ini | **Belum tersedia di repo:** membutuhkan `master_pelabuhan.json` dari DB pengembang |

> [!IMPORTANT]
> Sistem **tidak pernah menyisipkan data master palsu/karangan**. Apabila berkas snapshot JSON dari database pengembang belum tersedia, tabel terkait dilaporkan secara eksplisit pada output perintah sinkronisasi.

---

## 3. Langkah Sinkronisasi untuk Anggota Tim (Setelah `git pull`)

Jalankan perintah berikut secara berurutan pada direktori proyek:

```bash
git pull
composer install
php artisan migrate
php artisan sidatex:sync-master-data
```

Alternatif yang setara (memanggil service yang sama):

```bash
php artisan db:seed --class=MasterDataSeeder
```

Jika Anda memiliki berkas `storage/app/master_negara.json` (259 negara), Anda juga dapat menyinkronkannya melalui:

```bash
php artisan app:sync-master-negara
```

Atau cukup letakkan berkas snapshot JSON resmi (`master_pelabuhan.json`, `master_negara.json`, `master_hs.json`, `master_wilayah_bps.json`, `master_provinsi.json`, `master_kabkota.json`) di salah satu lokasi berikut sebelum menjalankan `php artisan sidatex:sync-master-data`:
1. `database/seeders/data/snapshots/` *(prioritas utama — disarankan bila di-commit untuk tim)*
2. `database/seeders/data/`
3. `storage/app/`

---

## 4. Langkah untuk Pengembang Utama (Mengekspor Snapshot Master Bersih)

Di komputer pengembang yang memiliki tabel master lengkap (40 pelabuhan, 259 negara, 11.653 HS beserta sektor/BEC/migas, 33 wilayah BPS), jalankan perintah read-only berikut:

```bash
php artisan sidatex:export-master-snapshot
```

Perintah tersebut **hanya membaca** tabel `master_*` (tanpa mengekspor `users`, `data_batches`, transaksi, ataupun `activity_logs`) ke `database/seeders/data/snapshots/*.json`. Setelah di-commit ke Git, seluruh anggota tim tinggal menjalankan:

```bash
git pull
php artisan migrate
php artisan sidatex:sync-master-data
```

---

## 5. Verifikasi Pasca-Sinkronisasi

1. Pastikan jumlah master sesuai dengan sumber yang tersedia (`master_provinsi >= 34`, `master_kabkota >= 12`, `master_hs >= 11.555`, `master_hs_mappings = 11.555`).
2. Pastikan tabel transaksi (`distribusi_transactions`, `neraca_transactions`), `data_batches`, dan `activity_logs` tidak berubah.
3. Jalankan suite pengujian otomatis terisolasi (SQLite `:memory:`):
   ```bash
   php artisan test tests/Feature/MasterDataSyncTest.php
   ```
