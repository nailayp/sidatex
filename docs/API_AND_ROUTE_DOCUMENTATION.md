# Dokumentasi Route dan Hak Akses (Route & Access Documentation) — SIDATEX

**Sumber Audit:** [routes/web.php](file:///d:/laragon/www/sidatex/routes/web.php), [bootstrap/app.php](file:///d:/laragon/www/sidatex/bootstrap/app.php), dan keluaran `Route::getRoutes()` Laravel 13
**Total Rute Terdaftar:** **46 rute HTTP** *(tidak ada endpoint API eksternal/publik; seluruh endpoint JSON merupakan endpoint internal aplikasi yang dilindungi cookie session + CSRF + middleware Laravel)*

---

## 1. Kategori Endpoint

Seluruh rute dikelompokkan berdasarkan peruntukannya:
1. **Rute Publik & Infrastruktur:** Healthcheck, redirect awal, login, logout, dan signed local storage route bawaan Laravel.
2. **Rute Halaman (HTML View):** Merender antarmuka Blade bagi peran berwenang.
3. **Rute AJAX / Internal JSON:** Endpoint internal berautentikasi sesi untuk memuat metrik grafik, tabel terfilter, komentar, dan status batch.
4. **Rute Upload & Manajemen Batch (Khusus Super Admin):** Preview, penyimpanan transaksi, pengubahan metadata, toggle status `PRIVATE` ↔ `RILIS`, serta alur Trash/Restore/Hapus Permanen.
5. **Rute Ekspor Unduhan (`attachment`):** Mengunduh Excel (`.xlsx`) dan PDF secara streaming/binary.

> [!NOTE]
> Semua rute di bawah `web` dilengkapi proteksi CSRF Laravel untuk method `POST`/`DELETE`, serta header keamanan dari middleware global [SecurityHeaders.php](file:///d:/laragon/www/sidatex/app/Http/Middleware/SecurityHeaders.php).

---

## 2. Tabel Rincian Seluruh Rute Aktif

### A. Publik, Autentikasi, & Infrastruktur

| Method | URI | Nama Route | Controller / Target | Middleware | Akses Role | Kategori & Fungsi | Respons Umum |
|---|---|---|---|---|---|---|---|
| `GET` | `/up` | `-` | Closure (Laravel healthcheck) | — | Publik | Kesehatan sistem | HTTP `200` OK |
| `GET` | `/` | `home` | Closure (`routes/web.php`) | `web` | Publik | Redirect ke `/dashboard` (jika login) atau `/login` | HTTP `302` Redirect |
| `GET` | `/login` | `login` | `LoginController@showLoginForm` | `web` | Publik / Guest | Menampilkan form masuk SIDATEX | HTTP `200` HTML |
| `POST` | `/login` | `login.process` | `LoginController@login` | `web` | Publik / Guest | Autentikasi + *rate limiter* 5x/60 dtk per `(username\|IP)` | `302` ke `/upload-data` (Super Admin) atau `/dashboard`; `429` jika limit tercapai |
| `POST` | `/logout` | `logout` | `LoginController@logout` | `web, auth` | Semua User Login | Logout, invalidasi sesi, regenerasi CSRF token, log aktivitas | HTTP `302` ke `/login` |
| `GET` | `/storage/{path}` | `storage.local` | Closure (Laravel `serve`) | *Signed URL* | Internal (Signed) | Melayani berkas lokal tersign dari disk `local` (`403` tanpa signature valid) | Binary file / `403` |
| `PUT` | `/storage/{path}` | `storage.local.upload` | Closure (Laravel `serve`) | *Signed URL* | Internal (Signed) | Unggahan bertanda tangan sementara bawaan FilesystemServiceProvider | `200` / `403` tanpa signature |

---

### B. Dashboard, Filtering, & Analisis (Halaman + AJAX Internal + Ekspor)

| Method | URI | Nama Route | Controller | Middleware | Akses Role | Kategori & Fungsi | Respons Umum |
|---|---|---|---|---|---|---|---|
| `GET` | `/dashboard` | `dashboard` | `DashboardController@index` | `web, auth` | Semua Role *(cakupan role)* | Halaman Dashboard Tunggal 4 Tab | HTTP `200` HTML (`PRIVATE` hanya tampil utk Super Admin & Viewer) |
| `GET` | `/dashboard/default` | `dashboard.default` | `DashboardController@index` | `web, auth` | Semua Role | Alias halaman Dashboard utama | HTTP `200` HTML |
| `GET` | `/distribusi/dashboard` | `distribusi.dashboard` | Closure -> `DashboardController@index` | `web, auth` | Semua Role | Shortcut Dashboard dengan `sumber=distribusi` | HTTP `200` HTML |
| `GET` | `/neraca/dashboard` | `neraca.dashboard` | Closure -> `DashboardController@index` | `web, auth` | Semua Role | Shortcut Dashboard dengan `sumber=neraca` | HTTP `200` HTML |
| `GET` | `/dashboard/metrics` | `dashboard.metrics` | `DashboardController@metrics` | `web, auth` | Semua Role *(cakupan role)* | **AJAX Internal:** Metrik KPI resmi Dashboard | `200` JSON `{success, data}` |
| `GET` | `/dashboard/data` | `dashboard.data` | `DashboardController@data` | `web, auth` | Semua Role *(cakupan role)* | **AJAX Internal:** Payload penuh 4 tab terfilter | `200` JSON payload dashboard |
| `GET` | `/dashboard/export/pdf` | `dashboard.export.pdf` | `DashboardController@exportPdf` | `web, auth` | Semua Role *(cakupan role)* | **Ekspor:** Unduh PDF grafik/ringkasan terfilter | `200` `application/pdf`; `422` jika parameter `chart` invalid |
| `GET` | `/dashboard/export/excel` | `dashboard.export.excel` | `DashboardController@exportExcel` | `web, auth` | Semua Role *(cakupan role)* | **Ekspor:** Unduh Excel tabel tabulasi terfilter | `200` `.xlsx`; `422` jika parameter `table` invalid |
| `GET` | `/distribusi/metrics` | `distribusi.metrics` | `DistributionController@getMetrics` | `web, auth` | Semua Role *(RILIS only)* | **AJAX Internal:** Metrik BRS Distribusi (`RILIS`) per tahun/bulan | `200` JSON `{success, ekspor, impor, neraca, ...}`; `500` jika error |
| `GET` | `/neraca/metrics` | `neraca.metrics` | `NeracaController@getMetrics` | `web, auth` | Semua Role *(RILIS only)* | **AJAX Internal:** Metrik BRS Neraca (`RILIS`) per tahun | `200` JSON `{success, tahun, summary, monthly, sektor, bec}` |
| `GET` | `/filtering-data` | `filtering-data` | `FilteringController@index` | `web, auth` | Semua Role *(cakupan role)* | Halaman penelusuran transaksi terfilter | HTTP `200` HTML |
| `GET` | `/filtering-data/query` | `filtering-data.query` | `FilteringController@query` | `web, auth` | Semua Role *(cakupan role)* | **AJAX Internal:** Query & pagination transaksi terfilter | `200` JSON `{success, summary, data}`; `422` jika filter tidak valid |
| `GET` | `/analisis-perdagangan` | `analisis-perdagangan` | `AnalisisController@index` | `web, auth` | Semua Role *(RILIS only)* | Halaman Analisis Perdagangan (sumber Distribusi `RILIS`) | HTTP `200` HTML |
| `GET` | `/analisis-perdagangan/data` | `analisis-perdagangan.data` | `AnalisisController@getData` | `web, auth` | Semua Role *(RILIS only)* | **AJAX Internal:** Top 10 komoditas/negara, top 5 pelabuhan, & growth | `200` JSON `{success, top_komoditas, top_negara, ...}` |

---

### C. Manajemen Data, Komentar, & Log Aktivitas

| Method | URI | Nama Route | Controller | Middleware | Akses Role | Kategori & Fungsi | Respons Umum |
|---|---|---|---|---|---|---|---|
| `GET` | `/manajemen-data` | `manajemen-data` | `UploadController@manajemen` | `web, auth` | Semua Role *(cakupan role)* | Halaman daftar batch aktif (`Pegawai`: `RILIS`; `Super Admin`/`Viewer`: `RILIS+PRIVATE`) | HTTP `200` HTML |
| `GET` | `/manajemen-data/export-list` | `manajemen-data.export-list` | `UploadController@exportBatchList` | `web, auth` | Semua Role *(cakupan role)* | **Ekspor:** Unduh Excel daftar batch aktif terfilter | `200` `.xlsx` + log aktivitas |
| `GET` | `/manajemen-data/{batchId}` | `manajemen-data.show` | `UploadController@show` | `web, auth` | Semua Role *(cakupan role)* | Halaman detail batch & tabel transaksi paginated | `200` HTML; `403` jika batch di Trash / status terlarang; `404` jika tidak ada |
| `GET` | `/manajemen-data/{batchId}/export` | `manajemen-data.export` | `UploadController@export` | `web, auth` | Semua Role *(cakupan role)* | **Ekspor:** Unduh Excel seluruh/filtered transaksi dalam batch | `200` `.xlsx`; `403` jika di Trash / non-izin |
| `GET` | `/comments/batch/{batchId}` | `comments.batch` | `CommentController@getByBatch` | `web, auth` | **Super Admin & Viewer Eksekutif** | **AJAX Internal:** Ambil daftar catatan batch | `200` JSON; `403` untuk Pegawai / batch di Trash (non-admin) |
| `POST` | `/comments` | `comments.store` | `CommentController@store` | `web, auth` | **Super Admin & Viewer Eksekutif** | **AJAX Internal:** Tambah komentar (maks. 2.000 karakter) | `201` JSON; `403` untuk Pegawai; `422` validasi |
| `DELETE` | `/comments/{commentId}` | `comments.destroy` | `CommentController@destroy` | `web, auth` | **Super Admin / Pemilik Komentar (Viewer)** | **AJAX Internal:** Hapus komentar (`Viewer` hanya milik sendiri) | `200` JSON; `403` jika bukan haknya; `404` jika tidak ada |
| `GET` | `/activity-logs` | `activity-logs` | `ActivityLogController@index` | `web, auth` | **Khusus Super Admin** | Halaman riwayat log audit sistem | `200` HTML (Super Admin); `302` redirect (Viewer HTML) / `403` JSON (Viewer AJAX); `403` (Pegawai) |

---

### D. Upload, Pengolahan, Release, dan Trash (Khusus Super Admin — Middleware `superadmin`)

Seluruh rute di bawah ini berada pada grup middleware `web, auth, superadmin` (`EnsureSuperAdmin` mengembalikan **HTTP 403** untuk Pegawai & Viewer Eksekutif baik pada HTML maupun JSON/AJAX):

| Method | URI | Nama Route | Controller | Kategori & Fungsi | Respons Umum |
|---|---|---|---|---|---|
| `GET` | `/upload-data` | `upload-data` | `UploadController@index` | **Halaman:** Form unggah DBF (Distribusi/Neraca) & Excel `.xlsx` (Distribusi) + Petunjuk Kolom | `200` HTML; `403` non-Super Admin |
| `GET` | `/upload-data/template/{schema}` | `upload.template` | `UploadController@downloadTemplate` | **Template:** Unduh template `.xlsx` 4 skema DBF (`ekspor_distribusi`, `impor_distribusi`, `ekspor_neraca`, `impor_neraca`) | `200` `.xlsx`; `404` jika skema invalid; `403` non-Super Admin |
| `POST` | `/upload-data/preview` | `upload.preview` | `ExcelPreviewController@preview` | **Upload & Validasi:** Streaming preview DBF / Excel `.xlsx` tanpa menulis DB (`null` utk bulan kosong) | `200` JSON (`VALID`/`ERROR` + `preview_token` jika 100% valid); `422` format `.xls` / struktur invalid / master error |
| `POST` | `/upload-data/process` | `upload.process` | `UploadController@store` | **Upload & Simpan:** Simpan batch & transaksi secara transaksional + cek konflik periode atomik + mart BRS | `200` JSON / `302` redirect; `409` duplikasi periode; `422` gagal validasi; `413` melebihi batas upload PHP |
| `GET` | `/upload-data/check-batch-status` | `upload.check-status` | `UploadController@checkBatchStatus` | **AJAX Internal:** Cek ketersediaan batch periode setelah gangguan koneksi | `200` JSON `{exists, ...}` |
| `GET` | `/neraca/upload` | `neraca.upload` | `NeracaController@uploadView` | **Halaman:** Form unggah & pratinjau khusus Excel resmi BRS Neraca | `200` HTML; `403` non-Super Admin |
| `POST` | `/neraca/upload/preview` | `neraca.upload.preview` | `NeracaController@previewUpload` | **Upload & Preview Neraca:** Streaming `XMLReader` sheet `RawDataEkspor`/`RawDataImpor` + deteksi `conflicting_batch` (maks. 100 MB, simpan temp saja) | `200` JSON `{success, preview}`; `422` error validasi/struktur |
| `GET` | `/neraca/upload/rows` | `neraca.upload.rows` | `NeracaController@paginatedPreview` | **AJAX Internal:** Pagination baris preview Excel Neraca dari sesi sementara | `200` JSON `{success, pagination}`; `404` sesi habis; `500` masked error |
| `POST` | `/manajemen-data/{batchId}/update` | `manajemen-data.update` | `UploadController@update` | **Mutasi Batch:** Edit `nama_file` dan `jenis_data` (khusus `PRIVATE`, non-Trash) | `200` JSON / `302`; `422` jika batch `RILIS`/Trash/status ilegal; `409` tabrakan periode |
| `POST` | `/manajemen-data/{batchId}/toggle-release` | `manajemen-data.toggle-release` | `UploadController@toggleRelease` | **Release Batch:** `PRIVATE` → `RILIS`, atau `RILIS` → `PRIVATE` (wajib `alasan_penarikan` 10–500 karakter) | `200` JSON / `302`; `422` jika di Trash atau alasan kurang |
| `POST` | `/manajemen-data/{batchId}/delete` | `manajemen-data.destroy` | `UploadController@destroy` | **Trash:** Pindah 1 batch ke `trash` | `200` JSON / `302`; `404`/`422` |
| `POST` | `/manajemen-data/bulk-delete` | `manajemen-data.bulk-delete` | `UploadController@bulkDestroy` | **Trash:** Pindah banyak batch ke `trash` | `200` JSON / `302` |
| `GET` | `/trash-data` | `trash-data` | `UploadController@trash` | **Halaman:** Daftar batch di dalam Trash | `200` HTML; `403` non-Super Admin |
| `POST` | `/manajemen-data/{batchId}/restore` | `manajemen-data.restore` | `UploadController@restore` | **Pulihkan:** Kembalikan 1 batch dari `trash` ke aktif (tolak `409` bila periode single/multi-periode bentrok batch aktif) | `200` JSON / `302`; `409` konflik periode |
| `POST` | `/trash-data/bulk-restore` | `trash-data.bulk-restore` | `UploadController@bulkRestore` | **Pulihkan:** Kembalikan banyak batch dari `trash` (tolak batch bentrok `409` tanpa merusak batch lain) | `200` JSON / `302` / `409` |
| `POST` | `/manajemen-data/{batchId}/force-delete` | `manajemen-data.force-delete` | `UploadController@forceDelete` | **Hapus Permanen:** Wajib `alasan_hapus` (10–500 kar.) + `konfirmasi_hapus = "HAPUS PERMANEN"` | `200` JSON / `302`; `422` konfirmasi gagal |
| `POST` | `/trash-data/bulk-force-delete` | `trash-data.bulk-force-delete` | `UploadController@bulkForceDelete` | **Hapus Permanen Massal:** Aturan konfirmasi sama, log audit individual per batch | `200` JSON / `302`; `422` konfirmasi gagal |
