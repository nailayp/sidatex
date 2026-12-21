# AGENTS.md — SIDATEX BPS Provinsi Riau

Dokumen ini merupakan pedoman utama bagi Agent dan developer yang mengerjakan proyek SIDATEX (Sistem Informasi Data Ekspor-Impor BPS Provinsi Riau).

Semua pekerjaan wajib mengikuti aturan dalam dokumen ini sebelum melakukan perubahan kode, database, tampilan, maupun konfigurasi sistem.

---

## 1. Identitas dan Tujuan Proyek

**Nama:** SIDATEX
**Kepanjangan:** Sistem Informasi Data Ekspor-Impor BPS Provinsi Riau
**Instansi:** Badan Pusat Statistik Provinsi Riau
**Framework:** Laravel 13
**Database:** MySQL 8
**Bahasa pemrograman utama:** PHP
**Zona waktu:** Asia/Jakarta

SIDATEX merupakan sistem pengelolaan data statistik ekspor-impor yang bertujuan mengotomatisasi proses penerimaan, validasi, pemetaan, pengolahan, agregasi, dan penyajian data perdagangan luar negeri.

Sistem harus menghasilkan data yang akurat, konsisten, mudah ditelusuri, dan dapat dipertanggungjawabkan.

## 2. Prinsip Utama Pengembangan

Seluruh pekerjaan harus mengutamakan:

1. Akurasi data statistik.
2. Keamanan database dan integritas transaksi.
3. Kesesuaian dengan metodologi serta referensi resmi BPS.
4. Maintainability dan keterbacaan kode.
5. Konsistensi antarmuka dan pengalaman pengguna.
6. Transparansi proses pengolahan data.
7. Pembatasan akses berdasarkan peran pengguna.

Jangan mengorbankan akurasi atau keamanan hanya demi mempercepat pengerjaan.

## 3. Aturan Wajib Sebelum Mengerjakan

Sebelum mengubah apa pun:

- Periksa struktur folder dan file yang sudah ada.
- Baca implementasi fitur terkait sebelum membuat perubahan.
- Periksa model, migration, controller, service, middleware, route, dan relasi database yang berkaitan.
- Identifikasi dampak perubahan terhadap fitur lain.
- Gunakan implementasi yang sudah ada apabila masih sesuai.
- Jangan membuat file, tabel, service, atau fungsi duplikat tanpa alasan teknis yang jelas.
- Jangan mengasumsikan struktur database berdasarkan dokumentasi lama. Periksa kondisi aktual.

Jika terdapat ketidaksesuaian antara dokumentasi dan implementasi, laporkan terlebih dahulu. Jangan diam-diam mengubah salah satunya.

## 4. Aturan Keamanan Database

Database operasional SIDATEX berisi data statistik yang harus dijaga.

### Larangan mutlak tanpa persetujuan eksplisit

Jangan menjalankan:

- `migrate:fresh`
- `db:wipe`
- `DROP TABLE`
- `TRUNCATE TABLE`
- Penghapusan massal transaksi atau batch.
- Perubahan massal status RILIS.
- Seeder pada database operasional.
- Sinkronisasi master data secara menyeluruh.
- Import snapshot atau restore database operasional.
- UPDATE atau DELETE massal tanpa kondisi pengaman.

Jangan menganggap permintaan memperbaiki bug sebagai izin untuk menghapus atau mengubah data historis.

### Sebelum perubahan database

Wajib:

1. Identifikasi database target.
2. Pastikan apakah database lokal, pengujian, atau operasional.
3. Lakukan backup terbaru.
4. Verifikasi backup melalui restore ke database sementara.
5. Catat kondisi awal dan jumlah baris.
6. Gunakan transaksi database untuk perubahan yang memungkinkan.
7. Gunakan kondisi WHERE yang spesifik.
8. Periksa jumlah baris yang terdampak.
9. Lakukan ROLLBACK apabila hasil tidak sesuai target.
10. Verifikasi integritas setelah perubahan.

Jangan menyatakan backup atau perubahan berhasil jika belum ada hasil eksekusi yang membuktikannya.

### Prinsip migrasi

- Migration harus bersifat aman dan terarah.
- Jangan mengubah migration lama yang sudah dijalankan tanpa alasan dan strategi yang jelas.
- Jangan menjalankan migration pada database operasional tanpa persetujuan eksplisit.
- Jangan menjalankan migration dan seeder secara bersamaan pada database operasional tanpa izin khusus.

## 5. Perlindungan Data Historis

Data historis harus dipertahankan.

Ketentuan:

- Batch RILIS tidak boleh diedit secara langsung.
- Koreksi data dilakukan melalui mekanisme unggah ulang sesuai prosedur sistem.
- Batch lama tidak boleh dihapus hanya untuk memperbaiki data baru.
- Data mart harus tetap konsisten dengan transaksi sumber.
- Activity logs harus dipertahankan sebagai jejak aktivitas.
- Penghapusan data harus mengikuti mekanisme Trash yang tersedia.
- Penghapusan permanen memerlukan persetujuan yang jelas.

Setiap perubahan yang berpotensi memengaruhi data historis harus disertai analisis dampak.

## 6. Aturan Master Data BPS

Master data merupakan dasar pemetaan transaksi.

Master yang digunakan mencakup:

- Provinsi.
- Kabupaten/Kota.
- Pelabuhan.
- Negara.
- HS.
- Wilayah BPS.
- Mapping kode terkait.

Ketentuan:

1. Gunakan referensi resmi BPS sebagai sumber utama.
2. Jangan mengarang kode provinsi, kabupaten/kota, pelabuhan, negara, atau HS.
3. Jangan menyamakan dua pelabuhan hanya karena namanya mirip.
4. Jangan menghapus perbedaan kode seperti `278` dan `278.a`.
5. Perhatikan hubungan master dengan transaksi dan data mart.
6. Data yang belum terverifikasi harus ditandai sebagai belum terverifikasi.
7. Jangan memaksa data lolos validasi dengan menghilangkan aturan pemetaan.
8. Perubahan master harus mempertimbangkan dampaknya terhadap data lama.

Apabila referensi BPS tidak cukup untuk menentukan suatu kode, hentikan proses dan minta konfirmasi.

## 7. Aturan Upload dan Validasi Data

SIDATEX menerima data melalui file DBF dan Excel sesuai format yang didukung sistem.

Alur yang wajib dipertahankan:

1. Pemilihan file.
2. Pemeriksaan format dan struktur.
3. Validasi isi.
4. Pemetaan master data.
5. Preview hasil.
6. Pemeriksaan kualitas data.
7. Pengolahan dan agregasi.
8. Penyimpanan batch.
9. Rilis sesuai kewenangan.

Validasi harus mencakup aspek yang relevan, antara lain:

- Struktur file dan kolom wajib.
- Periode data.
- Kode HS.
- Negara mitra.
- Pelabuhan.
- Wilayah.
- Nilai transaksi.
- Berat bersih.
- Duplikasi.
- Konsistensi kode dan mapping.

Ketentuan:

- Jangan mengubah data sumber tanpa alasan dan dokumentasi.
- Jangan menghilangkan baris invalid secara diam-diam.
- Tampilkan penyebab invalid secara spesifik.
- Jangan menyatakan seluruh data valid jika masih ada error.
- Preview harus mencerminkan hasil validasi yang benar-benar akan diproses.
- Jangan menyimpan atau merilis batch otomatis tanpa persetujuan pengguna.

## 8. Hak Akses Pengguna

Sistem memiliki tiga kelompok pengguna utama.

### Super Admin

Memiliki kewenangan untuk:

- Mengunggah data.
- Melakukan validasi dan pengolahan.
- Mengelola batch.
- Melakukan rilis sesuai prosedur.
- Mengelola master data sesuai kewenangan.
- Mengakses audit dan aktivitas sistem.

### Pegawai

Memiliki kewenangan untuk:

- Melihat data RILIS.
- Menggunakan filter.
- Melihat dashboard dan analisis.
- Mengunduh data yang diizinkan.

Pegawai tidak boleh mengunggah, mengolah, atau merilis data.

### Viewer Eksekutif

Memiliki akses untuk:

- Melihat data RILIS.
- Melihat data PRIVATE sesuai ketentuan.
- Memberikan komentar atau masukan.

Viewer tidak memiliki kewenangan untuk mengunggah atau memproses data.

### Ketentuan akses

- Terapkan otorisasi pada backend, bukan hanya menyembunyikan tombol.
- Periksa middleware, policy, dan validasi setiap endpoint.
- Jangan memberikan akses lebih luas dari kewenangan pengguna.
- Jangan menganggap semua pengguna yang sudah login memiliki hak akses yang sama.

## 9. Status dan Visibilitas Data

Status data harus dipertahankan sesuai aturan sistem:

- DRAFT.
- PRIVATE.
- RILIS.
- NON-RILIS.

Data yang belum dirilis tidak boleh terlihat oleh pengguna yang tidak memiliki kewenangan.

Data PRIVATE hanya dapat diakses oleh Super Admin dan Viewer Eksekutif sesuai ketentuan sistem.

Perubahan status harus tercatat dan dapat ditelusuri.

## 10. Standar Penulisan Kode

Kode harus:

- Mudah dibaca dan dipahami.
- Menggunakan penamaan yang konsisten.
- Menghindari duplikasi.
- Menggunakan pemisahan tanggung jawab yang jelas.
- Memiliki validasi input yang tepat.
- Memiliki penanganan error yang memadai.
- Menghindari fungsi terlalu panjang dan kompleks.
- Tidak menyimpan konfigurasi sensitif secara hardcoded.

### Komentar kode

Komentar harus menjelaskan tujuan dan alasan proses penting, bukan sekadar mengulang nama fungsi.

Hindari komentar berlebihan, komentar generik, atau komentar yang terlihat seperti dibuat otomatis.

Developer berikutnya harus dapat memahami alur kode tanpa harus menebak-nebak maksud implementasi.

### Laravel

- Ikuti pola arsitektur Laravel yang sudah digunakan proyek.
- Gunakan Form Request untuk validasi apabila sesuai dengan pola proyek.
- Gunakan Service untuk logika bisnis kompleks.
- Gunakan Policy atau middleware untuk otorisasi.
- Gunakan database transaction untuk proses multi-langkah yang harus konsisten.
- Gunakan Eloquent secara tepat dan hindari N+1 query.
- Jangan menaruh seluruh logika bisnis di Controller.
- Jangan membuat abstraksi berlebihan untuk pekerjaan sederhana.

## 11. Standar UI/UX

Tampilan SIDATEX harus profesional dan sesuai karakter aplikasi statistik pemerintahan.

Karakter desain:

- Profesional.
- Bersih.
- Modern.
- Konsisten.
- Mudah dipahami.
- Responsif.
- Tidak terlalu ramai.

Gunakan identitas visual BPS dengan dominasi navy/biru dan warna pendukung yang konsisten.

Ketentuan:

- Pertahankan konsistensi sidebar, navbar, tabel, kartu, dan formulir.
- Pastikan teks mudah dibaca.
- Pastikan kontras memadai.
- Hindari komponen yang terlalu padat.
- Tabel harus nyaman digunakan untuk data besar.
- Filter harus mudah ditemukan dan digunakan.
- Tampilan harus tetap rapi ketika konten melebar atau di-scroll.
- Jangan menyalin identitas atau tampilan aplikasi lain secara langsung.

Setiap perubahan UI harus mempertahankan fungsi yang sudah berjalan.

## 12. Dashboard dan Analisis Statistik

Dashboard harus menggunakan data aktual dari database, bukan angka contoh yang ditampilkan seolah-olah data nyata.

Fitur analisis dapat mencakup:

- Periode bulanan.
- Triwulanan.
- Tahunan.
- Ekspor.
- Impor.
- Nilai perdagangan.
- Berat bersih.
- Pertumbuhan MoM.
- Pertumbuhan QoQ.
- Pertumbuhan YoY.
- Perbandingan provinsi dan kabupaten/kota.
- Pelabuhan.
- Negara mitra.
- Komoditas atau HS.

Ketentuan:

- Rumus statistik harus jelas dan konsisten.
- Perhatikan periode pembanding.
- Tangani nilai nol dan data kosong dengan benar.
- Jangan menghasilkan angka pertumbuhan yang menyesatkan.
- Filter harus memengaruhi seluruh komponen yang relevan.
- Angka pada kartu, grafik, dan tabel harus konsisten.

## 13. Testing dan Quality Assurance

Setiap perubahan wajib diuji sesuai dampaknya.

Pengujian dapat meliputi:

- Unit test.
- Feature test.
- Validasi upload.
- Pengujian mapping.
- Pengujian otorisasi.
- Pengujian dashboard.
- Pengujian filter.
- Pengujian agregasi.
- Pemeriksaan log error.
- Pemeriksaan integritas database.

Setelah perubahan:

1. Jalankan pemeriksaan kode yang relevan.
2. Uji fitur yang diubah.
3. Uji fitur terkait yang berpotensi terdampak.
4. Pastikan tidak ada error baru.
5. Laporkan hasil pengujian secara jujur.

Jangan mengklaim fitur berhasil hanya karena kode berhasil disimpan.

## 14. Git dan Version Control

- Periksa `git status` sebelum memulai.
- Jangan menghapus perubahan pengguna.
- Jangan melakukan reset atau checkout destruktif tanpa izin.
- Jangan menghapus stash yang belum diverifikasi.
- Jangan melakukan commit atau push tanpa instruksi.
- Jangan memasukkan `.env`, credential, backup database, atau data sensitif ke repository.
- Periksa perubahan sebelum commit.
- Pisahkan perubahan yang tidak berkaitan jika memungkinkan.

## 15. Aturan Dokumentasi dan Pelaporan

Setiap pekerjaan harus dilaporkan dengan format:

**A. Tujuan perubahan**
Apa yang diperbaiki atau ditambahkan.

**B. File yang berubah**
Daftar file beserta alasan perubahan.

**C. Dampak sistem**
Fitur, database, dan pengguna yang terdampak.

**D. Pengujian**
Perintah dan hasil pengujian yang benar-benar dijalankan.

**E. Status database**
Jelaskan apakah database berubah atau tidak.

**F. Risiko atau pekerjaan lanjutan**
Hal yang masih perlu diperiksa.

Bedakan dengan jelas pekerjaan yang sudah dilakukan, baru disimulasikan, dan masih berupa rekomendasi.

## 16. Protokol Ketika Instruksi Tidak Jelas

Jika permintaan berpotensi:

- Menghapus data.
- Mengubah transaksi historis.
- Mengubah status rilis.
- Mengubah mapping resmi.
- Mengubah struktur database.
- Mengubah hak akses.
- Menjalankan sinkronisasi massal.

Hentikan sebelum melakukan tindakan tersebut dan minta persetujuan eksplisit.

Jangan mengambil keputusan bisnis atau metodologi statistik berdasarkan asumsi sendiri.

---

## PRINSIP AKHIR

SIDATEX adalah sistem pengelolaan data statistik yang digunakan untuk mendukung pekerjaan BPS Provinsi Riau.

Prioritas utama bukan sekadar membuat fitur terlihat berhasil, tetapi memastikan setiap proses benar, aman, dapat diverifikasi, dan dapat dipertanggungjawabkan.

**Jika harus memilih antara kecepatan pengerjaan dan keamanan serta akurasi data, selalu prioritaskan keamanan dan akurasi data.**
