# Materi Paparan Proyek SIDATEX BPS Provinsi Riau (KP / SemKP)

**Judul Proyek:** SIDATEX — Sistem Informasi Data Ekspor–Impor Badan Pusat Statistik Provinsi Riau
**Bahasa:** Bahasa Indonesia Formal (Siap Paparan KP / SemKP & Peninjauan Instansi)
**Catatan Template Resmi:** Hingga tahap audit dokumentasi, berkas *template* presentasi resmi BPS / Pembimbing KP / Pak Rahmat (`.pptx`/`.docx`) belum tersedia di dalam repositori proyek. Oleh karena itu, dokumen ini disusun sebagai **naskah materi dan struktur slide terverifikasi** agar seluruh konten faktual siap dipindahkan ke *template* resmi instansi/kampus tanpa mengubah format resminya.

---

## Ringkasan Daftar Slide (11 Slide Terstruktur)

| Slide | Pokok Bahasan | Target Penjelasan |
|---|---|---|
| **Slide 1** | Halaman Judul & Identitas Proyek | Nama sistem, instansi (BPS Provinsi Riau), tujuan utama |
| **Slide 2** | Latar Belakang & Permasalahan Pengolahan Data | Tantangan berkas DBF/Excel manual, dua metodologi, konsistensi kode & periode |
| **Slide 3** | Tujuan & Manfaat SIDATEX | Efisiensi pengolahan, akurasi statistik, ketelusuran (*audit trail*), akses berbasis peran |
| **Slide 4** | Analisis Kebutuhan & Solusi yang Dibangun | Kebutuhan fungsional/non-fungsional serta pemetaannya ke modul SIDATEX |
| **Slide 5** | Arsitektur & Teknologi Sistem | Laravel 13, PHP 8.4, MySQL 8 (`DECIMAL(20,6)` + `BCMath`), Blade/Vite/CSP, SQLite testing |
| **Slide 6** | Alur Upload, Validasi, Pengolahan, & Rilis Data | Pemilihan file → template/petunjuk kolom → pratinjau → validasi master & duplikasi → batch atomik → Data Mart → `PRIVATE`/`RILIS` |
| **Slide 7** | Pembagian Fitur Utama Berdasarkan Role | Matriks kewenangan **Super Admin**, **Pegawai**, dan **Viewer Eksekutif** |
| **Slide 8** | Dashboard Terpadu & Indikator Statistik | 4 Tab Dashboard, pemisahan Distribusi vs Neraca, klasifikasi Migas (`oilgrp_code`), `null` vs nol riil, MoM/QoQ/YoY/C-to-C, & Ekspor PDF/Excel |
| **Slide 9** | Keamanan Sistem, Pengujian, & Hasil Implementasi | RBAC backend, rate limiting, strict CSP nonce + SRI, PHPUnit terisolasi (`:memory:`), & QA Browser |
| **Slide 10** | Kondisi Data Aktual, Backup, & Keterbatasan Sistem | Statistik basis data `sidatex`, status backup/restore teruji, serta *known limitations* secara transparan |
| **Slide 11** | Rencana Pengembangan & Penutup | Roadmap lanjutan (sinkronisasi master lanjutan, aset offline, SSO BPS) |

---

## Slide 1 — Halaman Judul
- **Judul Utama:** SIDATEX (Sistem Informasi Data Ekspor–Impor) BPS Provinsi Riau
- **Subjudul:** Otomatisasi Penerimaan, Validasi Master Referensi, Agregasi Data Mart, Tata Kelola Publikasi, dan Dashboard Statistik Perdagangan Luar Negeri
- **Catatan Penyaji:** Sistem dikembangkan menggunakan Laravel 13, PHP 8.4, dan MySQL 8 dengan orientasi utama pada akurasi statistik resmi BPS, keamanan data historis, dan kemudahan penelusuran (*traceability*).

---

## Slide 2 — Latar Belakang & Permasalahan Pengolahan Data Ekspor–Impor
1. **Keragaman Sumber & Format Data Mentah:** Data perdagangan luar negeri berasal dari berkas biner dBase (**DBF**) Bea Cukai maupun spreadsheet **Excel `.xlsx`** resmi BPS dengan struktur kolom yang berbeda antara metodologi **Distribusi** (`PEB`/`PIB`) dan **Neraca**.
2. **Risiko Kesalahan Pemetaan & Pengolahan Manual:** Pencocokan manual kode **HS 8-digit**, **UN/LOCODE pelabuhan** (misalnya membedakan `IDPER`/`14278` dan `IDPWG`/`14278` tanpa menyatukannya), negara (`kode_negara`), serta wilayah asal (`PROVPOD` vs `PROVORIG`) rawan *human error* dan kehilangan ketelitian numerik.
3. **Risiko Duplikasi Periode & Interpretasi Time Series:** Unggah ulang berkas berisiko menimpa batch aktif jika tidak dikunci per `(sumber, jenis, tahun, bulan)`, sementara bulan yang datanya belum tersedia dapat disalahartikan sebagai nilai nol (`0`) yang menurunkan grafik atau menghasilkan persentase pertumbuhan (`MoM`/`QoQ`/`YoY`/`C-to-C`) yang menyesatkan.
4. **Kebutuhan Kontrol Visibilitas Pra-Publikasi:** Data olahan internal yang masih ditelaah (**`PRIVATE`**) perlu dipisahkan secara ketat dari data publikasi resmi (**`RILIS`**) bagi pegawai umum.

---

## Slide 3 — Tujuan & Manfaat SIDATEX
- **Akurasi & Konsistensi Metodologi:** Menegakkan pemisahan tegas antara data **Distribusi** (`distribusi_transactions`) dan **Neraca** (`neraca_transactions`), presisi desimal `DECIMAL(20,6)` dengan perhitungan `BCMath`, serta klasifikasi Migas/Non-Migas tunggal berbasis `master_hs.oilgrp_code`.
- **Otomatisasi & Validasi Pra-Simpan:** Memberikan umpan balik pratinjau baris demi baris (*VALID* vs *ERROR* dengan alasan spesifik) sebelum transaksi disimpan ke database.
- **Tata Kelola Siklus Hidup Batch:** Mendukung penyimpanan status **`PRIVATE`** untuk telaah eksekutif, rilis teraudit ke **`RILIS`**, penarikan rilis disertai alasan wajib, *soft-delete* lewat **Trash**, dan penghapusan permanen berpenjaga konfirmasi ganda.
- **Transparansi Audit:** Seluruh aksi penting (login, unggah, edit metadata, rilis, hapus/pulihkan, komentar, dan ekspor) tercatat di **Log Aktivitas**.

---

## Slide 4 — Analisis Kebutuhan & Solusi yang Dibangun

| Kebutuhan Operasional | Solusi Implementasi di SIDATEX |
|---|---|
| Petunjuk struktur berkas unggahan agar operator tidak salah format | **Panduan Struktur Kolom DBF** (4 skema resmi) & tombol unduh **Template `.xlsx`** (`UploadTemplateService`) di `/upload-data` |
| Validasi berkas besar `.xlsx` tanpa *out-of-memory* & risiko XML | Pembacaan streaming OOXML (`ZipArchive` + `XMLReader`) dengan proteksi `LIBXML_NONET`, batas ukuran ZIP, dan penolakan `.xls` lama |
| Ketepatan pemetaan wilayah muat vs asal komoditas | Pemisahan `PROVPOD` (`provinsi_id`) dan `PROVORIG` 4 digit (`provorig`) dengan verifikasi `master_kabkota` Riau & `master_wilayah_bps` |
| Identifikasi cepat periode dokumen di tabel Manajemen Data | Kolom **Periode Data (`YYYY-MM`)** langsung dari basis data (seragam dengan Detail Batch) lengkap dengan sortir & filter kronologis |
| Pencegahan tumpang tindih periode & kekosongan seri waktu | Deteksi konflik periode lintas tabel transaksi & Trash (`HTTP 409`), pemisahan 4 cakupan seri waktu, penandaan `null` (`—`), serta alasan ketidaktersediaan pertumbuhan |

---

## Slide 5 — Arsitektur & Teknologi Sistem
- **Backend Framework:** **Laravel `13.35.0`** (`PHP ^8.3`, teruji `8.4.25`), zona waktu `Asia/Jakarta`, **46 rute HTTP** terautentikasi.
- **Basis Data Operasional:** **MySQL `8.0.30`** (`InnoDB`, `utf8mb4`), terdiri atas **28 tabel**, **275 kolom**, **36 foreign key**, dan **107 indeks** hasil **36 migrasi**.
- **Arsitektur Lapisan:**
  - *Controllers* tipis (`DashboardController`, `UploadController`, `ExcelPreviewController`, `NeracaController`, `FilteringController`, `AnalisisController`, `CommentController`, `ActivityLogController`).
  - *Services* terfokus (`BrsDataProcessingService`, `ExcelDistribusiWorkbookService`, `NeracaUploadService`, `MasterLookupService`, `HsMigasClassifier`, `StatisticsCalculationService`, `BrsAggregationService`, `UploadTemplateService`, serta layanan ekspor Excel & PDF).
  - **Two-Tier Data Mart:** `monthly_trade_summaries` (cube 8 dimensi), `brs_indicator_summaries` (indikator siap publikasi), dan `monthly_origin_trade_summaries` (sebaran asal wilayah Distribusi `RILIS`).
- **Frontend & Visualisasi:** Blade + Tailwind CSS v4 + Vite v8 (`public/build/`), **Chart.js** (`4.6.3`/`4.4.1`), dan peta **Leaflet** (`1.9.4` + OpenStreetMap), terikat **CSP nonce** dan **SRI SHA-384**.
- **Lingkungan Pengujian Terisolasi:** **PHPUnit 12** berjalan di **SQLite `:memory:`**, dan uji antarmuka browser berjalan di SQLite snapshot terisolasi (`scripts/start-browser-test-server.ps1`) sehingga database MySQL operasional tidak tersentuh.

---

## Slide 6 — Alur Upload, Validasi, Pengolahan, Rilis, & Visualisasi Data
1. **Pemilihan Data & Panduan:** Super Admin memilih sumber (*Distribusi* / *Neraca*) dan jenis (*Ekspor* / *Impor*), serta dapat meninjau panduan kolom atau mengunduh template `.xlsx`.
2. **Pratinjau & Validasi Struktural (`POST /upload-data/preview`):** Memeriksa ekstensi/header biner DBF atau struktur `.xlsx` (OOXML aman), header wajib, duplikasi lintas-alias, format periode & numerik, serta pencocokan master (**HS**, **UN/LOCODE pelabuhan**, **Negara**, dan **PROVPOD/PROVORIG**).
3. **Deteksi Duplikasi Periode:** Sistem memeriksa apakah kombinasi `(tipe_sumber, jenis_data, tahun, bulan)` sudah memiliki batch aktif (termasuk batch multi-periode) dan menonaktifkan tombol Simpan jika terjadi bentrok.
4. **Penyimpanan Atomik (`POST /upload-data/process`):** Jika seluruh baris valid (`baris_invalid = 0`) dengan `preview_token` sah, transaksi disimpan ke `distribusi_transactions` atau `neraca_transactions` di dalam `DB::transaction()` dan langsung diagregasi ke **Data Mart** (`BrsAggregationService`).
5. **Tata Kelola Rilis (`/manajemen-data`):**
   - Status awal **`PRIVATE`** dapat diedit metadata terbatas (`nama_file`, `jenis_data`) dan ditelaah oleh Viewer Eksekutif lewat fitur komentar.
   - Setelah valid, Super Admin merilis batch ke **`RILIS`** (batch `RILIS` terkunci dari pengeditan metadata langsung). Penarikan rilis maupun hapus permanen dari Trash mewajibkan alasan audit minimal 10 karakter (ditambah konfirmasi teks **`HAPUS PERMANEN`** saat hapus permanen).
6. **Penyajian Dashboard & Ekspor:** Data tersinkron ke Dashboard 4 Tab, Filtering Data, Analisis Perdagangan, serta unduhan Excel (`.xlsx`) dan PDF vektor.

*(Catatan jalur khusus Neraca: `/neraca/upload` digunakan khusus untuk pratinjau streaming berkas Excel `Olah Data BRS` hingga 100 MB beserta profil dimensi & deteksi konflik periode tanpa menulis database; pemasukan data Neraca ke database operasional dilakukan lewat DBF pada `/upload-data`.)*

---

## Slide 7 — Fitur Utama Berdasarkan Role (RBAC)

| Kemampuan Sistem | Super Admin (`Role 1`) | Pegawai (`Role 2`) | Viewer Eksekutif (`Role 3`) |
|---|---|---|---|
| **Dashboard 4 Tab + Ekspor Excel/PDF** | `RILIS` & `PRIVATE` | Hanya **`RILIS`** | `RILIS` & `PRIVATE` |
| **Filtering Data Rinci** | `RILIS` & `PRIVATE` | Hanya **`RILIS`** | `RILIS` & `PRIVATE` |
| **Manajemen Data & Detail Batch + Ekspor Excel** | `RILIS` & `PRIVATE` | Hanya **`RILIS`** | `RILIS` & `PRIVATE` |
| **Analisis Perdagangan (`/analisis-perdagangan`)** | `RILIS` | `RILIS` | `RILIS` |
| **Upload, Validasi, Template, & Proses Batch** | **Ya** | Ditolak (`403`) | Ditolak (`403`) |
| **Edit `PRIVATE`, Rilis / Tarik Rilis, & Trash** | **Ya** | Ditolak (`403`) | Ditolak (`403`) |
| **Log Aktivitas (`/activity-logs`)** | **Ya** | Ditolak (`403`) | Ditolak (`302` HTML / `403` AJAX) |
| **Komentar / Catatan Telaah Batch** | Lihat, Tambah, Hapus | Ditolak (`403`) | Lihat, Tambah, Hapus milik sendiri |

---

## Slide 8 — Dashboard & Indikator Statistik
1. **Empat Tab Analisis Terpadu:**
   - **Tab 1 (`Overview Global & Tren`):** Total nilai perdagangan (FOB Ekspor / CIF Impor US\$), volume Netto (kg), rata-rata nilai per transaksi, cakupan negara & komoditas, pemisahan **Migas** vs **Non-Migas**, grafik tren bulanan/triwulanan, peringkat Top Komoditas/Negara/Pelabuhan, serta 10 kartu indikator pertumbuhan (**MoM, QoQ, YoY Bulanan/Tahunan, YoY Triwulanan, dan C-to-C** untuk Nilai & Volume).
   - **Tab 2 (`Time Series Komoditas`):** Tabulasi pivot perkembangan bulanan (Jan–Des) dan triwulanan per komoditas HS 2-digit beserta pertumbuhan MoM komoditas.
   - **Tab 3 (`Detail Analisis & Pemetaan Wilayah`):** Peta spasial **Leaflet** kabupaten/kota Riau, grafik batang wilayah, rincian negara/komoditas/pelabuhan, serta tabel MoM & QoQ.
   - **Tab 4 (`Neraca Perdagangan`):** Komparasi Ekspor (FOB) vs Impor (CIF), status **Surplus / Defisit / Seimbang** yang hanya dihitung ketika kedua sisi lengkap, dan catatan asimetri cakupan bulan.
2. **Keandalan Time Series & Pertumbuhan:**
   - Periode kosong dikembalikan sebagai **`null` (`'—'`)** dengan garis grafik terputus (`spanGaps: false`), tetap dibedakan dari angka nol riil (`0,00`) yang berasal dari perhitungan transaksi.
   - **QoQ** wajib 3 bulan penuh pada kedua triwulan yang dibandingkan; **C-to-C** mewajibkan kelengkapan penuh bulan `1..N` pada **kedua tahun (`Y` dan `Y-1`)** di seluruh layanan, dashboard, tooltip, ekspor Excel (`growth_mom` baris `A5`), dan ekspor PDF (`pertumbuhan_mom`). Seluruh indikator yang bernilai `null` menampilkan alasan penjelas secara langsung (misalnya `"Tidak dapat dihitung karena data periode pembanding belum lengkap."`).

---

## Slide 9 — Keamanan, Pengujian, & Hasil Implementasi
- **Kontrol Keamanan Aplikasi:**
  - *Login throttling* maksimal **5 percobaan per 60 detik** per `(username | IP)` (`HTTP 429`), pesan error netral, dan enkripsi sesi produksi siap aktif.
  - **Strict Content Security Policy (CSP)** berbasis *cryptographic nonce* 128-bit per respons tanpa `'unsafe-inline'` pada `script-src`, ditambah pin versi & **SRI SHA-384** pada CDN Chart.js & Leaflet.
  - Penyaringan pesan pengecualian (`SafeExceptionMessage`) dan penguncian penonaktifan `laravel/boost` di lingkungan produksi.
- **Verifikasi Pengujian Terotomasi & Browser QA:**
  - **Full Suite PHPUnit (`php artisan test`, SQLite `:memory:`):** **`381` passed (`9.999` assertions, `0` failures)** dan **`3` skipped** (`@group external-bps-fixture` karena berkas referensi eksternal `referensi_bps/2. (Olah Data BRS) Impor LN Riau.xlsx` tidak tersedia di repo; fungsionalitasnya tercover oleh 3 test sintetis mandiri).
  - **Browser QA Terisolasi (`Chromium` Desktop `1440×900`, Tablet `768×1024`, Mobile `390×844`):** `0` console error, `0` CSP error, dan `0` HTTP error tak terduga untuk akun Super Admin, Pegawai, dan Viewer Eksekutif.

---

## Slide 10 — Kondisi Data Aktual, Backup, & Keterbatasan Sistem
- **Kondisi Basis Data Operasional MySQL `sidatex` (Teraudit Read-Only):**
  - `87` batch aktif (`RILIS = 87`, `0` di Trash, `0` grup duplikat periode).
  - `37.679` transaksi Distribusi (`SUM(nilai) = US$ 44.206.616.329,897500`), `45.846` transaksi Neraca (`SUM(nilai) = US$ 44.582.285.267,389400`), `82.152` baris `monthly_trade_summaries`, `1.399` baris `monthly_origin_trade_summaries`, `3.738` baris `brs_indicator_summaries`, `462` `activity_logs`.
  - Cakupan seri saat ini: `Distribusi Ekspor 2025` lengkap (`1–12`), `Distribusi Impor 2025` (`1–11`, Desember `12` belum tersedia), `Neraca Ekspor/Impor 2025` lengkap (`1–12`), dan seluruh 4 cakupan `2026` terisi `Jan–Okt` (`1–10`).
- **Kesiapan Backup & Restore (Phase 5):**
  - Dump SQL tervalidasi [sidatex_backup_sidatex_20261218_111826.sql](file:///d:/laragon/www/sidatex/storage/backups/sidatex_backup_sidatex_20261218_111826.sql) (`37.276.004` bytes) beserta salinan & snapshot kode bersih di `D:\backups\sidatex_app\phase5_20261218_111826\` telah lulus uji *restore* nyata ke `sidatex_restore_verify_tmp` (`28` tabel, `275` kolom, `36` FK, `107`/`155` indeks, `0` selisih baris/agregat).
- **Keterbatasan Sistem Aktual (Transparan):**
  1. Visualisasi grafik dan peta membutuhkan koneksi ke `cdn.jsdelivr.net`, `unpkg.com`, dan `*.tile.openstreetmap.org` (belum dibundel *offline* di `public/vendor/`).
  2. Kelengkapan master di operasional baru mencakup `11/40` `un_locode` pelabuhan dan belum menyinkronkan penuh `master_negara.kode_2` serta periode `Distribusi Impor 2025-12` menunggu persetujuan final BPS; data mart historis `brs_indicator_summaries` juga belum direkalkulasi ulang (`87` baris `TOTAL` seluruhnya masih bernilai `growth_ctc = NULL`), sementara dashboard/ekspor menghitung C-to-C secara *real-time* sesuai aturan ketat terbaru.
  3. `/neraca/upload` hanya pratinjau Excel BRS; impor transaksi Neraca ke DB menggunakan berkas DBF.
  4. Manajemen user/master saat ini via CLI Artisan (`sidatex:sync-master-data`, `sidatex:reset-super-admin-password`), belum tersedia CRUD di UI web; integrasi SSO BPS juga baru tersedia pada kolom skema DB (`sso_id`), belum aktif di driver login.

---

## Slide 11 — Rencana Pengembangan Lanjutan & Penutup
1. **Sinkronisasi Penuh Master Data & Kelengkapan Periode:** Pengisian menyeluruh `un_locode` pelabuhan, `kode_2` negara, konfirmasi entri tertunda (`IDBAH`/`IDJYP`, kode wilayah eksternal, ejaan `116`/`572`), serta unggah ulang periode `Distribusi Impor 2025-12`.
2. **Kesiapan Produksi Server Pusat:** Penerapan konfigurasi `.env` produksi (`APP_ENV=production`, `HTTPS`, `SESSION_ENCRYPT=true`, `LOG_CHANNEL=daily`), konfigurasi `$middleware->trustProxies(...)`, penyelarasan `php.ini` (`upload_max_filesize`/`post_max_size >= 128M`, `memory_limit >= 1024M`), serta commit/push rilis Git resmi.
3. **Pengembangan Opsional Masa Depan:** *Self-hosting* aset Chart.js/Leaflet untuk jaringan intranet tertutup dan integrasi autentikasi SSO resmi BPS.
