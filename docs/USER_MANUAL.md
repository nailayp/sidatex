# Panduan Pengguna (User Manual) — SIDATEX BPS Provinsi Riau

**Aplikasi:** SIDATEX (Sistem Informasi Data Ekspor–Impor Badan Pusat Statistik Provinsi Riau)
**Target Pembaca:** Pengguna operasional BPS Provinsi Riau (**Super Admin**, **Pegawai**, dan **Viewer Eksekutif**)

Panduan ini disusun dengan bahasa non-teknis agar setiap kelompok pengguna dapat mengoperasikan SIDATEX sesuai kewenangan masing-masing.

---

## 1. Mengenal Peran Pengguna dan Menu Utama

SIDATEX membagi hak akses ke dalam tiga peran (*role*):

| Menu / Fitur | Super Admin | Pegawai | Viewer Eksekutif |
|---|---|---|---|
| **Masuk / Keluar Sistem** | Ya | Ya | Ya |
| **Dashboard Statistik** (4 Tab + Ekspor Excel/PDF) | `RILIS` & `PRIVATE` | Hanya `RILIS` | `RILIS` & `PRIVATE` |
| **Filtering Data** | `RILIS` & `PRIVATE` | Hanya `RILIS` | `RILIS` & `PRIVATE` |
| **Analisis Perdagangan** | `RILIS` | `RILIS` | `RILIS` |
| **Manajemen Data & Detail Batch + Ekspor Excel** | `RILIS` & `PRIVATE` | Hanya `RILIS` | `RILIS` & `PRIVATE` |
| **Upload Data** (`/upload-data` & `/neraca/upload`) | **Ya** | Tidak | Tidak |
| **Ubah Metadata, Rilis/Tarik Status, Hapus ke Trash** | **Ya** | Tidak | Tidak |
| **Trash Dokumen & Pulihkan / Hapus Permanen** | **Ya** | Tidak | Tidak |
| **Log Aktivitas** (`/activity-logs`) | **Ya** | Tidak | Tidak |
| **Catatan / Komentar Verifikasi Batch** | Lihat, Tambah, Hapus | Tidak | Lihat, Tambah, Hapus milik sendiri |

> [!NOTE]
> - Data berstatus **`PRIVATE`** adalah data hasil olahan internal yang belum dipublikasikan. Hanya **Super Admin** dan **Viewer Eksekutif** yang dapat melihatnya.
> - Data berstatus **`RILIS`** adalah data resmi yang telah disetujui publikasinya dan dapat dilihat oleh seluruh pengguna terdaftar (**Super Admin**, **Pegawai**, dan **Viewer Eksekutif**).

---

## 2. Panduan Masuk (Login) dan Keluar (Logout)

1. Buka alamat aplikasi SIDATEX di peramban (*browser*).
2. Pada halaman **Masuk | SIDATEX BPS Provinsi Riau** (`/login`), masukkan **Username** dan **Password** yang diberikan oleh administrator.
3. Klik tombol **Masuk**.
   - **Super Admin** otomatis diarahkan ke halaman **Upload Data**.
   - **Pegawai** dan **Viewer Eksekutif** otomatis diarahkan ke **Dashboard Statistik**.
4. **Pembatasan Keamanan Login:** Jika salah memasukkan password sebanyak **5 kali** berturut-turut, akun dari alamat jaringan tersebut akan dikunci sementara selama **60 detik** demi melindungi sistem. Tunggu hingga hitung mundur selesai sebelum mencoba lagi.
5. Untuk keluar, klik tombol **Keluar** di bagian bawah sidebar kiri atau melalui menu profil di kanan atas -> **Keluar dari Sistem**.

---

## 3. Panduan untuk **Super Admin**

### A. Dashboard Statistik (`/dashboard`)
Dashboard menyajikan empat tab analisis terpadu yang terhubung dengan **Panel Filter** di sisi kanan:
1. **Overview Global & Tren** — Menampilkan kartu perbandingan dua metodologi (*Distribusi* dan *Neraca*), total nilai perdagangan (US\$), berat bersih (kg/ton), pemisahan **Migas** vs **Non-Migas**, indikator pertumbuhan **MoM**, **QoQ**, **YoY**, dan **C-to-C**, grafik tren bulanan, serta *Top* Komoditas, Negara Mitra, dan Pelabuhan.
2. **Time Series Komoditas** — Menampilkan tabulasi perkembangan bulanan dan triwulanan per komoditas (Nilai FOB/CIF dan Berat Netto) lengkap dengan tombol **Export Excel** dan **Export PDF**.
3. **Detail & Pemetaan Daerah** — Menampilkan kontribusi kabupaten/kota di Provinsi Riau dan peta interaktif sebaran pelabuhan/wilayah (*Leaflet + OpenStreetMap*).
4. **Neraca Perdagangan (Trade Balance)** — Menampilkan perbandingan Ekspor vs Impor serta status **Surplus** atau **Defisit** (hanya dihitung ketika data Ekspor dan Impor tersedia pada cakupan yang sama).

**Cara memfilter, membaca periode kosong, dan mengekspor:**
- Pilih sumber metodologi (**Distribusi** atau **Neraca**), jenis transaksi (**Ekspor** / **Impor** / **Neraca**), serta tahun/bulan/triwulan/Migas/komoditas/kabupaten-kota/negara/pelabuhan di panel filter lalu terapkan.
- **Membedakan Data Belum Tersedia (`—`) vs Nol Riil (`0`):** Bulan atau triwulan yang datanya belum tersedia pada cakupan terpilih ditampilkan sebagai **`—`** pada tabel/KPI serta terputus rapi pada grafik garis (tidak diturunkan ke nol). Kartu indikator pertumbuhan (**MoM**, **QoQ**, **YoY**, **C-to-C**) menampilkan alasan spesifik ketika belum dapat dihitung (misalnya triwulan belum lengkap 3 bulan penuh atau bulan pembanding kosong). Saat memilih **Semua Tahun**, spanduk informasi memberi catatan bahwa penjumlahan mencakup beberapa tahun dengan kelengkapan bulan yang berbeda.
- Klik tombol **Export Excel** pada tabel untuk mengunduh berkas `.xlsx`, atau tombol **Export PDF** pada grafik untuk mengunduh laporan PDF.

### B. Upload DBF dan Excel (`/upload-data`)
Halaman **Upload Data** digunakan untuk mengunggah data transaksi **DBF** (Distribusi maupun Neraca) dan **Excel `.xlsx`** (khusus metodologi **Distribusi**). Pada bagian atas halaman tersedia **Petunjuk Struktur Kolom DBF** untuk 4 skema resmi BPS (`Ekspor Distribusi`, `Impor Distribusi`, `Ekspor Neraca`, `Impor Neraca`) beserta tombol **Unduh Template `.xlsx`** agar format kolom file sesuai sebelum diunggah.

> [!IMPORTANT]
> - Untuk berkas **Excel resmi BRS Neraca** (format `Olah Data BRS .xlsx`), jangan unggah di `/upload-data`. Gunakan halaman khusus **Upload Data Neraca** (`/neraca/upload`) untuk melakukan pratinjau dan verifikasi isi berkas.
> - Format Excel lama `.xls` tidak diterima; simpan terlebih dahulu sebagai `.xlsx`.

**Langkah Upload & Preview:**
1. Buka menu **Pengelolaan Data -> Upload Data**.
2. Pilih **Sumber Data** (*Distribusi* atau *Neraca*) dan **Jenis Data** (*Ekspor* atau *Impor*).
3. Pilih atau seret berkas `.dbf` atau `.xlsx` (maksimum 50 MB) ke area unggah.
4. Klik tombol **Pratinjau / Validasi**. Sistem akan membaca berkas **tanpa menyimpannya ke database terlebih dahulu** dan menampilkan:
   - Total baris terbaca, jumlah baris **VALID**, dan jumlah baris **ERROR**.
   - Estimasi total nilai (US\$) dan berat bersih (kg), ringkasan Migas/Non-Migas, serta daftar baris gagal lengkap dengan alasan spesifik (misalnya kode HS tidak ditemukan, UN/LOCODE pelabuhan tidak terdaftar, kode `PROVORIG` tidak valid, atau format periode salah).
   - Peringatan apabila periode (bulan/tahun/jenis) sudah pernah tersimpan di database aktif.
5. **Menyimpan Batch:**
   - Tombol **Simpan** hanya aktif jika **seluruh baris berstatus VALID** (`baris_invalid = 0`) dan tidak ada error struktural/duplikasi periode.
   - Tentukan status awal penyimpanan: **`PRIVATE`** (disarankan untuk telaah internal terlebih dahulu) atau **`RILIS`**.
   - Klik **Simpan** dan konfirmasi. Sistem akan menyimpan transaksi dan langsung menyusun ringkasan (*data mart*) secara atomik, lalu mengalihkan ke **Manajemen Data**.

### C. Pratinjau Khusus Excel BRS Neraca (`/neraca/upload`)
1. Buka halaman `/neraca/upload`, pilih **Jenis Transaksi** (*Ekspor* atau *Impor*), lalu unggah berkas `.xlsx` (`RawDataEkspor` atau `RawDataImpor`, maksimum 100 MB).
2. Klik **Proses & Pratinjau**. Sistem menampilkan profil dimensi (HS, Negara, Kab/Kota, KPPBC), status mapping, dan tabel transaksi per halaman (*paginated*).
3. Halaman ini berfungsi **hanya untuk pratinjau dan verifikasi berkas Excel Neraca** (belum memasukkan data ke database). Pemasukan data Neraca ke database dilakukan melalui berkas DBF di `/upload-data`.

### D. Manajemen Data, Edit Metadata, dan Rilis Data (`/manajemen-data`)
1. Buka menu **Manajemen Data** untuk melihat seluruh daftar batch aktif beserta filter pencarian, **Periode Data (`YYYY-MM`, misalnya `2025-11`)** yang diambil langsung dari database, status (`PRIVATE` / `RILIS`), metodologi, jenis, jumlah transaksi, ukuran file, dan pengunggah. Informasi tanggal unggah tetap tersedia pada halaman Detail Batch.
2. Klik **Detail** (`/manajemen-data/{batchId}`) untuk menelusuri seluruh transaksi di dalam satu batch, memfilter menurut kata kunci/kabkota/negara/pelabuhan, dan mengunduh **Excel Transaksi Batch** (`.xlsx`).
3. Klik **Ekspor Daftar Batch** di halaman Manajemen Data untuk mengunduh daftar dokumen terfilter ke Excel.
4. **Mengedit Metadata Batch:**
   - Hanya batch berstatus **`PRIVATE`** yang dapat diubah nama dokumen atau jenis datanya.
   - Batch berstatus **`RILIS`** terkunci (**Terkunci (RILIS)**) dan tidak dapat diedit secara langsung untuk menjaga integritas publikasi.
5. **Mengubah Status Rilis (`PRIVATE` ↔ `RILIS`):**
   - **Merilis data (`PRIVATE` → `RILIS`):** Klik tombol **Rilis** pada batch `PRIVATE` agar data tampil bagi Pegawai dan masuk publikasi resmi.
   - **Menarik rilis (`RILIS` → `PRIVATE`):** Klik tombol **Tarik Rilis**, lalu isi **alasan penarikan wajib minimal 10 karakter** (maks. 500 karakter). Tindakan dan alasan tersebut dicatat ke **Log Aktivitas**.

### E. Trash Dokumen, Pemulihan, dan Hapus Permanen (`/trash-data`)
1. Menghapus batch dari **Manajemen Data** (tunggal atau massal) tidak langsung memusnahkan transaksi; batch dipindahkan ke **Trash Dokumen** dan otomatis dikeluarkan dari seluruh tampilan Dashboard, Filtering, dan Analisis.
2. Pada halaman **Trash Dokumen**, Super Admin dapat:
   - **Pulihkan (Restore):** Mengembalikan batch tunggal atau terpilih ke **Manajemen Data** beserta seluruh transaksinya.
   - **Hapus Permanen (Force Delete):** Menghapus batch dan seluruh transaksi terkait secara permanen dari database. Wajib mengisi **alasan penghapusan minimal 10 karakter** dan mengetik teks konfirmasi persis **`HAPUS PERMANEN`**. Setiap penghapusan dicatat permanen pada **Log Aktivitas**.

### F. Log Aktivitas (`/activity-logs`) & Catatan Verifikasi (Komentar)
- **Log Aktivitas:** Menampilkan jejak audit seluruh aktivitas sistem (login/logout, unggah data, edit batch, rilis/tarik rilis, hapus ke Trash, pemulihan, hapus permanen, komentar, serta ekspor). Tersedia pencarian kata kunci, filter modul, filter jenis aktivitas, rentang tanggal, pengurutan kolom, dan jumlah baris per halaman.
- **Komentar Batch:** Pada halaman **Manajemen Data** (ikon catatan/komentar), Super Admin dapat membaca, menambahkan catatan verifikasi (maks. 2.000 karakter), dan menghapus komentar pada batch mana pun yang tidak berada di Trash.

---

## 4. Panduan untuk **Pegawai**

Peran **Pegawai BPS** difokuskan untuk eksplorasi, analisis, dan pengunduhan data resmi yang sudah dirilis (`RILIS`).

1. **Melihat Data `RILIS` di Dashboard (`/dashboard`):**
   - Setelah login, Pegawai langsung masuk ke **Dashboard Statistik** dengan cakupan otomatis terkunci hanya pada batch berstatus **`RILIS`**.
   - Pegawai dapat berpindah di antara empat tab (*Overview Global & Tren*, *Time Series Komoditas*, *Detail & Pemetaan Daerah*, dan *Neraca Perdagangan*), menggunakan seluruh filter analisis, serta mengunduh tabel ke **Excel** dan grafik ke **PDF**.
2. **Filtering Data (`/filtering-data`):**
   - Gunakan halaman **Filtering Data** untuk menelusuri baris transaksi tingkat rinci (kode HS, komoditas, negara, pelabuhan, nilai US\$, berat bersih, dan periode) pada data `RILIS`.
   - Klik tombol **Detail** pada salah satu baris transaksi untuk melihat rincian lengkapnya.
3. **Analisis Perdagangan (`/analisis-perdagangan`):**
   - Menampilkan ringkasan analitik tahunan (Top 10 Komoditas, Top 10 Negara Mitra, Kontribusi Pelabuhan Utama, tren bulanan, dan indikator pertumbuhan) khusus untuk sumber Distribusi berstatus `RILIS`.
4. **Manajemen Data & Ekspor (`/manajemen-data`):**
   - Pegawai hanya melihat batch berstatus **`RILIS`**.
   - Pegawai dapat membuka halaman detail batch (`/manajemen-data/{batchId}`), mengunduh daftar batch ke Excel, dan mengunduh transaksi batch berstatus `RILIS` ke Excel.
5. **Batasan Akses Pegawai:**
   - Tidak melihat data `PRIVATE` maupun metadata jumlah batch `PRIVATE`/`Trash`.
   - Tidak memiliki akses ke **Upload Data**, **Trash Dokumen**, **Log Aktivitas**, fitur edit/rilis/hapus batch, maupun fitur komentar verifikasi. Mengakses URL fitur admin secara langsung akan ditolak sistem dengan **HTTP 403 (Akses Ditolak)**.

---

## 5. Panduan untuk **Viewer Eksekutif**

Peran **Viewer Eksekutif** ditujukan bagi pimpinan atau penelaah eksekutif yang memantau data `RILIS` maupun data pra-rilis (`PRIVATE`) dan memberikan catatan verifikasi tanpa mengubah data operasional.

1. **Melihat Data `RILIS` dan `PRIVATE` di Dashboard (`/dashboard`):**
   - Dashboard menampilkan penanda **Mode Eksekutif (`RILIS + PRIVATE`)** dan memungkinkan penelaahan data pra-publikasi sebelum dirilis resmi ke seluruh pegawai.
   - Seluruh filter, 4 tab analisis, serta ekspor **Excel** dan **PDF** berfungsi penuh pada cakupan `RILIS + PRIVATE`.
2. **Manajemen Data & Detail Batch (`/manajemen-data`, `/manajemen-data/{batchId}`):**
   - Dapat melihat daftar seluruh batch aktif (`RILIS` dan `PRIVATE`), memfilter menurut status, menelusuri transaksi rinci di halaman detail batch, serta mengunduh Excel daftar batch maupun Excel transaksi batch (`RILIS` dan `PRIVATE`).
3. **Filtering Data (`/filtering-data`) & Analisis Perdagangan (`/analisis-perdagangan`):**
   - Pada **Filtering Data**, Viewer Eksekutif dapat menelusuri transaksi `RILIS` maupun `PRIVATE` (termasuk memfilter khusus status `PRIVATE`).
   - Pada **Analisis Perdagangan**, indikator tahunan menampilkan data Distribusi berstatus `RILIS`.
4. **Memberikan Catatan / Komentar Verifikasi:**
   - Buka modal catatan pada baris batch di **Manajemen Data** (untuk batch aktif `RILIS`/`PRIVATE`).
   - Viewer Eksekutif dapat membaca riwayat diskusi, menulis catatan telaah baru (maks. 2.000 karakter), dan menghapus komentar miliknya sendiri.
5. **Batasan Akses Administrasi:**
   - Tidak dapat mengunggah file, mengedit metadata batch, mengubah status `PRIVATE` ↔ `RILIS`, menghapus ke Trash, memulihkan/menghapus permanen, atau membuka **Log Aktivitas** (`/activity-logs` akan mengalihkan kembali ke Dashboard atau mengembalikan pesan ditolak pada permintaan latar belakang).
