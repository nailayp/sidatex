# DRAF BUKU PANDUAN PENGGUNA (MANUAL BOOK FINAL REVISI 3)
# SISTEM INFORMASI DATA EKSPOR-IMPOR (SIDATEX)
## BADAN PUSAT STATISTIK PROVINSI RIAU

---

![Logo BPS](../../public/images/bps.png)

**SISTEM INFORMASI DATA EKSPOR-IMPOR (SIDATEX)**
*Panduan Operasional Pengolahan Data Mentah DBF/Excel, Validasi Transaksional, Agregasi Data Mart Dua Tingkat, Single Dashboard Statistik 4 Tab, Pemetaan Wilayah Spasial Leaflet.js, Diseminasi Data, dan Penyusunan Bahan Presentasi Berita Resmi Statistik (BRS)*

**BADAN PUSAT STATISTIK PROVINSI RIAU**
Jl. Pattimura No. 12, Pekanbaru, Riau 28131
Tahun: 2026
Status Dokumen: Draf Buku Panduan Pengguna (Edisi Revisi 1.2) — [PERLU KONFIRMASI BPS]

---

## LEMBAR INFORMASI DOKUMEN

| Item | Keterangan |
| :--- | :--- |
| **Nama Sistem** | Sistem Informasi Data Ekspor-Impor (SIDATEX) |
| **Instansi Pemilik** | Badan Pusat Statistik (BPS) Provinsi Riau |
| **Unit Penanggung Jawab** | Tim Fungsi Statistik Distribusi & Tim IPDS |
| **Jenis Dokumen** | Draf Buku Panduan Pengguna (*Draft User Manual Book*) |
| **Edisi / Versi** | Edisi Revisi 1.2 (November 2026) |
| **Status Dokumen** | Draf untuk Peninjauan dan Konfirmasi Internal BPS (*Under Review*) — [PERLU KONFIRMASI BPS] |
| **Metode & Kerangka Kerja** | Metodologi Resmi Statistik Perdagangan Luar Negeri BPS RI (Cakupan Distribusi & Neraca) |
| **Teknologi Utama** | PHP 8.3+ / Laravel 13, MySQL 8, Tailwind CSS 4, Alpine.js, Chart.js 4, Leaflet.js, SheetJS, DomPDF, PhpSpreadsheet |
| **Aktor Pengguna Utama** | 1. Super Admin<br>2. Pegawai BPS<br>3. Viewer Berkepentingan (Viewer Eksekutif) |
| **Dokumen Acuan** | Dokumentasi Proyek MENTARI BPS Riau, Buku Pedoman Konsep & Definisi Statistik Ekspor-Impor BPS RI, BTKI |

> [!NOTE]
> **Catatan Status Legalitas Dokumen:**
> Dokumen ini berstatus sebagai **Draf Buku Panduan Pengguna**. Seluruh klausul operasional resmi, penetapan alamat domain produksi, dan pengesahan tata naskah dinas kedinasan mengikuti arahan dan persetujuan pimpinan BPS Provinsi Riau `[PERLU KONFIRMASI BPS]`.

---

## DAFTAR ISI

- **LEMBAR INFORMASI DOKUMEN** ............................................... 2
- **DAFTAR ISI** ............................................................. 3
- **DAFTAR TABEL** ........................................................... 5
- **DAFTAR GAMBAR** .......................................................... 5
- **DAFTAR LAMPIRAN** ........................................................ 5
- **BAB I PENDAHULUAN** ...................................................... 6
  - 1.1 Latar Belakang & Urgensi Sistem ...................................... 6
  - 1.2 Tujuan dan Manfaat Aplikasi .......................................... 6
  - 1.3 Ruang Lingkup Sistem ................................................. 6
  - 1.4 Sasaran Pengguna Aplikasi ............................................ 7
  - 1.5 Landasan Metodologi Statistik Perdagangan Luar Negeri BPS ............ 7
  - 1.6 Istilah, Singkatan, dan Definisi Baku ................................ 8
- **BAB II KEBUTUHAN SISTEM DAN LINGKUNGAN OPERASIONAL** ..................... 9
  - 2.1 Persyaratan Perangkat Keras (Hardware Requirements) .................. 9
  - 2.2 Persyaratan Perangkat Lunak & Peramban Web (Browser Compatibility) ... 10
  - 2.3 Lingkungan Jaringan dan Keamanan Akses ............................... 9
  - 2.4 Alamat URL Akses Aplikasi ............................................ 9
- **BAB III MANAJEMEN PENGGUNA DAN HAK AKSES (RBAC)** ....................... 11
  - 3.1 Klasifikasi Tiga Peran Pengguna (Roles) ............................. 11
  - 3.2 Matriks Hak Akses Modul dan Fitur (RBAC Matrix) ..................... 12
  - 3.3 Siklus Hidup dan Status Data (DRAFT, PRIVATE, RILIS, TRASH) ......... 12
  - 3.4 Batasan Mutlak Pemisahan Metodologi Distribusi dan Neraca ........... 13
- **BAB IV PANDUAN OPERASIONAL — MODUL AUTENTIKASI** ........................ 15
  - 4.1 Tampilan Antarmuka Masuk (Login Screen) ............................. 15
  - 4.2 Prosedur Masuk ke Sistem (Login SOP) ................................ 15
  - 4.3 Pengalihan Halaman Otomatis Berbasis Peran .......................... 15
  - 4.4 Penanganan Kendala Masuk (Troubleshooting Login) .................... 16
  - 4.5 Prosedur Keluar Sistem Secara Aman (Logout SOP) ..................... 16
- **BAB V PANDUAN OPERASIONAL — SINGLE DASHBOARD STATISTIK** ................ 17
  - 5.1 Tata Letak dan Navigasi Dashboard Terintegrasi ...................... 17
  - 5.2 Penggunaan Pemisah Metodologi (Methodology Switcher: Distribusi vs Neraca) ... 16
  - 5.3 Penggunaan Pemisah Jenis Transaksi (Transaction Switcher: Ekspor, Impor, Neraca) ... 17
  - 5.4 Penggunaan Bilah Penyaring Horizontal (Horizontal Filter Bar) ....... 18
  - 5.5 Tab 1: Overview Global & Tren Makro Perdagangan Luar Negeri ......... 18
    - 5.5.1 Kartu Indikator Kunci Makro (KPI Cards) ......................... 18
    - 5.5.2 Formula dan Interpretasi 4 Indikator Pertumbuhan (MoM, QoQ, YoY, C-to-C) ... 18
    - 5.5.3 Grafik Tren Bulanan & Komposisi Sektoral Migas vs Non-Migas ..... 19
    - 5.5.4 Analisis 10 Komoditas Unggulan dan 10 Negara Mitra Dagang Utama ... 19
  - 5.6 Tab 2: Tabulasi Time Series Komoditas & Fitur Ekspor Excel (SheetJS) ... 19
  - 5.7 Tab 3: Detail Analisis Sektoral & Peta Interaktif Spasial Leaflet.js ... 19
    - 5.7.1 Peta Spasial 12 Kabupaten/Kota Provinsi Riau & Interaksi Popup ... 20
    - 5.7.2 Tiga Tabel Tabulasi Rincian (Negara Mitra, Golongan HS, Pelabuhan) ... 20
  - 5.8 Tab 4: Neraca Perdagangan (Trade Balance) ........................... 21
    - 5.8.1 Kartu Status Neraca Perdagangan (Surplus / Defisit / Seimbang) ... 21
    - 5.8.2 Deteksi & Peringatan Asimetri Periode Kumulatif ................. 21
    - 5.8.3 Tabulasi Ringkasan Neraca Perdagangan Bulanan ................... 22
- **BAB VI PANDUAN OPERASIONAL — PENGOLAHAN & PENGUNGGAHAN DATA** ........... 23
  - 6.1 Ketentuan dan Standar Format Berkas Mentah (DBF & Excel) ............ 23
  - 6.2 Prosedur Pengunggahan Data Mentah 6 Tahap (Wizard Stepper) .......... 23
    - 6.2.1 Tahap 1: Pemilihan Berkas dan Penetapan Parameter ............... 23
    - 6.2.2 Tahap 2: Pemeriksaan Byte Header dan Pencegahan Duplikasi ....... 23
    - 6.2.3 Tahap 3: Validasi Struktur Kolom Wajib dan Resolusi Kode Pelabuhan ... 24
    - 6.2.4 Tahap 4: Pratinjau Sampel Data Mentah (Data Preview) ............ 24
    - 6.2.5 Tahap 5: Pemrosesan Agregasi Data Mart Analitis ................. 24
    - 6.2.6 Tahap 6: Penyimpanan Transaksional Atomik ke Basis Data ......... 24
  - 6.3 Prosedur Khusus Pengunggahan Berkas Neraca BRS (.xlsx) .............. 25
  - 6.4 Aturan Validasi Master HS: Penolakan Galat Distribusi & Toleransi Unmapped Neraca ... 27
- **BAB VII PANDUAN OPERASIONAL — MANAJEMEN DATA, PEMULIHAN & JEJAK AUDIT** ... 28
  - 7.1 Panel Ringkasan Dokumen dan Tabel Riwayat Batch ..................... 27
  - 7.2 Prosedur Alih Status Publikasi Data (Toggle Release: PRIVATE <-> RILIS) ... 28
  - 7.3 Pengelolaan Catatan dan Telaah Reviewer Internal .................... 28
  - 7.4 Layanan Diseminasi & Ekspor Multi-Format ............................ 29
    - 7.4.1 Ekspor Data Transaksi Mikro ke File Excel (.xlsx) Streaming ..... 29
    - 7.4.2 Ekspor Grafik Vektor Dashboard ke PDF ............................. 29
    - 7.4.3 Tampilan Cetak Dokumen Ringkasan (Print View) ................... 29
  - 7.5 Pengelolaan Kotak Sampah & Pemulihan Data (Trash Management) ........ 29
    - 7.5.1 Konsep Isolasi Data Terhapus Lunak (Soft Delete) ................ 30
    - 7.5.2 Prosedur Pemulihan Data (Restore Batch) ......................... 30
    - 7.5.3 Prosedur Penghapusan Permanen (Force Delete) .................... 30
  - 7.6 Eksplorasi & Penyaringan Data Mikro Granular (/filtering-data) ...... 30
  - 7.7 Pengawasan Jejak Audit Sistem (/activity-logs) ...................... 31
- **BAB VIII FAQ, PENANGANAN KENDALA & KONTAK BANTUAN** ..................... 33
  - 8.1 Pertanyaan yang Sering Diajukan (FAQ) ............................... 33
  - 8.2 Matriks Penanganan Masalah Teknis Operasional (Troubleshooting) ..... 33
  - 8.3 Kontak Tim Pengembang dan Dukungan Teknis BPS Provinsi Riau ......... 33
- **LAMPIRAN** .............................................................. 34
  - Lampiran 1: Glosarium Istilah Statistik & Kepabeanan .................... 34
  - Lampiran 2: Master Kode Pelabuhan Utama di Provinsi Riau (Sesuai Basis Data) ... 35
  - Lampiran 3: Master Kodifikasi 12 Kabupaten/Kota di Provinsi Riau ........ 35
  - Lampiran 4: Format Baku Struktur Kolom Berkas DBF dan Spreadsheet Neraca ... 36

---

## DAFTAR TABEL

- Tabel 1.1 Glosarium Singkatan dan Istilah Baku Sistem ...................... 8
- Tabel 2.1 Spesifikasi Perangkat Keras Minimum dan Rekomendasi .............. 9
- Tabel 2.2 Kompatibilitas Peramban Web (Web Browser) ........................ 9
- Tabel 2.3 Daftar Alamat URL Akses Lingkungan Aplikasi ...................... 9
- Tabel 3.1 Klasifikasi Tiga Peran Pengguna SIDATEX ......................... 11
- Tabel 3.2 Matriks Hak Akses Peran Pengguna (RBAC Matrix) .................. 12
- Tabel 3.3 Matriks Status Siklus Hidup Data SIDATEX ........................ 13
- Tabel 5.1 Definisi dan Formula Indikator Pertumbuhan BPS .................. 19
- Tabel 6.1 Spesifikasi Berkas Mentah Ekspor-Impor yang Didukung ............ 23
- Tabel 8.1 Matriks Penanganan Kendala Operasional dan Solusi Teknis ........ 33
- Tabel L.1 Glosarium Lengkap Istilah Teknis Kepabeanan dan Statistik ....... 34
- Tabel L.2 Master Kodifikasi Pelabuhan Muat dan Bongkar Riau (Basis Data) ... 35
- Tabel L.3 Master Kodifikasi Kabupaten dan Kota Provinsi Riau .............. 36
- Tabel L.4.1 Kamus Data Struktur Kolom DBF Ekspor Distribusi (13 Kolom) .... 37
- Tabel L.4.2 Kamus Data Struktur Kolom DBF Impor Distribusi (13 Kolom) ..... 38
- Tabel L.4.3 Format Header Lembar Kerja Spreadsheet Neraca BRS (.xlsx) ..... 38

---

## DAFTAR GAMBAR

- Gambar 3.1 Diagram Alur Siklus Hidup dan Status Data Transaksi SIDATEX .... 13
- Gambar 4.1 Antarmuka Halaman Masuk Sistem (Login) ......................... 15
- Gambar 5.1 Single Dashboard Statistik — Tab 1 Overview Global & Tren ...... 17
- Gambar 5.2 Pembesaran Switcher Metodologi dan Switcher Jenis Transaksi .... 17
- Gambar 5.3 Bilah Penyaring Horizontal (Horizontal Filter Bar) ............. 18
- Gambar 5.4 Single Dashboard Statistik — Tab 2 Tabulasi Time Series Komoditas ... 19
- Gambar 5.5 Single Dashboard Statistik — Tab 3 Pemetaan Spasial Wilayah Leaflet.js ... 20
- Gambar 5.6 Tiga Tabel Tabulasi Rincian Daerah pada Tab 3 .................. 21
- Gambar 5.7 Single Dashboard Statistik — Tab 4 Neraca Perdagangan (Trade Balance) ... 21
- Gambar 5.8 Notifikasi Peringatan Deteksi Asimetri Periode Kumulatif ....... 21
- Gambar 6.1 Antarmuka Pengunggahan Data — Langkah 1 Pemilihan Berkas ....... 23
- Gambar 6.2 Antarmuka Pengunggahan Data — Langkah 3 & 4 Validasi dan Pratinjau ... 25
- Gambar 6.3 Antarmuka Pengunggahan Data — Langkah 5 & 6 Hasil Agregasi Mart ... 26
- Gambar 6.4 Antarmuka Khusus Pengunggahan Berkas Neraca BRS (.xlsx) ........ 25
- Gambar 7.1 Antarmuka Manajemen Data Batch Dokumen dan Panel Stat Cards .... 27
- Gambar 7.2 Modal Konfirmasi Alih Status Publikasi (PRIVATE <-> RILIS) ..... 28
- Gambar 7.3 Panel Catatan dan Telaah Reviewer Internal ..................... 28
- Gambar 7.4 Antarmuka Kotak Sampah & Pemulihan Data (Trash Data) ........... 30
- Gambar 7.5 Antarmuka Penyaringan Data Mikro Transaksi (/filtering-data) ... 32
- Gambar 7.6 Modal Rincian Lengkap Satu Transaksi Mikro Komoditas ........... 31
- Gambar 7.7 Antarmuka Jejak Audit Pengguna (/activity-logs) ................ 32



## DAFTAR LAMPIRAN

- Lampiran 1: Glosarium Lengkap Istilah Teknis Kepabeanan dan Statistik ..... 34
- Lampiran 2: Master Kode Pelabuhan Utama di Provinsi Riau (Sesuai Basis Data) ... 35
- Lampiran 3: Master Kodifikasi 12 Kabupaten/Kota di Provinsi Riau .......... 35
- Lampiran 4: Format Baku Struktur Kolom Berkas DBF dan Spreadsheet Neraca ... 36

---

# BAB I: PENDAHULUAN

## 1.1 Latar Belakang & Urgensi Sistem
Statistik Perdagangan Luar Negeri (Ekspor dan Impor) merupakan salah satu indikator ekonomi makro paling strategis yang disusun dan dirilis secara rutin oleh Badan Pusat Statistik (BPS) Republik Indonesia, termasuk BPS Provinsi Riau. Sebagai salah satu provinsi dengan kontribusi ekspor terbesar di Indonesia—terutama ditopang oleh komoditas perkebunan (kelapa sawit dan produk fraksinya), kehutanan (bubur kertas/pulp dan kertas), serta minyak bumi dan gas (migas)—Provinsi Riau membutuhkan sistem informasi yang handal, cepat, akurat, dan transparan untuk mengelola data transaksional kepabeanan yang bervolume besar.

Sebelum hadirnya **SIDATEX (Sistem Informasi Data Ekspor-Impor)**, pengolahan data mentah berbasis berkas biner dBase (.dbf) yang bersumber dari Direktorat Jenderal Bea dan Cukai (DJBC) serta BPS RI menghadapi sejumlah tantangan operasional:
1. **Risiko Ketidakseragaman Angka:** Potensi pencampuran metodologis yang keliru antara arus barang fisik pelabuhan (*Distribusi*) dan asal komoditas daerah (*Neraca*).
2. **Keterbatasan Alat Analisis:** Pengolahan manual menggunakan spreadsheet konvensional memakan waktu lama, rentan terhadap kesalahan rumus (*human error*), dan sulit menyajikan tren multi-tahun secara instan.
3. **Penyusunan Berita Resmi Statistik (BRS):** Pembuatan slide presentasi dan tabel publikasi bulanan memerlukan input manual berulang yang memperlambat batas waktu (*deadline*) rilis data.
4. **Keamanan dan Tata Kelola Data:** Belum tersedianya sistem yang mengisolasi data mentah yang masih dalam tahap penelaahan internal (*PRIVATE*) dengan data resmi yang telah disetujui untuk publikasi umum (*RILIS*).

Untuk menjawab kebutuhan tersebut, BPS Provinsi Riau mengembangkan **SIDATEX** sebagai sistem informasi terintegrasi guna mengotomatisasi rantai pengolahan, validasi, pemantauan dasbor, dan diseminasi data ekspor-impor secara terpadu.

## 1.2 Tujuan dan Manfaat Aplikasi
Penerapan aplikasi SIDATEX bertujuan untuk:
- **Otomatisasi Validasi dan Agregasi:** Memproses berkas mentah DBF/Excel secara otomatis, memvalidasi integritas kolom kepabeanan, dan membangun tabel analitis *Two-Tier Data Mart* tanpa komputasi manual.
- **Penerapan Standar Metodologi Baku BPS:** Menjamin kepatuhan mutlak terhadap pemisahan konsep Distribusi (POD/KDPROV) dan konsep Neraca (PROVORIG/KPPBC).
- **Diseminasi Data Cepat dan Interaktif:** Menyediakan *Single Dashboard Statistik* dengan 4 tab komprehensif, grafik tren, tabulasi time series, dan peta spasial interaktif 12 Kabupaten/Kota di Riau.
- **Efisiensi Penerbitan BRS:** Memfasilitasi ekspor instan grafik vektor ke format PDF dan ekspor data tabulasi ke Excel (.xlsx) langsung dari Dashboard maupun Manajemen Data sebagai bahan pendukung penyusunan materi presentasi BRS oleh staf.
- **Akuntabilitas dan Keamanan Sistem:** Menerapkan pembatasan peran (*Role-Based Access Control*), mekanisme *soft delete* berbasis Kotak Sampah (*Trash*), serta pencatatan jejak audit (*Activity Logs*) yang lengkap.

## 1.3 Ruang Lingkup Sistem
Ruang lingkup fungsional aplikasi SIDATEX mencakup:
1. **Modul Pengunggahan & Validasi Transaksional:** Pementasan berkas DBF/Excel hingga 50 MB, pemeriksaan byte header, resolusi kode pelabuhan ketat, dan penanganan validasi kode HS.
2. **Arsitektur Agregasi Data Mart Dua Tingkat:**
   - *Tier Transaksional:* Penyimpanan baris data granular ke tabel `distribusi_transactions` dan `neraca_transactions`.
   - *Tier Analitis:* Tabel ringkasan siap saji `monthly_trade_summaries` dan `brs_indicator_summaries`.
3. **Single Dashboard Statistik Terpadu:** Penyajian indikator perdagangan melalui 4 tab (Overview Global, Time Series Komoditas, Detail Analisis & Pemetaan Wilayah, dan Neraca Perdagangan) dengan filter dinamis 8 dimensi.
4. **Manajemen Dokumen & Batch:** Pelabelan status rilis publik, catatan reviewer penelaahan internal, soft delete, dan modul pemulihan data terhapus.
5. **Eksplorasi Mikro Transaksi & Diseminasi Ekspor:** Pencarian granular per baris PEB/PIB, ekspor streaming data mikro Excel, serta ekspor PDF grafik dan tabulasi langsung dari Dashboard.
6. **Manajemen Jejak Audit:** Perekaman aktivitas login, pengunggahan, publikasi, penghapusan, dan ekspor.

> [!IMPORTANT]
> **Batasan Ruang Lingkup Sistem:**
> Aplikasi SIDATEX berfokus pada pengolahan, analisis, dan diseminasi data statistik resmi perdagangan luar negeri. Aplikasi ini **tidak mencakup fitur percakapan AI (*AI Chatbot*)**. Pengelolaan akun pengguna baru dan penambahan master data dilakukan secara terpusat oleh administrator basis data/IT demi menjaga integritas sistem.

## 1.4 Sasaran Pengguna Aplikasi
Aplikasi SIDATEX dirancang khusus untuk tiga kelompok pengguna resmi di lingkungan internal Badan Pusat Statistik (BPS):
1. **Super Admin (Role 1):** Operator pengolahan dan penanggung jawab teknis data di Tim Statistik Distribusi BPS Provinsi Riau yang bertugas melakukan pengunggahan berkas mentah DBF dan Excel, validasi integritas struktur data, pengelolaan batch dokumen, alih status publikasi (*Toggle Release*), serta pemulihan data pada Kotak Sampah (*Trash*).
2. **Pegawai BPS (Role 2):** Seluruh staf fungsional statistisi, analis data, dan pegawai di lingkungan BPS Provinsi Riau serta BPS Kabupaten/Kota se-Provinsi Riau yang membutuhkan akses baca (*read-only*) terhadap data resmi berstatus `RILIS` untuk keperluan analisis ekonomi, penelusuran data mikro, tabulasi time series, dan ekspor data transaksi ke spreadsheet Excel.
3. **Viewer Berkepentingan / Viewer Eksekutif (Role 3):** Kepala BPS Provinsi Riau, Ketua Tim Statistik Distribusi, dan jajaran pimpinan yang memerlukan akses pemantauan Single Dashboard eksekutif untuk menelaah data resmi `RILIS` maupun draf data internal `PRIVATE` sebelum diterbitkan secara resmi dalam Berita Resmi Statistik (BRS), serta dapat memberikan catatan telaah reviewer.

> [!NOTE]
> **Status Pengguna Belum Terautentikasi (Guest / Tamu):**
> Pengguna yang belum login (*guest*) **bukan merupakan peran (role) pengguna resmi** di dalam aplikasi SIDATEX, melainkan kondisi sebelum terautentikasi. Sistem SIDATEX menerapkan perlindungan akses tertutup di mana seluruh antarmuka kerja mewajibkan autentikasi aktif; setiap upaya akses tanpa sesi login yang valid akan langsung dialihkan (*HTTP 302 Redirect*) ke halaman Masuk (`/login`).

## 1.5 Landasan Metodologi Statistik Perdagangan Luar Negeri BPS
Sistem SIDATEX dibangun berlandaskan pedoman resmi Badan Pusat Statistik Republik Indonesia mengenai statistik ekspor dan impor:
1. **Sumber Data Kepabeanan:** Data statistik bersumber dari dokumen Pemberitahuan Ekspor Barang (PEB) dan Pemberitahuan Impor Barang (PIB) yang diterbitkan oleh Direktorat Jenderal Bea dan Cukai (DJBC) Kementerian Keuangan RI, yang telah diverifikasi dan divalidasi oleh BPS RI.
2. **Sistem Perdagangan Luar Negeri (Trade System):**
   - Menggunakan *General Trade System* untuk mencakup seluruh arus barang yang masuk atau keluar dari batas wilayah kepabeanan Indonesia.
3. **Valuasi Nilai Transaksi:**
   - **Ekspor:** Dinilai berdasarkan *Free on Board* (FOB) dalam mata uang Dolar Amerika Serikat (USD).
   - **Impor:** Dinilai berdasarkan *Cost, Insurance, and Freight* (CIF) dalam mata uang Dolar Amerika Serikat (USD).
4. **Dua Pendekatan Metodologi Perdagangan Daerah:**
   - **Pendekatan Distribusi (Pelabuhan Fisik):** Menghitung transaksi barang yang dimuat melalui pelabuhan laut/udara di wilayah administratif Provinsi Riau (indikator *Port of Discharge/POD* untuk ekspor dan *KDPROV* untuk impor), tanpa memandang dari provinsi mana barang tersebut diproduksi.
   - **Pendekatan Neraca (Asal Produksi Daerah):** Menghitung transaksi barang yang dihasilkan/diproduksi di wilayah administratif Provinsi Riau (indikator *Province of Origin/PROVORIG* = Riau), terlepas dari apakah barang tersebut diekspor melalui pelabuhan di dalam Riau (misal: Dumai) atau pelabuhan di luar Riau (misal: Tanjung Priok, Belawan).
   - **ATURAN MUTLAK METODOLOGIS:** Angka Distribusi dan Neraca memiliki *universe* data yang berbeda. **Sistem melarang keras penggabungan atau penjumlahan kedua angka ini menjadi satu kesatuan angka total.**

## 1.6 Istilah, Singkatan, dan Definisi Baku

*Tabel 1.1 Glosarium Singkatan dan Istilah Baku Sistem*

| No | Singkatan / Istilah | Definisi Lengkap & Makna Operasional dalam SIDATEX |
| :---: | :--- | :--- |
| **1** | **BPS** | Badan Pusat Statistik; lembaga pemerintah non-kementerian yang menyelenggarakan kegiatan statistik nasional. |
| **2** | **BRS** | Berita Resmi Statistik; publikasi berkala resmi BPS yang memuat rilis data statistik strategis bulanan, termasuk ekspor-impor. |
| **3** | **DBF** | *dBase File Format*; format berkas biner basis data terstruktur (.dbf) yang digunakan BPS RI untuk mendistribusikan data mentah transaksi ekspor dan impor. |
| **4** | **FOB** | *Free on Board*; metode penilaian transaksi ekspor barang yang memperhitungkan nilai barang sampai di atas kapal di pelabuhan muat. |
| **5** | **CIF** | *Cost, Insurance, and Freight*; metode penilaian transaksi impor barang yang memperhitungkan harga barang, biaya asuransi, dan ongkos angkut sampai di pelabuhan tujuan. |
| **6** | **PEB** | Pemberitahuan Ekspor Barang; dokumen kepabeanan yang diajukan oleh eksportir kepada Kantor Pabean untuk mengeluarkan barang ekspor. |
| **7** | **PIB** | Pemberitahuan Impor Barang; dokumen kepabeanan yang diajukan oleh importir kepada Kantor Pabean untuk memasukkan barang impor. |
| **8** | **HS Code** | *Harmonized System Code*; sistem penomoran dan kodifikasi barang standar internasional yang diatur oleh *World Customs Organization* (WCO) dan diadopsi dalam BTKI. |
| **9** | **HS2** | Kode HS tingkat 2-digit (Golongan Barang / Bab / Chapter 01 s.d. 99). |
| **10** | **MoM** | *Month-to-Month*; persentase pertumbuhan nilai atau volume pada bulan tertentu dibandingkan terhadap bulan tepat sebelumnya. |
| **11** | **QoQ** | *Quarter-to-Quarter*; persentase pertumbuhan nilai atau volume pada triwulan tertentu dibandingkan terhadap triwulan tepat sebelumnya. |
| **12** | **YoY** | *Year-on-Year*; persentase pertumbuhan nilai atau volume pada bulan/triwulan tertentu dibandingkan terhadap periode yang sama pada tahun sebelumnya. |
| **13** | **C-to-C** | *Cumulative-to-Cumulative*; persentase perbandingan kumulatif tahun berjalan sampai dengan bulan tertentu terhadap periode kumulatif yang sama pada tahun sebelumnya. |
| **14** | **POD** | *Port of Discharge / Port of Loading*; kode pelabuhan tempat barang dimuat atau dibongkar. |
| **15** | **PROVORIG** | *Province of Origin*; kode provinsi tempat barang diproduksi atau berasal. |
| **16** | **KDPROV** | Kode Provinsi; kodifikasi wilayah administratif provinsi pelabuhan bongkar barang impor. |
| **17** | **KPPBC** | Kantor Pengawasan dan Pelayanan Bea dan Cukai; kantor pabean yang mengawasi arus lalu lintas barang ekspor dan impor. |
| **18** | **Data Mart** | Struktur basis data analitis bertingkat yang dioptimalkan untuk kueri cepat agregasi statistik tanpa membebani tabel transaksional mentah. |
| **19** | **Soft Delete** | Mekanisme penghapusan data secara logis tanpa menghapus rekaman fisik dari basis data, memungkinkan data dipulihkan kembali melalui modul Kotak Sampah (*Trash*). |

---

# BAB II: KEBUTUHAN SISTEM DAN LINGKUNGAN OPERASIONAL

## 2.1 Persyaratan Perangkat Keras (Hardware Requirements)
Aplikasi SIDATEX dirancang dengan arsitektur web modern yang responsif. Kebutuhan perangkat keras minimum dan rekomendasi untuk pengoperasian sistem adalah sebagai berikut:

*Tabel 2.1 Spesifikasi Perangkat Keras Minimum dan Rekomendasi*

| Komponen | Spesifikasi Minimum | Spesifikasi Rekomendasi |
| :--- | :--- | :--- |
| **Perangkat Komputer** | PC Desktop, Laptop, atau Tablet Kerja | PC Desktop / Laptop Modern (Intel Core i5 Gen 10+ / AMD Ryzen 5+) |
| **Prosesor (CPU)** | Dual Core 2.0 GHz | Quad Core 2.5 GHz atau lebih tinggi |
| **Memori (RAM)** | 4 GB DDR4 | 8 GB DDR4 / DDR5 atau lebih tinggi |
| **Ruang Penyimpanan** | Sisa ruang kosong 1 GB pada drive lokal | Sisa ruang kosong 5 GB SSD |
| **Resolusi Layar** | 1280 x 720 piksel (HD) | 1920 x 1080 piksel (Full HD) untuk visualisasi dashboard optimal |
| **Perangkat Input** | Keyboard dan Mouse / Touchpad | Keyboard, Mouse dengan scroll wheel |

## 2.2 Persyaratan Perangkat Lunak & Peramban Web (Browser Compatibility)
Pengguna tidak perlu memasang perangkat lunak desktop khusus untuk menjalankan SIDATEX. Aplikasi diakses menggunakan peramban web modern yang mendukung standar HTML5, CSS Grid/Flexbox, JavaScript ES6+, dan WebGL:

*Tabel 2.2 Kompatibilitas Peramban Web (Web Browser)*

| Peramban Web (Browser) | Status Dukungan | Versi Minimum yang Didukung |
| :--- | :---: | :--- |
| **Google Chrome** | Sangat Direkomendasikan | Versi 100 ke atas |
| **Microsoft Edge (Chromium)** | Sangat Direkomendasikan | Versi 100 ke atas |
| **Mozilla Firefox** | Didukung Penuh | Versi 95 ke atas |
| **Apple Safari** | Didukung Penuh | Versi 15 ke atas |
| **Opera Browser** | Didukung Penuh | Versi 85 ke atas |

> [!WARNING]
> Peramban lawas seperti **Internet Explorer (IE 11)** sudah tidak didukung karena tidak memiliki engine JavaScript modern yang dibutuhkan oleh Leaflet.js, Alpine.js, dan Chart.js 4.

## 2.3 Lingkungan Jaringan dan Keamanan Akses
- **Jaringan Internal (LAN/VPN):** Aplikasi beroperasi pada lingkungan jaringan intranet BPS Provinsi Riau atau melalui sambungan Virtual Private Network (VPN) BPS yang terenkripsi.
- **Kecepatan Koneksi Internet/Intranet:** Direkomendasikan memiliki bandwidth stabil minimal **2 Mbps** untuk kelancaran rendering peta spasial dan pengunggahan berkas DBF/Excel hingga 50 MB.

## 2.4 Alamat URL Akses Aplikasi
Alamat akses aplikasi SIDATEX ditetapkan sebagai berikut:

*Tabel 2.3 Daftar Alamat URL Akses Lingkungan Aplikasi*

| Lingkungan Sistem | Format Alamat URL | Keterangan & Aksesibilitas |
| :--- | :--- | :--- |
| **Produksi Resmi BPS** | `[ALAMAT_DOMAIN_INTERNAL_BPS]` | Jaringan Intranet BPS Riau / VPN Resmi `[PERLU KONFIRMASI BPS]` |
| **Pengujian / Simulasi Lokal** | `http://sidatex.test` atau `http://localhost:8000` | Server simulasi dan pengujian internal |

- **Lingkungan Produksi / Jaringan Internal Resmi:** `[ALAMAT_DOMAIN_INTERNAL_BPS]` *(Alamat server produksi resmi ditetapkan dan diinformasikan oleh Administrator Jaringan / Tim IT BPS Provinsi Riau — [PERLU KONFIRMASI BPS]).*
- **Lingkungan Pengujian & Simulasi Internal:** Disesuaikan dengan konfigurasi server lokal pengujian instansi (contoh: `http://sidatex.test/` atau `http://localhost:8000/`).

---

# BAB III: MANAJEMEN PENGGUNA DAN HAK AKSES (RBAC)

## 3.1 Klasifikasi Tiga Peran Pengguna (Roles)
SIDATEX mengimplementasikan sistem pengendalian akses berbasis peran (*Role-Based Access Control*) yang membagi pengguna ke dalam tiga tingkatan wewenang:

*Tabel 3.1 Klasifikasi Tiga Peran Pengguna SIDATEX*

| ID Peran | Nama Peran Resmi | Deskripsi Tanggung Jawab & Hak Operasional | Akun Ilustrasi Panduan |
| :---: | :--- | :--- | :---: |
| **Role 1** | **Super Admin** | Pengelola utama pengolahan data mentah, validasi berkas DBF/Excel, persetujuan publikasi status rilis, pemulihan data Kotak Sampah, dan pengelolaan batch. | `superadmin_sidatex` *(Contoh)* |
| **Role 2** | **Pegawai BPS** | Staf fungsional statistisi dan analis yang mengakses data resmi berstatus `RILIS` pada Single Dashboard, filtering data mikro, analisis perdagangan, dan ekspor data. | `pegawai_bps` *(Contoh)* |
| **Role 3** | **Viewer Berkepentingan (Viewer Eksekutif)** | Pimpinan BPS Riau dan ketua tim statistik yang memantau data resmi `RILIS` serta draf data internal `PRIVATE` sebelum publikasi resmi BRS. | `eksekutif_bps` *(Contoh)* |

> [!IMPORTANT]
> **Pemberitahuan Akun Pengguna & Ketentuan Tamu (Guest):**
> 1. Nama pengguna `superadmin_sidatex`, `pegawai_bps`, dan `eksekutif_bps` yang tercantum di atas merupakan **akun contoh/ilustrasi** untuk keperluan penyusunan panduan operasional ini. Akun resmi bagi pengguna aplikasi diterbitkan, dikonfigurasi, dan diberikan secara langsung oleh Administrator Sistem / Tim IT BPS Provinsi Riau. Panduan ini tidak mencantumkan kata sandi asli demi menjaga kerahasiaan dan keamanan sistem.
> 2. **Tamu (Guest) Bukan Merupakan Peran Resmi:** Kondisi pengguna yang belum melakukan login (*unauthenticated guest*) tidak dimasukkan ke dalam tabel peran pengguna resmi. Pengguna belum login tidak memiliki hak akses ke modul apa pun di dalam sistem dan otomatis diarahkan (*HTTP 302 Redirect*) ke halaman login (`/login`).

## 3.2 Matriks Hak Akses Modul dan Fitur (RBAC Matrix)

*Tabel 3.2 Matriks Hak Akses Peran Pengguna Resmi (RBAC Matrix)*

| Modul / Fitur Aplikasi | Alamat URL / Akses | Pegawai BPS (Role 2) | Viewer Berkepentingan (Role 3) | Super Admin (Role 1) |
| :--- | :--- | :---: | :---: | :---: |
| **Halaman Masuk (Login)** | `/login` | Form Login / Redirect Dashboard | Form Login / Redirect Dashboard | Form Login / Redirect Upload |
| **Dashboard Statistik (Mode RILIS)** | `/dashboard` | **Akses Penuh** | **Akses Penuh** | **Akses Penuh** |
| **Dashboard Statistik (Mode Eksekutif)** | `/dashboard` | Ditolak (Otomatis Mode RILIS) | **Akses Penuh (RILIS & PRIVATE)** | **Akses Penuh (Semua Status)** |
| **Unggah Data Mentah DBF** | `/upload-data` | Ditolak (HTTP 403 Forbidden) | Ditolak (HTTP 403 Forbidden) | **Akses Penuh (Wizard 6 Langkah)** |
| **Unggah Neraca BRS Khusus (.xlsx)** | `/neraca/upload` | Ditolak (HTTP 403 Forbidden) | Ditolak (HTTP 403 Forbidden) | **Akses Penuh** |
| **Daftar Riwayat Batch Dokumen** | `/manajemen-data` | Lihat Batch `RILIS` Saja | Lihat Batch `RILIS` & `PRIVATE` | **Akses Penuh (Semua Batch)** |
| **Alih Status Publikasi (Toggle Release)** | Aksi Modal `/toggle-release` | Ditolak (HTTP 403 Forbidden) | Ditolak (HTTP 403 Forbidden) | **Akses Penuh (Hak Eksklusif)** |
| **Ubah Metadata Dokumen Batch** | Aksi Modal `/update` | Ditolak (HTTP 403 Forbidden) | Ditolak (HTTP 403 Forbidden) | **Akses Penuh** |
| **Hapus Batch ke Kotak Sampah** | Aksi Modal `/delete` | Ditolak (HTTP 403 Forbidden) | Ditolak (HTTP 403 Forbidden) | **Akses Penuh (Soft Delete)** |
| **Catatan Telaah Reviewer Internal** | Panel `#modal-komentar` | Hanya Baca (Batch `RILIS`) | **Baca & Tambah Catatan** | **Akses Penuh (Baca, Buat, Hapus)** |
| **Ekspor Transaksi Mikro Excel (.xlsx)** | `/manajemen-data/{id}/export` | Unduh Batch `RILIS` Saja | Unduh Batch `RILIS` & `PRIVATE` | **Akses Penuh (Semua Batch)** |
| **Ekspor Grafik PDF & Tabel Excel Dashboard** | `/dashboard/export/pdf` & `/excel` | Unduh Data `RILIS` Saja | Unduh Data `RILIS` & `PRIVATE` | **Akses Penuh (Semua Data Aktif)** |
| **Kotak Sampah (Trash Data)** | `/trash-data` | Ditolak (HTTP 403 Forbidden) | Ditolak (HTTP 403 Forbidden) | **Akses Penuh** |
| **Pulihkan Data (Restore Batch)** | Aksi Tombol `/restore` | Ditolak (HTTP 403 Forbidden) | Ditolak (HTTP 403 Forbidden) | **Akses Penuh** |
| **Hapus Permanen (Force Delete)** | Aksi Tombol `/force-delete` | Ditolak (HTTP 403 Forbidden) | Ditolak (HTTP 403 Forbidden) | **Akses Penuh** |
| **Penyaringan Data Mikro Granular** | `/filtering-data` | Data Batch `RILIS` Saja | Data Batch `RILIS` & `PRIVATE` | **Akses Penuh (Semua Data)** |
| **Analisis Perdagangan** | `/analisis-perdagangan` | **Akses Baca** | **Akses Baca** | **Akses Penuh** |
| **Log Aktivitas Jejak Audit** | `/activity-logs` | Akses Terbatas (Akun Sendiri) | Ditolak (Redirect Dashboard) | **Akses Penuh (Seluruh Sistem)** |

## 3.3 Siklus Hidup dan Status Data (DRAFT, PRIVATE, RILIS, TRASH)
Dalam aplikasi SIDATEX, data transaksi melewati 4 status siklus hidup yang terdefinisi ketat dalam basis data operasional:

![Diagram Alur Siklus Hidup dan Status Data SIDATEX](screenshots/diagram_status_data.png)
*Gambar 3.1 Diagram Alur Siklus Hidup dan Status Data Transaksi SIDATEX*

Keterangan rinci siklus hidup data pada Gambar 3.1:

*Tabel 3.3 Matriks Status Siklus Hidup Data Transaksi SIDATEX*

| Status Data | Definisi & Posisi Data | Hak Akses Pengguna | Dampak pada Dashboard | Tindakan Lanjutan |
| :---: | :--- | :--- | :--- | :--- |
| **DRAFT** | Data pratinjau sementara hasil parsing biner berkas DBF/Excel pada tahapan preview wizard sebelum disimpan ke basis data. | Hanya terlihat sementara oleh Super Admin pada sesi upload. | Belum masuk ke data mart analitis; tidak tampil pada dashboard mana pun. | Klik "Simpan ke Sistem" untuk menyimpan ke status `PRIVATE`, atau batalkan upload. |
| **PRIVATE** | Data telah divalidasi dan disimpan permanen secara transaksional ke basis data, namun masih berada dalam tahap telaah dan verifikasi internal tim statistik BPS. **Bukan merupakan data rilis resmi.** | Khusus Super Admin dan Viewer Berkepentingan (Viewer Eksekutif). Pegawai BPS dilarang mengakses data ini. | Tampil pada Single Dashboard **hanya dalam Mode Eksekutif** untuk keperluan telaah internal pra-rilis BRS. | Penelaahan angka oleh pimpinan, diskusi melalui panel catatan telaah, kemudian Super Admin mengklik tombol "Publikasikan". |
| **RILIS** | Data resmi Berita Resmi Statistik (BRS) yang telah disetujui oleh pimpinan dan dialihkan statusnya oleh Super Admin. | Seluruh pengguna terautentikasi resmi (Super Admin, Pegawai BPS, Viewer Eksekutif). | Aktif secara penuh pada Single Dashboard dalam **Mode RILIS** dan Mode Eksekutif. Menjadi satu-satunya rujukan resmi angka perdagangan luar negeri BPS. | Menjadi dasar analisis resmi, siap diekspor ke PDF grafik atau spreadsheet Excel sebagai rujukan penyusunan paparan BRS secara manual oleh staf BPS. |
| **TRASH** | Batch data yang telah dihapus secara lunak (*soft delete*) dari daftar aktif oleh Super Admin akibat koreksi berkas atau pembatalan data. | Khusus Super Admin melalui modul Kotak Sampah (`/trash-data`). | Otomatis diisolasi secara total dan dikeluarkan dari seluruh kalkulasi Single Dashboard serta kueri filtering data mikro. | Super Admin dapat melakukan **Restore** (memulihkan batch ke daftar aktif beserta rekalkulasi data mart) atau **Force Delete** (menghapus permanen secara fisik). |

## 3.4 Batasan Mutlak Pemisahan Metodologi Distribusi dan Neraca
Aplikasi SIDATEX menerapkan batasan metodologis yang ketat (*methodological guardrails*) pada sisi komputasi backend dan antarmuka frontend:
- **Larangan Agregasi Silang:** Angka transaksi dengan cakupan Distribusi tidak dapat digabungkan atau dijumlahkan dengan angka transaksi cakupan Neraca.
- **Pemisahan Switcher:** Seluruh tampilan dashboard, tabel tabulasi, dan ekspor data diatur oleh pemilih metodologi (*Methodology Switcher*) yang independen.

---

# BAB IV: PANDUAN OPERASIONAL — MODUL AUTENTIKASI

## 4.1 Tampilan Antarmuka Masuk (Login Screen)
Halaman masuk SIDATEX menyajikan tampilan modern dengan latar belakang visual kantor BPS Provinsi Riau yang elegan, header identitas lembaga, dan kartu formulir login berkeamanan tinggi.

![Halaman Masuk SIDATEX](screenshots/01_halaman_login.png)
*Gambar 4.1 Antarmuka Halaman Masuk Sistem (Login) SIDATEX BPS Provinsi Riau*

Komponen utama pada Gambar 4.1:
1. **Header Lembaga:** Menampilkan Logo Resmi BPS, judul sistem "SIDATEX", serta lencana "BPS PROVINSI RIAU".
2. **Kartu Masuk Portal:** Panel formulir bertuliskan "PORTAL INTERNAL - Selamat datang di SIDATEX".
3. **Kolom Isian Nama Pengguna (*Username Input*):** Bidang untuk memasukkan nama pengguna terdaftar.
4. **Kolom Isian Kata Sandi (*Password Input*):** Bidang untuk memasukkan kata sandi rahasia dengan sensor karakter.
5. **Tombol Tindakan Masuk (*Login Button*):** Tombol utama untuk mengirimkan kredensial ke server.

## 4.2 Prosedur Masuk ke Sistem (Login SOP)
Berikut adalah langkah-langkah untuk masuk ke dalam aplikasi SIDATEX:
- **Tujuan Fitur:** Melakukan verifikasi identitas pengguna internal dan memberikan hak akses sesuai peran yang dimiliki.
- **Siapa yang Mengakses:** Seluruh pengguna terdaftar (Super Admin, Pegawai BPS, Viewer Berkepentingan).
- **Cara Membuka:** Akses URL halaman login pada peramban web.
- **Langkah-langkah:**
  1. Buka peramban web (misal: Google Chrome atau Microsoft Edge).
  2. Ketikkan alamat URL SIDATEX yang telah diberikan oleh Administrator Jaringan BPS.
  3. Pada halaman login, masukkan **Username** akun Anda.
  4. Masukkan **Password** akun Anda dengan teliti pada kolom isian kata sandi.
  5. Klik tombol **Masuk**.
  6. Sistem akan memverifikasi kredensial. Jika kredensial cocok dan akun berstatus aktif, sistem akan meregenerasi ID sesi dan mengarahkan Anda ke beranda kerja sesuai peran Anda.
- **Hasil / Keluaran:** Pengguna berhasil masuk ke dalam portal internal dan diarahkan ke halaman kerja yang sesuai.

## 4.3 Pengalihan Halaman Otomatis Berbasis Peran
Setelah login berhasil, sistem secara otomatis mengarahkan pengguna ke antarmuka kerja spesifik:
- **Super Admin:** Diarahkan langsung ke modul **Upload Data (`/upload-data`)** untuk memfasilitasi pemrosesan berkas mentah statistik.
- **Pegawai BPS:** Diarahkan ke **Single Dashboard Statistik (`/dashboard`)** dengan mode data RILIS (hanya menampilkan data yang telah disetujui untuk rilis).
- **Viewer Berkepentingan (Viewer Eksekutif):** Diarahkan ke **Single Dashboard Statistik (`/dashboard`)** dengan mode eksekutif (dapat memantau data `RILIS` maupun draf data `PRIVATE`).

## 4.4 Penanganan Kendala Masuk (Troubleshooting Login)
Apabila proses masuk mengalami kendala, perhatikan panduan berikut:
1. **Pesan Kesalahan: "Kredensial yang diberikan tidak cocok dengan data kami"**
   - *Penyebab:* Nama pengguna atau kata sandi yang Anda ketikkan salah.
   - *Solusi:* Periksa kembali status tombol *Caps Lock* pada keyboard Anda. Pastikan tidak ada spasi di awal atau akhir nama pengguna.
2. **Pesan Kesalahan: "Akun Anda berstatus nonaktif"**
   - *Penyebab:* Akun pengguna telah dinonaktifkan oleh administrator (`is_active = 0`).
   - *Solusi:* Hubungi Super Admin atau Tim IT BPS Provinsi Riau untuk pengaktifan kembali akun Anda.
3. **Pesan Kesalahan: "Halaman Telah Kedaluwarsa (419 Page Expired)"**
   - *Penyebab:* Sesi token keamanan CSRF telah kedaluwarsa akibat formulir dibiarkan terbuka terlalu lama tanpa aktivitas.
   - *Solusi:* Muat ulang (*refresh*) halaman peramban dengan menekan tombol **F5** atau **Ctrl + R**, lalu masukkan kembali kredensial Anda.

## 4.5 Prosedur Keluar Sistem Secara Aman (Logout SOP)
Untuk menjaga keamanan data dan mencegah penyalahgunaan sesi oleh pihak lain, selalu lakukan prosedur keluar sistem setelah selesai bekerja:
- **Langkah-langkah:**
  1. Klik foto profil atau nama pengguna Anda di sudut kanan atas bilah navigasi utama (*topbar*).
  2. Pada menu *dropdown* yang muncul, klik opsi **Keluar Sistem (Logout)**.
  3. Sistem akan menghapus seluruh data sesi di server, meregenerasi token CSRF, dan mengembalikan Anda ke halaman login awal dengan aman.

---

# BAB V: PANDUAN OPERASIONAL — SINGLE DASHBOARD STATISTIK

## 5.1 Tata Letak dan Navigasi Dashboard Terintegrasi
Single Dashboard Statistik (`/dashboard`) merupakan pusat visualisasi dan analisis utama SIDATEX yang dirancang untuk menyajikan data perdagangan luar negeri Provinsi Riau secara terpadu tanpa memerlukan perpindahan halaman yang membingungkan.

![Single Dashboard Tab 1 Overview](screenshots/02_dashboard_overview_tab1.png)
*Gambar 5.1 Single Dashboard Statistik — Tab 1 Overview Global & Tren Makro*

Dashboard terdiri atas 4 zona fungsional:
- **Zona 1 (Bilah Navigasi Atas & Mode Badge):** Menampilkan judul modul, penanda wilayah "PROVINSI RIAU", indikator mode aktif (Mode RILIS / Mode Eksekutif), serta profil pengguna.
- **Zona 2 (Bilah Pemilih Metodologi & Transaksi):** Dua baris pemilih independen untuk metodologi (Distribusi vs Neraca) dan jenis transaksi (Ekspor vs Impor vs Neraca Perdagangan).
- **Zona 3 (Bilah Penyaring Horizontal / Filter Bar):** 8 kontrol dropdown penyaringan data mikro dan tombol *Reset Filter*.
- **Zona 4 (Ruang Kerja 4 Tab):** Area visualisasi interaktif yang mencakup Tab 1 (Overview), Tab 2 (Time Series), Tab 3 (Detail & Peta Spasial), dan Tab 4 (Neraca Perdagangan).

## 5.2 Penggunaan Pemisah Metodologi (Methodology Switcher: Distribusi vs Neraca)
Pada bagian atas dashboard terdapat pemilih metodologi dengan tombol bergaya *pill-badge* yang sangat jelas:

![Pemisah Metodologi dan Transaksi](screenshots/03_dashboard_switchers.png)
*Gambar 5.2 Pembesaran Switcher Metodologi (Distribusi vs Neraca) dan Switcher Jenis Transaksi*

- **Tombol Distribusi (Arus Fisik Pelabuhan):** Klik tombol ini untuk melihat statistik barang yang dimuat atau dibongkar melalui pelabuhan-pelabuhan di wilayah Riau (seperti Dumai, Sungai Pakning, Siak Sri Indrapura, Pekanbaru).
- **Tombol Neraca (Asal Produksi Wilayah):** Klik tombol ini untuk melihat statistik barang yang diproduksi di Provinsi Riau, mencakup barang yang diekspor melalui pelabuhan Riau maupun pelabuhan transit di provinsi lain.

## 5.3 Penggunaan Pemisah Jenis Transaksi (Transaction Switcher)
Tepat di bawah pemilih metodologi, terdapat pemilih jenis transaksi:
- **Ekspor:** Menampilkan analisis arus barang keluar wilayah Indonesia bernilai FOB dalam Dolar AS (USD).
- **Impor:** Menampilkan analisis arus barang masuk wilayah Indonesia bernilai CIF dalam Dolar AS (USD).
- **Neraca Perdagangan:** Beralih ke visualisasi saldo selisih antara total ekspor dan impor.

## 5.4 Penggunaan Bilah Penyaring Horizontal (Horizontal Filter Bar)
Bilah filter horizontal memudahkan pengguna menyaring data agregasi sesuai kebutuhan analisis spesifik:

![Bilah Penyaring Horizontal](screenshots/04_dashboard_filter_bar.png)
*Gambar 5.3 Bilah Penyaring Horizontal (Horizontal Filter Bar) SIDATEX*

Daftar filter yang tersedia:
1. **Pilihan Tahun:** Menampilkan daftar tahun transaksi yang tersedia di database.
2. **Pilihan Bulan:** Menyaring data pada bulan tertentu (Januari s.d. Desember).
3. **Pilihan Triwulan:** Memilih periode triwulanan (Tw-I: Jan-Mar, Tw-II: Apr-Jun, Tw-III: Jul-Sep, Tw-IV: Okt-Des).
4. **Kategori Komoditas:** Pilihan antara *Semua Kategori*, *Migas*, atau *Non-Migas*.
5. **Kabupaten / Kota:** Menyaring transaksi berdasarkan 12 daerah administratif di Riau.
6. **Golongan Komoditas (HS2):** Menyaring berdasarkan bab kodifikasi HS 2-digit.
7. **Negara Mitra Dagang:** Memilih negara tujuan ekspor atau negara asal impor.
8. **Pelabuhan Muat / Bongkar:** Menyaring berdasarkan kode pelabuhan spesifik.
9. **Tombol Reset Filter:** Mengembalikan seluruh pilihan filter ke kondisi semula (*default*).

## 5.5 Tab 1: Overview Global & Tren Makro Perdagangan Luar Negeri
Tab 1 menyajikan ikhtisar eksekutif komprehensif perkembangan perdagangan luar negeri:

### 5.5.1 Kartu Indikator Kunci Makro (KPI Cards)
Pada bagian atas Tab 1 ditampilkan 5 kartu metrik utama:
1. **Total Nilai Transaksi:** Nilai kumulatif perdagangan dalam satuan Juta Dolar AS (USD).
2. **Total Volume Bersih:** Berat bersih kumulatif komoditas dalam satuan Ribu Ton atau Kilogram (Kg).
3. **Rata-rata Nilai per Transaksi:** Rasio nilai rata-rata per transaksi dokumen kepabeanan dalam USD.
4. **Jumlah Negara Mitra Dagang:** Akumulasi negara tujuan atau asal yang aktif bertransaksi.
5. **Jumlah Golongan Komoditas (HS2):** Variasi golongan barang yang diperdagangkan.

### 5.5.2 Formula dan Interpretasi 4 Indikator Pertumbuhan BPS
Tepat di bawah kartu KPI, sistem menyajikan 4 indikator pertumbuhan statistik resmi BPS:

*Tabel 5.1 Definisi dan Formula Indikator Pertumbuhan BPS*

| Indikator Pertumbuhan | Rumus Perhitungan Baku | Definisi & Makna Statistik |
| :---: | :--- | :--- |
| **Month-to-Month (MoM)** | MoM = ((Nilai Bulan M - Nilai Bulan M-1) / Nilai Bulan M-1) x 100% | Perubahan persentase nilai/volume pada bulan berjalan (M) dibandingkan terhadap bulan tepat sebelumnya (M-1). |
| **Quarter-to-Quarter (QoQ)** | QoQ = ((Nilai Triwulan Q - Nilai Triwulan Q-1) / Nilai Triwulan Q-1) x 100% | Perubahan persentase nilai/volume pada triwulan berjalan (Q) dibandingkan terhadap triwulan tepat sebelumnya (Q-1). |
| **Year-on-Year (YoY)** | YoY = ((Nilai Bulan M Tahun Y - Nilai Bulan M Tahun Y-1) / Nilai Bulan M Tahun Y-1) x 100% | Perubahan persentase nilai/volume pada bulan berjalan dibandingkan terhadap bulan yang sama pada tahun sebelumnya. |
| **Cumulative-to-Cumulative (C-to-C)** | C-to-C = ((Kumulatif Thn Berjalan s.d Bln M - Kumulatif Thn Sblm s.d Bln M) / Kumulatif Thn Sblm s.d Bln M) x 100% | Perbandingan kumulatif tahun berjalan sampai dengan bulan M terhadap periode kumulatif yang sama pada tahun sebelumnya. |

> [!NOTE]
> Jika data pembanding periode sebelumnya tidak tersedia pada sistem (misal data bulan Januari belum memiliki pembanding bulan Desember tahun sebelumnya), sistem akan menampilkan status **N/A** secara transparan dan tidak menggantinya secara diam-diam dengan angka 0.

### 5.5.3 Grafik Tren Bulanan & Komposisi Sektoral Migas vs Non-Migas
- **Grafik Garis Tren Interaktif:** Menampilkan kurva nilai FOB/CIF bulanan (USD) dan volume netto (kg) menggunakan visualisasi Chart.js dual-axis. Arahkan kursor (*hover*) pada titik grafik untuk membaca nilai rincian.
- **Diagram Donat Sektoral:** Menggambarkan proporsi kontribusi sektor Migas dan sektor Non-Migas terhadap total nilai perdagangan Riau.

### 5.5.4 Analisis 10 Komoditas Unggulan dan 10 Negara Mitra Dagang Utama
- **Top 10 Komoditas (HS2):** Menampilkan daftar 10 bab barang dengan nilai ekspor/impor terbesar beserta nilai devisa (USD) dan persentase pangsa pasar (*market share*).
- **Top 10 Negara Mitra Dagang:** Menampilkan peringkat 10 negara tujuan ekspor atau asal impor utama bagi Provinsi Riau (misal: Tiongkok, India, Malaysia, Amerika Serikat).

## 5.6 Tab 2: Tabulasi Time Series Komoditas & Fitur Ekspor Excel (SheetJS)
Tab 2 dirancang khusus untuk memenuhi kebutuhan staf statistik yang memerlukan angka matriks bulanan per komoditas:

![Tab 2 Time Series Komoditas](screenshots/05_dashboard_timeseries_tab2_rev.png)
*Gambar 5.4 Single Dashboard Statistik — Tab 2 Tabulasi Time Series Komoditas*

Fitur utama pada Tab 2:
1. **Matriks Nilai Bulanan Komoditas (USD):** Menampilkan nilai transaksi dari bulan Januari hingga Desember untuk setiap kode golongan HS 2-digit, dilengkapi total kumulatif dan persentase pertumbuhan MoM.
2. **Matriks Volume Netto Bulanan (Kg):** Menampilkan volume berat bersih komoditas per bulan.
3. **Matriks Nilai Triwulanan (Tw-I s.d. Tw-IV):** Ringkasan agregasi nilai per triwulan dalam USD.
4. **Fitur Pengurutan Kolom (*Interactive Column Sorting*):** Klik pada kepala kolom tabel (misal: "Total Kumulatif") untuk mengurutkan data dari terbesar ke terkecil atau sebaliknya.
5. **Tombol "Ekspor ke Excel":** Mengunduh tabel tabulasi yang sedang aktif langsung ke format spreadsheet Excel (.xlsx) melalui pemrosesan peramban (*in-browser SheetJS*).

## 5.7 Tab 3: Detail Analisis Sektoral & Peta Interaktif Spasial Leaflet.js
Tab 3 menggabungkan analisis tabel rincian dengan visualisasi geografis berbasis peta spasial:

![Tab 3 Peta Interaktif Spasial](screenshots/06_dashboard_peta_wilayah_tab3_rev.png)
*Gambar 5.5 Single Dashboard Statistik — Tab 3 Pemetaan Spasial Wilayah Leaflet.js 12 Kab/Kota Riau*

### 5.7.1 Peta Spasial 12 Kabupaten/Kota Provinsi Riau & Interaksi Popup
- **Peta Interaktif Leaflet.js:** Menampilkan peta wilayah Provinsi Riau yang terbagi atas 12 Kabupaten dan Kota (Pekanbaru, Dumai, Bengkalis, Kampar, Siak, Pelalawan, Indragiri Hulu, Indragiri Hilir, Rokan Hulu, Rokan Hilir, Kuantan Singingi, dan Kepulauan Meranti).
- **Penanda Centroid & Popup Data:** Klik pada penanda lingkaran di salah satu wilayah kabupaten/kota untuk membuka kotak *popup* interaktif yang menampilkan nama daerah, total nilai transaksi (USD), total berat bersih (Kg), dan komoditas unggulan daerah tersebut.
- **Kontrol Peta:** Gunakan tombol `+` dan `-` di sudut kiri atas peta untuk memperbesar (*zoom-in*) atau memperkecil (*zoom-out*) tampilan wilayah.

### 5.7.2 Tiga Tabel Tabulasi Rincian (Negara Mitra, Golongan HS, Pelabuhan)
Pada bagian bawah Tab 3, disajikan tiga tabel rincian komprehensif:

![Tiga Tabel Tabulasi Rincian Tab 3](screenshots/07_dashboard_detail_tabel_tab3_rev.png)
*Gambar 5.6 Tiga Tabel Tabulasi Rincian Daerah pada Tab 3*

1. **Tabel Rincian Negara Mitra:** Menampilkan rincian seluruh negara mitra dagang lengkap dengan nilai FOB/CIF (USD), berat bersih (Kg), dan pangsa persentase.
2. **Tabel Rincian Golongan Komoditas HS:** Menyajikan seluruh kode HS 2-digit beserta deskripsi uraian barang resmi BPS.
3. **Tabel Rincian Pelabuhan Muat / Bongkar:** Menampilkan pergerakan nilai devisa yang melalui masing-masing pelabuhan di Riau.
4. **Tombol Ekspor Excel per Tabel:** Setiap tabel dilengkapi tombol unduh Excel tersendiri.

## 5.8 Tab 4: Neraca Perdagangan (Trade Balance)
Tab 4 secara khusus memantau keseimbangan antara ekspor dan impor Provinsi Riau:

![Tab 4 Neraca Perdagangan](screenshots/08_dashboard_neraca_tab4_rev.png)
*Gambar 5.7 Single Dashboard Statistik — Tab 4 Neraca Perdagangan (Trade Balance)*

### 5.8.1 Kartu Status Neraca Perdagangan (Surplus / Defisit / Seimbang)
- **Hero Status Card:** Menampilkan status neraca perdagangan secara mencolok:
  - **SURPLUS:** Ditandai dengan warna hijau apabila Nilai Ekspor (FOB) lebih besar dari Nilai Impor (CIF).
  - **DEFISIT:** Ditandai dengan warna merah apabila Nilai Ekspor (FOB) lebih kecil dari Nilai Impor (CIF).
  - **BERIMBANG:** Ditandai dengan warna netral apabila selisih bernilai nol.
- **Komparasi Nilai Devisa:** Menampilkan perbandingan angka total Ekspor FOB, Impor CIF, dan Saldo Bersih Transaksi Perdagangan Luar Negeri dalam Dolar AS (USD).

### 5.8.2 Deteksi & Peringatan Asimetri Periode Kumulatif
Sistem secara cerdas memeriksa apakah jumlah bulan ketersediaan data ekspor dan data impor pada tahun berjalan seimbang. Jika terjadi ketidaksamaan periode (misal: data ekspor sudah terunggah 12 bulan, namun impor baru tersedia 10 bulan), sistem akan memunculkan banner peringatan asimetri:

![Banner Peringatan Asimetri Data](screenshots/09_dashboard_alert_asimetri_rev.png)
*Gambar 5.8 Notifikasi Peringatan Deteksi Asimetri Periode Kumulatif Data Ekspor vs Impor*

> [!WARNING]
> Peringatan ini mencegah tim penyusun BRS salah menginterpretasikan angka surplus kumulatif tahunan sebelum data impor periode yang bersangkutan diunggah secara lengkap.

### 5.8.3 Tabulasi Ringkasan Neraca Perdagangan Bulanan
Tabel di bagian bawah Tab 4 merangkum perkembangan neraca perdagangan bulan demi bulan (Januari–Desember) beserta status surplus/defisit masing-masing bulan, dilengkapi tombol ekspor ke Excel.

---

# BAB VI: PANDUAN OPERASIONAL — PENGOLAHAN & PENGUNGGAHAN DATA

## 6.1 Ketentuan dan Standar Format Berkas Mentah (DBF & Excel)
Modul pengunggahan data (`/upload-data`) diperuntukkan secara eksklusif bagi pengguna dengan peran **Super Admin**. Berkas mentah yang diunggah harus memenuhi kriteria berikut:

*Tabel 6.1 Spesifikasi Format Berkas Mentah Ekspor-Impor yang Didukung*

| Parameter | Ketentuan Teknis |
| :--- | :--- |
| **Format Berkas yang Didukung** | 1. Berkas biner dBase III/IV (.dbf) resmi BPS RI<br>2. Berkas lembar kerja spreadsheet Excel (.xlsx, .xls) |
| **Batas Ukuran Maksimal Berkas** | **50 Megabyte (50 MB)** per berkas |
| **Struktur Nama Berkas** | Direkomendasikan memuat kode tahun, bulan, cakupan (POD/PROVORIG), dan jenis data untuk mempermudah identifikasi (contoh: `14_Atap_ekspor_2607_POD_based.DBF`) |
| **Konvensi Karakter Kolom DBF** | Nama kolom menggunakan huruf kapital standar BPS (sesuai spesifikasi di Lampiran 4) |

## 6.2 Prosedur Pengunggahan Data Mentah 6 Tahap (Wizard Stepper)
Pengunggahan berkas mentah dipandu oleh wizard 6 langkah terstruktur:

### 6.2.1 Tahap 1: Pemilihan Berkas dan Penetapan Parameter
- **Tujuan:** Memilih berkas sumber dan menentukan metadata awal batch transaksi.
- **Siapa yang Mengakses:** Super Admin.
- **Cara Membuka:** Klik menu **Upload Data** pada bilah navigasi kiri.
- **Langkah-langkah:**
  1. Pada formulir pengunggahan:
     - Pilih **Sumber Data**: `Distribusi (POD/KDPROV)` atau `Neraca (PROVORIG/KPPBC)`.
     - Pilih **Jenis Data**: `Ekspor` atau `Impor`.
     - Tentukan **Status Simpan Awal**: Pilih `PRIVATE` (disarankan untuk penelaahan internal sebelum rilis) atau `RILIS` (jika data langsung dipublikasikan).
     - Tentukan **Tahun dan Bulan Data**: Pilih periode yang bersesuaian.
  2. Seret (*drag-and-drop*) berkas DBF/Excel ke kotak pengunggahan, atau klik tombol **Pilih Berkas** untuk mencari berkas dari direktori komputer Anda.

![Antarmuka Upload Data Langkah 1](screenshots/10_upload_stepper_langkah1.png)
*Gambar 6.1 Antarmuka Pengunggahan Data — Langkah 1 Pemilihan Berkas & Parameter*

### 6.2.2 Tahap 2: Pemeriksaan Byte Header dan Pencegahan Duplikasi
Setelah berkas dipilih, klik tombol **Periksa Berkas**:
- Sistem membaca byte header berkas untuk memastikan berkas bukan berkas biner rusak (*corrupt file*).
- Sistem memverifikasi apakah nama berkas atau nomor batch tersebut sudah pernah tersimpan sebelumnya di basis data operasional. Jika ditemukan duplikasi, sistem akan memberikan peringatan dan meminta konfirmasi.

### 6.2.3 Tahap 3: Validasi Struktur Kolom Wajib dan Resolusi Kode Pelabuhan
Sistem memvalidasi keberadaan seluruh kolom wajib statistik kepabeanan sesuai kamus data di Lampiran 4:
- Untuk Ekspor Distribusi: `YEAR`, `MTH`, `KODE_HS`, `PEL_MUAT`, `PROVPOD`, `PROVORIG`, `NGRTUJUAN`, `NETTO`, `FOB`.
- Untuk Impor Distribusi: `HS`, `K_NEGARA`, `KD_PROV`, `K_PELB`, dan kolom dinamis `B[MMYY]`, `N[MMYY]`.

> [!IMPORTANT]
> **Resolusi Kode Pelabuhan Ketat:** Sistem mencocokkan kode pelabuhan secara langsung ke master pelabuhan BPS Provinsi Riau (kode numerik). Sistem **dilarang melakukan fallback default secara sepihak**. Jika ada kode pelabuhan yang tidak dikenal, sistem akan menandainya dalam laporan validasi.

### 6.2.4 Tahap 4: Pratinjau Sampel Data Mentah (Data Preview)
Sistem menampilkan sampel 10–50 baris data hasil parsing biner ke layar untuk ditinjau oleh operator:

![Pratinjau dan Validasi Data Mentah](screenshots/11_upload_stepper_preview_rev.png)
*Gambar 6.2 Antarmuka Pengunggahan Data — Langkah 3 & 4 Validasi Kolom dan Pratinjau Data*

Periksa apakah nilai desimal, kode negara, dan nama komoditas telah terpetakan dengan benar pada tabel pratinjau.

### 6.2.5 Tahap 5: Pemrosesan Agregasi Data Mart Analitis
Setelah data dipastikan benar, klik tombol **Proses Agregasi**:
- Sistem menjalankan kalkulasi data mart analitis secara otomatis.
- Data dikelompokkan ke tabel `monthly_trade_summaries` dan `brs_indicator_summaries` per dimensi tahun, bulan, golongan HS, negara, dan pelabuhan.

### 6.2.6 Tahap 6: Penyimpanan Transaksional Atomik ke Basis Data
Klik tombol **Simpan ke Sistem**:
- Seluruh baris transaksi mentah disimpan ke dalam tabel transaksi (`distribusi_transactions` atau `neraca_transactions`).
- Proses penyimpanan dilindungi oleh mekanisme transaksi basis data (*database transaction*). Jika terjadi kendala koneksi di tengah penyimpanan, sistem melakukan *rollback* otomatis sehingga tidak ada data yang tersimpan separuh.
- Sistem menampilkan notifikasi sukses penyimpanan dan mengarahkan operator ke modul Manajemen Data.

![Hasil Agregasi dan Konfirmasi Simpan](screenshots/12_upload_stepper_sukses.png)
*Gambar 6.3 Antarmuka Pengunggahan Data — Langkah 5 & 6 Hasil Agregasi Mart dan Konfirmasi Simpan*

## 6.3 Prosedur Khusus Pengunggahan Berkas Neraca BRS (.xlsx)
Untuk pemrosesan tabel lembar kerja Berita Resmi Statistik (BRS) Neraca Perdagangan yang disusun dalam format spreadsheet Excel, Super Admin dapat menggunakan menu khusus di `/neraca/upload`:

![Unggah Berkas Neraca BRS Khusus](screenshots/13_upload_neraca_khusus.png)
*Gambar 6.4 Antarmuka Khusus Pengunggahan Berkas Spreadsheet Neraca BRS (.xlsx)*

Prosedur:
1. Buka menu navigasi **Upload Neraca BRS**.
2. Unggah berkas spreadsheet `.xlsx` yang memuat sheet `RawDataEkspor` atau `RawDataImpor`.
3. Sistem akan memvalidasi baris ekspor dan impor per komoditas serta menyinkronkan indikator BRS ke dalam data mart.

## 6.4 Aturan Validasi Master HS: Penolakan Galat Distribusi & Toleransi Unmapped Neraca
Berdasarkan implementasi kode sumber dan logika bisnis resmi SIDATEX (`DbfUploadValidationService.php`), penanganan kode klasifikasi barang Harmonized System (HS) diterapkan secara berbeda dan tegas berdasarkan metodologi data:
1. **Pada Modul Distribusi (`sourceType === 'distribusi'`):**
   - **Ketentuan Validasi:** Validasi bersifat ketat (*strict validation*). Seluruh kode HS yang tercantum pada rekaman berkas DBF Distribusi **WAJIB terdaftar secara persis** di dalam tabel referensi `master_hs`.
   - **Konsekuensi Sistem:** Jika ditemukan satu atau lebih kode HS yang tidak terdaftar di Master HS BPS, sistem akan menghentikan proses validasi, mencatat pesan galat (*error*): `"Kode HS '[kode]' tidak ditemukan di Master HS."`, dan berkas pengunggahan **DITOLAK KERAS** (*hard reject* dengan `isValid = false`). Berkas tidak dapat dilanjutkan ke tahap pratinjau maupun penyimpanan permanen.
   - **Tindakan Pengguna / Operator:** Operator pengolahan harus memeriksa kembali kodifikasi HS pada berkas sumber atau berkoordinasi dengan Tim IT / Administrator Master Data BPS Provinsi Riau untuk mendaftarkan kode HS baru tersebut ke dalam basis data master sebelum mengulang proses pengunggahan.
2. **Pada Modul Neraca (`sourceType === 'neraca'`):**
   - **Ketentuan Validasi:** Menggunakan mekanisme toleransi anomali (*anomaly tolerance*). Jika terdapat kode HS baru pada lembar kerja Excel Neraca yang belum terdaftar di tabel `master_hs`, transaksi tersebut tetap diizinkan tersimpan dengan atribut relasi `hs_id = NULL` dan diberi penanda status `mapping_status = 'unmapped'`.
   - **Tujuan Metodologis:** Mencegah terhentinya pemrosesan kompilasi angka Neraca BRS bulanan yang memiliki tenggat rilis (*press release deadline*) ketat, sehingga total nilai perdagangan makro daerah tetap dapat dikomputasi secara tepat waktu sementara rincian kode komoditas baru tersebut dapat diteliti dan dipetakan lebih lanjut oleh tim teknis.

---

# BAB VII: PANDUAN OPERASIONAL — MANAJEMEN DATA, PEMULIHAN & JEJAK AUDIT

## 7.1 Panel Ringkasan Dokumen dan Tabel Riwayat Batch
Modul Manajemen Data (`/manajemen-data`) berfungsi sebagai pusat kendali untuk mengelola seluruh dokumen batch data yang telah masuk ke dalam sistem:

![Manajemen Data Riwayat Batch](screenshots/14_manajemen_data_riwayat_rev.png)
*Gambar 7.1 Antarmuka Manajemen Data Batch Dokumen dan Panel Stat Cards*

Komponen utama:
1. **Stat Cards:**
   - *Total Dokumen:* Jumlah keseluruhan berkas batch aktif.
   - *Rilis Publik:* Jumlah batch yang telah dipublikasikan secara resmi.
   - *Private / Draft:* Jumlah batch yang masih dalam tahap telaah internal.
   - *Total Baris Data Transaksi:* Akumulasi rekaman transaksi mikro yang tersimpan.
2. **Bilah Filter Status & Pencarian:** Menyaring tabel berdasarkan status (`SEMUA`, `RILIS`, `PRIVATE`), jenis transaksi (`Ekspor`/`Impor`), tahun, atau pencarian nama berkas.
3. **Tabel Riwayat Batch:** Menyajikan daftar nomor batch, nama berkas fisik, sumber metodologi, jenis transaksi, periode bulan/tahun, jumlah baris data, nilai devisa (USD), volume netto (kg), status badge, dan tanggal unggah.

## 7.2 Prosedur Alih Status Publikasi Data (Toggle Release: PRIVATE <-> RILIS)
Fitur ini merupakan hak prerogatif Super Admin atas persetujuan pimpinan statistik:

![Modal Alih Status Publikasi](screenshots/15_manajemen_modal_toggle_rev.png)
*Gambar 7.2 Modal Konfirmasi Alih Status Publikasi (PRIVATE <-> RILIS)*

Langkah-langkah:
1. Pada tabel riwayat batch, temukan baris batch data yang ingin diubah statusnya.
2. Klik tombol **Publikasikan** (jika batch berstatus `PRIVATE`) atau tombol **Tarik ke Private** (jika batch berstatus `RILIS`).
3. Dialog modal konfirmasi akan muncul. Periksa rincian nomor batch, periode, dan total nilai devisa.
4. Klik tombol **Konfirmasi Publikasi**.
5. Status batch akan seketika berubah. Jika diubah menjadi `RILIS`, data batch tersebut otomatis aktif pada Single Dashboard dalam Mode RILIS dan dapat diakses oleh seluruh staf Pegawai BPS.

## 7.3 Pengelolaan Catatan dan Telaah Reviewer Internal
Sebelum data resmi dipublikasikan ke status `RILIS`, tim penelaah statistik dan pimpinan dapat menyematkan catatan verifikasi serta mendiskusikan anomali angka:

![Panel Catatan Telaah Reviewer](screenshots/16_manajemen_panel_komentar.png)
*Gambar 7.3 Panel Catatan dan Telaah Reviewer Internal pada Manajemen Data*

- **Kewenangan Penggunaan Fitur:**
  - **Super Admin (Role 1):** Memiliki hak penuh untuk membaca seluruh riwayat catatan, mengirimkan komentar telaah baru, serta menghapus catatan komentar.
  - **Viewer Berkepentingan / Viewer Eksekutif (Role 3):** Berhak membaca seluruh riwayat catatan dan **menambahkan catatan telaah baru** pada batch data berstatus `RILIS` maupun `PRIVATE` sebagai bagian dari proses review sebelum rilis resmi BRS.
  - **Pegawai BPS (Role 2):** Hanya memiliki hak **membaca riwayat catatan** pada batch yang telah berstatus `RILIS`. Pegawai BPS tidak diperkenankan menambahkan atau mengirimkan catatan baru (upaya pengiriman akan ditolak dengan respons HTTP 403 Forbidden).
- **Langkah-langkah Penambahan Catatan:**
  1. Pada tabel riwayat batch, klik tombol **Catatan / Review** pada kolom aksi baris batch terkait.
  2. Jendela panel modal komentar akan terbuka menampilkan riwayat diskusi dan telaah sebelumnya secara kronologis.
  3. Ketikkan catatan hasil pemeriksaan data pada kolom isian yang tersedia (contoh: *"Angka ekspor CPO Pelabuhan Dumai sudah diverifikasi dengan dokumen PEB Bea Cukai dan sesuai dengan rekonsiliasi data, siap dipublikasikan"*).
  4. Klik tombol **Kirim Catatan**. Catatan akan tersimpan seketika dengan atribusi nama pengguna, peranan, dan waktu pencatatan yang presisi.

## 7.4 Layanan Diseminasi & Ekspor Multi-Format
SIDATEX menyediakan tiga kanal diseminasi laporan siap pakai:

### 7.4.1 Ekspor Data Transaksi Mikro ke File Excel (.xlsx) Streaming
- Klik tombol **Ekspor Data (Excel)** pada baris batch yang diinginkan.
- Sistem akan mengekstraksi seluruh baris data transaksi mikro dari basis data dan mengalirkannya (*streaming output*) ke dalam berkas spreadsheet `.xlsx`.
- Metode streaming menjamin proses unduh tetap cepat dan tidak membebani memori server meskipun berkas transaksi memuat puluhan ribu baris data.

### 7.4.2 Ekspor Grafik Vektor Dashboard ke PDF
- **Kewenangan Penggunaan Fitur:** Fitur ekspor PDF dan Excel di Single Dashboard tersedia langsung pada setiap panel grafik maupun tabulasi tanpa menu halaman ekspor terpisah. Pegawai BPS hanya dapat mengekspor data berstatus `RILIS`, sedangkan Super Admin dan Viewer Eksekutif dapat mengekspor data `RILIS` maupun `PRIVATE` (sesuai filter aktif).
- **Prosedur Pengunduhan:**
  1. Buka halaman **Dashboard Statistik** (`/dashboard`), pilih metodologi (**Distribusi** atau **Neraca**), jenis transaksi, dan filter periode sesuai kebutuhan.
  2. Klik tombol **Export PDF** pada kartu visualisasi tertentu (atau **Export Semua Visualisasi (PDF)**), atau klik **Export Excel** pada tabel tabulasi yang diinginkan.
  3. Sistem menghasilkan grafik vektor PDF resolusi tinggi via DomPDF (`/dashboard/export/pdf`) atau berkas `.xlsx` terformat via PhpSpreadsheet (`/dashboard/export/excel`) yang sesuai 100% dengan filter aktif.
- *(Catatan: Penyusunan slide presentasi PowerPoint BRS dilakukan secara manual oleh staf BPS dengan memanfaatkan grafik PDF, tabel Excel, dan angka indikator resmi dari SIDATEX).*

### 7.4.3 Tampilan Cetak Dokumen Ringkasan (Print View)
- Klik ikon **Cetak** untuk membuka tampilan ringkasan dokumen yang telah dioptimalkan dengan format cetak ramah kertas (*print-friendly stylesheet*).

## 7.5 Pengelolaan Kotak Sampah & Pemulihan Data (Trash Management)
Modul Kotak Sampah (`/trash-data`) dirancang untuk melindungi sistem dari risiko kehilangan data akibat kelalaian manusia:

![Halaman Kotak Sampah dan Pemulihan Data](screenshots/17_trash_data_pemulihan.png)
*Gambar 7.4 Antarmuka Kotak Sampah & Pemulihan Data (Trash Data) SIDATEX*

### 7.5.1 Konsep Isolasi Data Terhapus Lunak (Soft Delete)
- Ketika Super Admin menghapus batch dari menu Manajemen Data, data transaksi **tidak dihapus secara fisik dari media penyimpanan**, melainkan dipindahkan statusnya ke modul Kotak Sampah (*Soft Delete*).
- Seluruh data yang berada di dalam Kotak Sampah secara otomatis dikeluarkan dari perhitungan Single Dashboard dan data mart analitis.

### 7.5.2 Prosedur Pemulihan Data (Restore Batch)
1. Buka menu **Trash Data** melalui tautan di sidebar navigasi.
2. Temukan dokumen batch yang ingin dipulihkan pada tabel sampah data.
3. Klik tombol **Pulihkan (Restore)** pada baris terkait.
4. Sistem akan memvalidasi integritas data, mengembalikan batch ke status aktif, dan secara otomatis memicu kalkulasi ulang (*re-aggregation*) pada data mart jika batch tersebut berstatus `RILIS`.

### 7.5.3 Prosedur Penghapusan Permanen (Force Delete)
1. Pada modul Trash Data, klik tombol **Hapus Permanen (Force Delete)** pada berkas yang benar-benar ingin dimusnahkan.
2. Sistem akan memunculkan dialog konfirmasi ganda dengan peringatan bahwa tindakan ini tidak dapat dibatalkan.
3. Klik tombol **Ya, Hapus Permanen**. Sistem akan menghapus seluruh rekaman transaksi terkait dari basis data dan menghapus berkas fisik DBF dari media penyimpanan server.

## 7.6 Eksplorasi & Penyaringan Data Mikro Granular (/filtering-data)
Modul Filtering Data (`/filtering-data`) dirancang untuk analis dan pegawai BPS yang membutuhkan penelusuran data hingga ke tingkat dokumen transaksi mikro:

![Halaman Filtering Data Mikro](screenshots/18_filtering_data_mikro.png)
*Gambar 7.5 Antarmuka Penyaringan Data Mikro Transaksi (/filtering-data)*

Fitur-fitur utama:
1. **8 Parameter Filter Bersamaan:** Saring data berdasarkan kombinasi sumber, jenis transaksi, tahun, bulan, kategori migas/non-migas, kode komoditas HS, negara mitra dagang, dan pelabuhan.
2. **Tabel Data Mikro Transaksional:** Menampilkan nomor dokumen PEB/PIB, tanggal pendaftaran, kode dan uraian HS, negara tujuan/asal, pelabuhan muat/bongkar, berat bersih (Kg), dan nilai devisa (USD).
3. **Paginasi Bernomor Responsif:** Navigasi antar halaman tabel yang cepat dan ringan.
4. **Modal Rincian Transaksi:** Klik pada baris data transaksi tertentu untuk membuka jendela modal yang menyajikan seluruh atribut dokumen secara detail.

![Modal Rincian Transaksi Mikro](screenshots/19_filtering_modal_detail.png)
*Gambar 7.6 Modal Rincian Lengkap Satu Transaksi Mikro Komoditas*

## 7.7 Pengawasan Jejak Audit Sistem (/activity-logs)
Modul Log Aktivitas (`/activity-logs`) menjamin transparansi operasional, kepatuhan tata kelola, dan akuntabilitas sistem data statistik BPS Provinsi Riau:

![Halaman Log Aktivitas Jejak Audit](screenshots/20_activity_logs_audit.png)
*Gambar 7.7 Antarmuka Jejak Audit Pengguna (/activity-logs) SIDATEX*

- **Kewenangan Hak Akses Modul:**
  - **Super Admin (Role 1):** Memiliki akses audit penuh (*Full Audit Trail*). Dapat melihat seluruh rekaman jejak aktivitas dari semua pengguna, memfilter berdasarkan modul, aktivitas, rentang tanggal, atau melakukan pencarian teks bebas.
  - **Pegawai BPS (Role 2):** Memiliki akses audit terbatas (*Personal Audit Trail*). Pegawai BPS hanya dapat melihat catatan aktivitas yang dilakukan oleh akun miliknya sendiri (seperti riwayat login, logout, filtering data, dan ekspor spreadsheet yang dilakukannya).
  - **Viewer Berkepentingan / Viewer Eksekutif (Role 3):** Akses ke modul Log Aktivitas ditutup (*access restricted*). Apabila Viewer Eksekutif mencoba mengakses URL `/activity-logs`, sistem secara otomatis mengalihkan (*redirect*) kembali ke Single Dashboard dengan notifikasi: *"Akses ditolak. Viewer Eksekutif hanya memiliki akses pemantauan dashboard"*.
- **Informasi yang Terekam pada Setiap Baris Audit:**
  1. **Waktu Kejadian (Timestamp):** Tanggal dan jam presisi saat aksi dilakukan.
  2. **Pengguna & Peranan:** Nama pengguna dan peranan akun pengeksekusi.
  3. **Alamat IP Perangkat:** Alamat IP jaringan asal pengguna.
  4. **Klasifikasi Aktivitas:** Tipe tindakan (Login, Logout, Upload DBF, Alih Status Rilis, Soft Delete, Restore, Force Delete, Ekspor Data).
  5. **Modul Aplikasi:** Modul tempat aktivitas berlangsung.
  6. **Deskripsi Parameter:** Rincian perubahan (contoh: *"Mengubah status publikasi batch #1 dari PRIVATE ke RILIS"* atau *"Melakukan ekspor Excel transaksi batch #2"*).

---

# BAB VIII: FAQ, PENANGANAN KENDALA & KONTAK BANTUAN

## 8.1 Pertanyaan yang Sering Diajukan (FAQ)

**Q1: Mengapa angka nilai ekspor pada tab Distribusi berbeda dengan tab Neraca untuk bulan yang sama?**
*A1:* Hal tersebut merupakan konsekuensi metodologis resmi BPS. Konsep **Distribusi** menghitung seluruh komoditas yang dimuat melalui pelabuhan fisik di Riau (tanpa memandang asal daerah pembuatannya). Sedangkan konsep **Neraca** menghitung seluruh komoditas yang diproduksi di Provinsi Riau (meskipun barang tersebut diekspor melalui pelabuhan luar Riau seperti Belawan atau Tanjung Priok). Perbedaan ini sah dan kedua angka dilarang digabungkan.

**Q2: Mengapa saya sebagai Pegawai BPS tidak dapat melihat menu Upload Data, Trash Data, dan data berstatus PRIVATE?**
*A2:* Hak pengunggahan berkas mentah DBF/Excel, pengelolaan Kotak Sampah (*Trash Data*), alih status publikasi (*Toggle Release*), dan akses data internal `PRIVATE` diisolasi khusus sesuai kebijakan peran (**Super Admin** mengelola data penuh; **Viewer Eksekutif** menelaah `RILIS` dan `PRIVATE` secara read-only). Hal ini bertujuan untuk melindungi integritas basis data operasional instansi dan mencegah publikasi angka yang belum diverifikasi. Pegawai BPS memiliki akses baca serta ekspor PDF/Excel resmi khusus terhadap data berstatus `RILIS` pada Dashboard, Manajemen Data, dan Filtering Data Mikro.

**Q3: Mengapa proses upload berkas DBF saya ditolak dengan keterangan kode HS tidak ditemukan?**
*A3:* Pada modul Distribusi, sistem menerapkan validasi integritas ketat di mana seluruh kode HS wajib terdaftar di Master HS BPS. Jika ada kode subpos baru yang belum terdaftar, proses upload ditolak untuk mencegah data anomali. Hubungi Administrator IT BPS untuk mendaftarkan kode HS tersebut ke dalam database master.

**Q4: Apakah data yang berstatus PRIVATE sudah dapat dikutip dalam rilis publik?**
*A4:* **Tidak boleh.** Status `PRIVATE` menandakan data masih dalam tahap verifikasi dan telaah internal tim statistik BPS. Data baru boleh dipublikasikan atau dikutip setelah Super Admin mengubah statusnya menjadi `RILIS`.

## 8.2 Matriks Penanganan Masalah Teknis Operasional (Troubleshooting)

*Tabel 8.1 Matriks Penanganan Masalah Teknis Operasional (Troubleshooting)*

| Gejala Kendala | Kemungkinan Penyebab | Langkah Solusi Teknis |
| :--- | :--- | :--- |
| **Gagal login dengan pesan "Credentials do not match"** | Salah ketik username atau password; tombol Caps Lock aktif | Periksa kembali huruf besar/kecil. Pastikan kredensial sesuai dengan akun resmi yang diberikan oleh Administrator. |
| **Gagal login dengan pesan "419 Page Expired"** | Token CSRF keamanan peramban telah kedaluwarsa | Muat ulang (*refresh*) halaman dengan menekan tombol **Ctrl + F5**, lalu masukkan kembali username dan password. |
| **Peta interaktif Leaflet tidak muncul pada Tab 3** | Koneksi jaringan intranet terputus atau layer peta terblokir proxy | Periksa sambungan koneksi internet/intranet Anda. Pastikan peramban mengizinkan pemuatan skrip JavaScript dan WebGL. |
| **Gagal mengunggah berkas dengan notifikasi "Format tidak valid"** | Berkas yang dipilih bukan berkas DBF (dBase III/IV) atau berkas corrupt | Pastikan berkas memiliki ekstensi `.dbf` atau `.xlsx`. Buka berkas terlebih dahulu di komputer lokal untuk memastikan integritas berkas. |
| **Angka pertumbuhan MoM / YoY menampilkan tanda "N/A"** | Data pembanding pada periode sebelumnya belum terunggah di sistem | Unggah berkas data transaksi untuk bulan atau tahun pembanding terkait agar formula komputasi dapat menghitung rasio pertumbuhan. |
| **Peringatan "Asimetri Data Terdeteksi" pada Tab 4** | Jumlah bulan data ekspor dan impor pada tahun berjalan tidak sama | Unggah data transaksi impor/ekspor untuk bulan-bulan yang masih belum lengkap agar perhitungan neraca perdagangan menjadi simetris. |

## 8.3 Kontak Tim Pengembang dan Dukungan Teknis BPS Provinsi Riau
Apabila Anda menemukan anomali sistem, bug aplikasi, atau memerlukan pendampingan teknis lanjutan, silakan menghubungi:

- **Instansi Pemilik:** Badan Pusat Statistik (BPS) Provinsi Riau
- **Alamat Kantor:** Jl. Pattimura No. 12, Pekanbaru, Riau 28131
- **Unit Penanggung Jawab:** Tim Fungsi Statistik Distribusi & Tim IPDS
- **Saluran Dukungan Teknis:** Hubungi Administrator Jaringan & Basis Data BPS Provinsi Riau melalui meja layanan (*service desk*) internal instansi — [PERLU KONFIRMASI BPS].

---

# LAMPIRAN

## Lampiran 1: Glosarium Lengkap Istilah Teknis Kepabeanan dan Statistik

*Tabel L.1 Glosarium Lengkap Istilah Teknis Kepabeanan dan Statistik*

| Istilah | Keterangan & Definisi Konseptual |
| :--- | :--- |
| **BTKI** | Buku Tarif Kepabeanan Indonesia; sistem klasifikasi barang resmi Indonesia yang memuat pembebanan tarif bea masuk dan bea keluar berdasarkan kode Harmonized System (HS). |
| **Netto (Berat Bersih)** | Berat murni barang ekspor atau impor tanpa memperhitungkan berat pembungkus, peti kemas, atau kemasan luarnya, dinyatakan dalam satuan Kilogram (Kg). |
| **Devisa Ekspor** | Nilai penerimaan mata uang asing dari hasil penjualan barang ke luar negeri yang dinilai dalam mata uang Dolar Amerika Serikat (USD). |
| **Port of Discharge (POD)** | Pelabuhan di luar negeri tempat barang ekspor dibongkar dari kapal pengangkut, atau pelabuhan di dalam negeri tempat barang impor diturunkan. |
| **Province of Origin (PROVORIG)** | Kolom historis BPS pada berkas mentah DBF Ekspor bertipe karakter 4 digit (C(4)) yang memuat kode kabupaten/kota wilayah asal komoditas/produsen (contoh: 1471 = Kota Pekanbaru, 1408 = Kab. Bengkalis) yang divalidasi terhadap master_kabkota. Kode provinsi pelabuhan muat Riau sendiri dimuat dalam kolom 2-digit PROVPOD (14). |
| **Two-Tier Data Mart** | Desain basis data modern yang memisahkan tabel transaksi mentah granular dengan tabel agregasi metrik analitis untuk menjamin performa kueri dashboard tetap instan. |
| **Atomic Transaction** | Prinsip integritas basis data di mana serangkaian operasi penyimpanan diperlakukan sebagai satu kesatuan; jika salah satu bagian gagal, seluruh operasi dibatalkan (*rollback*). |

## Lampiran 2: Master Kode Pelabuhan Utama di Provinsi Riau (Sesuai Basis Data)

Berikut adalah daftar kodifikasi pelabuhan yang terdaftar secara resmi di tabel `master_pelabuhan` basis data SIDATEX, disertai relasi kode lokasi kepabeanan (*Port of Loading / POD*):

*Tabel L.2 Master Kodifikasi Pelabuhan Muat dan Bongkar Riau (Basis Data)*

| Kode Pelabuhan BPS | Nama Pelabuhan Resmi | Wilayah Kabupaten / Kota | Identitas Lokasi (POD / LOCODE) | Tipe Lalu Lintas Utama |
| :---: | :--- | :--- | :---: | :---: |
| **225** | Pelabuhan Dumai | Kota Dumai | `IDDUM` | Ekspor Industri, CPO, Minyak Bumi |
| **227** | Pelabuhan Sungai Pakning | Kabupaten Bengkalis | `IDSEQ` / `IDSPK` [PERLU KONFIRMASI BPS] | Ekspor Minyak Bumi, Komoditas Hutan |
| **228** | Pelabuhan Bengkalis | Kabupaten Bengkalis | `IDBKS` | Penyeberangan & Lalu Lintas Selat |
| **230** | Pelabuhan Selat Panjang | Kabupaten Kepulauan Meranti | `IDSLP` | Ekspor Sagu, Perdagangan Perbatasan |
| **231** | Pelabuhan Siak Sri Indrapura | Kabupaten Siak | `IDSIK` | Ekspor Bubur Kertas (Pulp), Kertas |
| **233 / 273** | Pelabuhan Pekanbaru (Rumbai) | Kota Pekanbaru | `IDPKU` | Perdagangan Antarpulau & Industri |
| **243 / 243.a** | Pelabuhan Kuala Enok | Kabupaten Indragiri Hilir | `IDKHA` / `IDKUE` [PERLU KONFIRMASI BPS] | Ekspor Kelapa, Minyak Nabati |
| **244** | Pelabuhan Rengat | Kabupaten Indragiri Hulu | `IDRGT` | Lalu Lintas Sungai & Pedalaman |
| **277** | Pelabuhan Buatan | Kabupaten Siak | `IDBTN` [PERLU KONFIRMASI BPS] | Bongkar Muat Industri Perkebunan |
| **278 / 278.a** | Pelabuhan Perawang | Kabupaten Siak | `IDPRW` [PERLU KONFIRMASI BPS] | Ekspor Kertas, Pulp, Produk Kimia |
| **221** | Pelabuhan Bagan Siapi-Api | Kabupaten Rokan Hilir | `IDBSI` [PERLU KONFIRMASI BPS] | Perikanan & Hasil Laut |
| **242** | Pelabuhan Tembilahan | Kabupaten Indragiri Hilir | `IDTBH` [PERLU KONFIRMASI BPS] | Kelapa & Produk Perkebunan |
| **001** | Lalang Terminal, St | Kabupaten Siak | `IDLLG` [PERLU KONFIRMASI BPS] | Terminal Khusus Minyak Bumi & Gas |
| **003** | Futong Terminal | Kabupaten Siak | `IDFTG` [PERLU KONFIRMASI BPS] | Terminal Industri Khusus |


> [!NOTE]
> **Hubungan Kode Pelabuhan BPS dan Kode Lokasi (POD):**
> Pada berkas DBF Ekspor Distribusi, kolom `PELABUHAN` memuat kode numerik BPS (misal: `225`), sedangkan kolom `PEL_MUAT` memuat kode lokasi kepabeanan (misal: `IDDUM`). Sistem SIDATEX secara otomatis merelasikan kedua atribut tersebut ke tabel `master_pelabuhan`.

## Lampiran 3: Master Kodifikasi 12 Kabupaten/Kota di Provinsi Riau

Kodifikasi wilayah administratif mengacu pada tabel `master_kabkota` basis data SIDATEX:

*Tabel L.3 Master Kodifikasi Kabupaten dan Kota Provinsi Riau*

| Kode Wilayah BPS | Nama Kabupaten / Kota | Ibukota Pemerintahan | Komoditas Ekspor Unggulan Daerah |
| :---: | :--- | :--- | :--- |
| **1401** | Kab. Kuantan Singingi | Teluk Kuantan | Kelapa Sawit, Karet Alam |
| **1402** | Kab. Indragiri Hulu | Rengat | Minyak Sawit, Batu Bara |
| **1403** | Kab. Indragiri Hilir | Tembilahan | Kelapa Bulat, Kopra, Minyak Sawit |
| **1404** | Kab. Pelalawan | Pangkalan Kerinci | Bubur Kertas (Pulp), Kertas, CPO |
| **1405** | Kab. Siak | Siak Sri Indrapura | Kertas, Bubur Kertas, CPO, Minyak Bumi |
| **1406** | Kab. Kampar | Bangkinang | Minyak Kelapa Sawit, Karet Alam |
| **1407** | Kab. Rokan Hulu | Pasir Pengaraian | Kelapa Sawit, Karet Alam |
| **1408** | Kab. Bengkalis | Bengkalis | Minyak Bumi, Gas Alam, Kelapa Sawit |
| **1409** | Kab. Rokan Hilir | Bagansiapiapi | Perikanan Laut, Minyak Bumi, CPO |
| **1410** | Kab. Kepulauan Meranti | Selatpanjang | Tepung Sagu, Hasil Hutan, Perikanan |
| **1471** | Kota Pekanbaru | Pekanbaru | Produk Olahan Industri, Barang Manufaktur |
| **1472** | Kota Dumai | Dumai | CPO, Fraksi Sawit, Bahan Kimia Organik |

## Lampiran 4: Format Baku Struktur Kolom Berkas DBF dan Spreadsheet Neraca

### Tabel L.4.1 Kamus Data Struktur Kolom DBF Ekspor Distribusi (13 Kolom)
*Struktur Sumber:* Berkas DBF Ekspor POD-based (Pelabuhan Muat Riau) diproses oleh `ExportDistributionDbfParser.php`

*Tabel L.4.1 Kamus Data Struktur Kolom DBF Ekspor Distribusi (13 Kolom)*

| Nama Kolom DBF | Status | Tipe Data | Deskripsi Isi Data | Contoh Nilai |
| :--- | :---: | :---: | :--- | :--- |
| **YEAR** | Wajib | Karakter/Numerik | Tahun pendaftaran dokumen kepabeanan | `2026` |
| **MTH** | Wajib | Karakter/Numerik | Bulan pendaftaran dokumen kepabeanan | `07` |
| **KODE_HS** | Wajib | Karakter | Kode tarif klasifikasi barang 8/10 digit | `15111000` |
| **HS2** | Opsional | Karakter | Kode bab HS 2 digit (golongan komoditas) | `15` |
| **PEL_MUAT** | Wajib | Karakter | Kode lokasi pelabuhan muat barang | `IDDUM` |
| **PROVPOD** | Wajib | Karakter (2 digit) | Kode provinsi lokasi pelabuhan muat (Provinsi Riau = 14) | `14` |
| **PROVORIG** | Wajib | Karakter (4 digit) | Kode wilayah kabupaten/kota produsen/asal komoditas (contoh: 1471 = Kota Pekanbaru, divalidasi terhadap master_kabkota) | `1471` |
| **NGRTUJUAN** | Wajib | Karakter | Kode ISO negara tujuan ekspor barang | `IND`, `CHN` |
| **NEGARA** | Opsional | Karakter | Nama atau kode negara mitra dagang | `INDIA` |
| **PELABUHAN** | Opsional | Karakter | Kode numerik pelabuhan muat BPS | `225` |
| **NETTO** | Wajib | Numerik | Berat bersih barang dalam satuan Kilogram (Kg) | `2500000.0000` |
| **FOB** | Wajib | Numerik | Nilai devisa transaksi dalam Dolar AS (USD) | `1850000.5000` |
| **KETERANGAN** | Opsional | Karakter | Catatan atau uraian tambahan transaksi | `-` |

### Tabel L.4.2 Kamus Data Struktur Kolom DBF Impor Distribusi (13 Kolom)
*Struktur Sumber:* Berkas DBF Impor KDPROV-based (Pelabuhan Bongkar Riau) diproses oleh `ImportDistributionDbfParser.php`

*Tabel L.4.2 Kamus Data Struktur Kolom DBF Impor Distribusi (13 Kolom)*

| Nama Kolom DBF | Status | Tipe Data | Deskripsi Isi Data | Contoh Nilai |
| :--- | :---: | :---: | :--- | :--- |
| **TIPE** | Opsional | Karakter | Tipe pendaftaran dokumen kepabeanan | `PIB` |
| **JENIS** | Opsional | Karakter | Jenis transaksi dokumen impor | `1` |
| **HS** | Wajib | Karakter | Kode klasifikasi barang HS 8/10 digit | `84295100` |
| **K_NEGARA** | Wajib | Karakter | Kode numerik negara asal barang impor | `304` |
| **NEG_ASAL** | Opsional | Karakter | Kode ISO negara asal barang | `CHN` |
| **NM_NEGARA** | Opsional | Karakter | Nama negara asal barang impor | `CHINA` |
| **K_PELB** | Wajib | Karakter | Kode numerik pelabuhan bongkar BPS | `225` |
| **PEL_BONG** | Opsional | Karakter | Kode lokasi pelabuhan bongkar | `IDDUM` |
| **NM_PELABUH** | Opsional | Karakter | Nama pelabuhan bongkar barang | `DUMAI` |
| **KD_PROV** | Wajib | Karakter | Kode provinsi pelabuhan bongkar (Riau = 14) | `14` |
| **NM_PROP** | Opsional | Karakter | Nama provinsi pelabuhan bongkar | `RIAU` |
| **B[MMYY]** | Wajib | Numerik | Kolom dinamis berat netto (kg) per bulan-tahun | `B0726` |
| **N[MMYY]** | Wajib | Numerik | Kolom dinamis nilai CIF (USD) per bulan-tahun | `N0726` |

### Tabel L.4.3 Format Header Lembar Kerja Spreadsheet Neraca BRS (.xlsx)
*Struktur Sumber:* Berkas Spreadsheet Lembar Kerja Neraca Perdagangan BRS diproses oleh `NeracaUploadService.php`

*Tabel L.4.3 Format Header Lembar Kerja Spreadsheet Neraca BRS (.xlsx)*

| Sheet Excel | Header Kolom Wajib | Deskripsi Isi Data |
| :--- | :--- | :--- |
| **RawDataEkspor** | `BULAN`, `TAHUN`, `PROPINSI`, `HS`, `NEGARA`, `BERAT`, `NILAI`, `PROPASAL` | Transaksi ekspor asal produksi komoditas Provinsi Riau (`PROPASAL` = 14) |
| **RawDataImpor** | `BULAN`, `TAHUN`, `PROPINSI`, `HS`, `NEGARA`, `BERAT`, `NILAI` | Transaksi impor melalui kantor pengawasan kepabeanan Riau (`PROPINSI` = 14) |

---
*Draf Buku Panduan Pengguna (Manual Book) SIDATEX Edisi Revisi 1.2 disusun oleh Tim Dokumentasi Teknis BPS Provinsi Riau untuk peninjauan dan konfirmasi.*
