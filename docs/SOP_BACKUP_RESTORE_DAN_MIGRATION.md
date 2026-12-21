# SOP Backup, Restore, dan Kesiapan Migration SIDATEX

Dokumen ini menjadi pedoman standar operasional pencadangan database MySQL, pencadangan konfigurasi dan berkas aplikasi, pemulihan database (*restore*) yang aman, serta checklist wajib sebelum menjalankan migration **Stage 1** (`2026_12_11_000001`) dan **Stage 2** (`2026_12_11_000002`).

---

## 1. Pemisahan Backup Database vs Berkas Aplikasi & Aturan Keamanan

| Komponen | Lokasi Sumber | Apa yang Dicadangkan | Tujuan Simpan yang Disarankan | Masuk Git? |
|---|---|---|---|---|
| **Database MySQL** | Database `sidatex` | Struktur 28 tabel, PK, 36 FK, 101 index, data master, transaksi, mart, `activity_logs`, `migrations` | `storage/backups/` (atau disk eksternal terpisah) | **DILARANG** (`*.sql` & `/storage/backups/` di-ignore) |
| **Konfigurasi Rahasia** | `.env` | `APP_KEY`, konfigurasi DB, sesi, integrasi lokal | Lokasi aman terpisah di luar repositori (akses terbatas admin) | **DILARANG** (`.env` di-ignore; jangan bagikan isi `.env` ke log/chat) |
| **Berkas Aplikasi** | `storage/app/` | Unggahan mentah Excel, berkas DBF (`raw_neraca/`, `uploads/`, dll.) | Direktori arsip terpisah di luar `git working tree` | **DILARANG** |

> [!CAUTION]
> **Dilarang keras** memasukkan file `.env`, dump `.sql`, ataupun berkas unggahan `storage/app/` ke dalam repositori Git atau menyalinnya ke folder publik `public/`.

---

## 2. Prosedur Backup Database MySQL (Read-Only & Tervalidasi)

### A. Menggunakan Skrip Terotomasi PowerShell (Direkomendasikan)

Gunakan [backup-sidatex-db.ps1](file:///d:/laragon/www/sidatex/scripts/backup-sidatex-db.ps1):

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\backup-sidatex-db.ps1
```

Perilaku skrip:
1. Membaca `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` dari `.env` (atau parameter eksplisit) menggunakan file sementara `--defaults-extra-file` yang otomatis dihapus di blok `finally` — **password tidak pernah dicetak ke terminal, argumen proses, maupun log**.
2. Menjalankan `mysqldump.exe` MySQL 8 dengan flag read-only konsisten (`--single-transaction --routines --triggers --events --hex-blob --default-character-set=utf8mb4`) dan **`--result-file`** (menghindari encoding UTF-16LE BOM dari operator `>` PowerShell).
3. Menulis ke berkas sementara `*.sql.tmp` terlebih dahulu tanpa menimpa backup historis (`sidatex_backup_<db>_yyyyMMdd_HHmmss.sql`).
4. Memeriksa:
   - exit code `mysqldump` = `0`,
   - ukuran berkas `> 1024 bytes`,
   - baris penutup `-- Dump completed on` ada pada ekor berkas.
5. Hanya jika seluruh validasi lulus, `.sql.tmp` dipromosikan (`Move-Item`) menjadi `.sql` dan menampilkan lokasi, ukuran, serta hash SHA-256. Jika gagal, `.sql.tmp` dihapus otomatis agar berkas korup tidak tertinggal.

### B. Perintah Manual PowerShell (Tanpa Operator `>`)

```powershell
$mysqldump = "D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysqldump.exe"
$ts = Get-Date -Format "yyyyMMdd_HHmmss"
$tmpFile = "storage\backups\sidatex_backup_$ts.sql.tmp"
$finalFile = "storage\backups\sidatex_backup_$ts.sql"

& $mysqldump --host=127.0.0.1 --port=3306 --user=root -p `
  --single-transaction --routines --triggers --events --hex-blob `
  --default-character-set=utf8mb4 --result-file="$tmpFile" sidatex

if ($LASTEXITCODE -ne 0) { Remove-Item $tmpFile -ErrorAction SilentlyContinue; throw "mysqldump gagal ($LASTEXITCODE)" }
if ((Get-Content $tmpFile -Tail 5) -notmatch "-- Dump completed on") { Remove-Item $tmpFile -ErrorAction SilentlyContinue; throw "Dump tidak lengkap" }
Move-Item $tmpFile $finalFile
```

---

## 3. SOP Backup Tambahan (`.env` dan `storage/app/`)

Jalankan pencadangan berkas aplikasi ke folder terpisah **di luar** repositori Git (contoh: `D:\backups\sidatex_app\20261216\`) sebelum melakukan migrasi atau perubahan besar:

```powershell
$appBackupRoot = "D:\backups\sidatex_app\$(Get-Date -Format 'yyyyMMdd_HHmmss')"
New-Item -ItemType Directory -Path $appBackupRoot -Force | Out-Null

# 1. Cadangkan file .env ke lokasi terpisah dengan izin terbatas (JANGAN taruh di public/ atau git)
Copy-Item -LiteralPath ".env" -Destination (Join-Path $appBackupRoot ".env.backup")

# 2. Cadangkan seluruh storage/app/ (mencakup unggahan Excel & DBF sumber) tanpa mengubah sumber
$storageDst = Join-Path $appBackupRoot "storage_app"
robocopy "storage\app" "$storageDst" /E /COPY:DAT /R:2 /W:2 /NFL /NDL
if ($LASTEXITCODE -ge 8) { throw "Backup storage/app gagal (robocopy exit=$LASTEXITCODE)" }

Write-Host "Backup .env dan storage/app selesai ke: $appBackupRoot"
```

---

## 4. Prosedur Restore Database (Terisolasi & Terkendali)

> [!CAUTION]
> **PERINGATAN KERAS:** Proses restore menjalankan `DROP TABLE IF EXISTS` dan **menimpa/mengganti seluruh data** pada database target. **Jangan pernah menjalankan restore otomatis ke `sidatex`!**

### A. Aturan Wajib Sebelum Restore
1. Pastikan file `.sql` sumber lolos verifikasi integritas (`-- Dump completed on` ada pada akhir file dan hash SHA-256 cocok).
2. **Untuk pengujian/verifikasi backup:** **SELALU** restore ke database sementara terisolasi (`sidatex_restore_verify`), **bukan** ke `sidatex`.
3. **Untuk pemulihan darurat ke database operasional:** pastikan aplikasi dalam mode maintenance (`php artisan down`), ambil terlebih dahulu dump kondisi rusak untuk forensik bila diperlukan, verifikasi ulang nama database target, dan minta konfirmasi eksplisit penanggung jawab.

### B. Langkah Uji Restore pada Database Sementara (PowerShell)

```powershell
$mysqlCli = "D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe"
$backupFile = "storage\backups\NAMA_FILE_BACKUP.sql"   # Ganti dengan path backup terverifikasi
$tempDb = "sidatex_restore_verify"

# 1. Verifikasi penanda akhir dump sebelum restore
if ((Get-Content $backupFile -Tail 5) -notmatch "-- Dump completed on") {
    throw "DIBATALKAN: berkas backup tidak memiliki '-- Dump completed on'."
}

# 2. Buat DB sementara dan restore memakai -e "SOURCE ..." (tanpa operator < PowerShell)
& $mysqlCli --host=127.0.0.1 --port=3306 --user=root -e "CREATE DATABASE IF NOT EXISTS ``$tempDb`` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
if ($LASTEXITCODE -ne 0) { throw "Gagal membuat DB sementara" }

$sourcePath = (Resolve-Path $backupFile).Path -replace '\\', '/'
& $mysqlCli --host=127.0.0.1 --port=3306 --user=root --default-character-set=utf8mb4 $tempDb -e "SOURCE $sourcePath"
if ($LASTEXITCODE -ne 0) { throw "Restore ke DB sementara gagal ($LASTEXITCODE)" }

# 3. Verifikasi tabel, FK, dan agregat transaksi pada $tempDb sebelum menghapusnya
& $mysqlCli --host=127.0.0.1 --port=3306 --user=root $tempDb -e "
  SELECT COUNT(*) AS jml_tabel FROM information_schema.TABLES WHERE TABLE_SCHEMA='$tempDb';
  SELECT COUNT(*) AS jml_fk FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA='$tempDb';
  SELECT COUNT(*) AS tx_dist, SUM(nilai) AS nilai_dist FROM distribusi_transactions;
  SELECT COUNT(*) AS tx_neraca, SUM(nilai) AS nilai_neraca FROM neraca_transactions;
  SELECT COUNT(*) AS jml_mts FROM monthly_trade_summaries;
"

# 4. Setelah verifikasi selesai, bersihkan DB sementara
# & $mysqlCli --host=127.0.0.1 --port=3306 --user=root -e "DROP DATABASE ``$tempDb``;"
```

### C. Restore Terkonfirmasi ke Target Database yang Benar

Apabila pemulihan darurat ke target yang ditentukan (`$targetDb`) memang mutlak diperlukan:

```powershell
$mysqlCli = "D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe"
$targetDb = Read-Host "Masukkan NAMA database target yang akan DITIMPA (mis. sidatex)"
$backupFile = "storage\backups\NAMA_FILE_BACKUP.sql"

if ([string]::IsNullOrWhiteSpace($targetDb)) { throw "Nama database target kosong." }
if ((Get-Content $backupFile -Tail 5) -notmatch "-- Dump completed on") {
    throw "DIBATALKAN: berkas backup tidak lengkap."
}

Write-Warning "PERINGATAN: Operasi ini akan MENIMPA seluruh tabel dan data pada database '$targetDb'!"
$confirm = Read-Host "Ketik persis 'RESTORE-$targetDb' untuk melanjutkan"
if ($confirm -ne "RESTORE-$targetDb") {
    throw "Restore dibatalkan oleh pengguna."
}

$sourcePath = (Resolve-Path $backupFile).Path -replace '\\', '/'
& $mysqlCli --host=127.0.0.1 --port=3306 --user=root --default-character-set=utf8mb4 $targetDb -e "SOURCE $sourcePath"
if ($LASTEXITCODE -ne 0) { throw "Restore gagal dengan exit code $LASTEXITCODE" }
```

### D. Catatan Recovery Plan Kegagalan Migration (MySQL Implicit Commit)
- **Mengapa rollback Laravel tidak cukup di MySQL:** Pada MySQL 8, DDL (`ALTER TABLE`, `DROP FOREIGN KEY`, `DROP INDEX`, `ADD UNIQUE`) memicu *implicit commit*. Kegagalan di tengah migration tidak otomatis dibatalkan oleh transaksi Laravel.
- **Gagal sebelum DDL (precondition guard):** Tidak ada skema berubah; selesaikan error precondition lalu ulangi uji.
- **Gagal di tengah Stage 1 / Stage 2:** Wajib lakukan **restore penuh** dari backup `.sql` pra-migration ke database target (jangan andalkan `migrate:rollback`).
- **Gagal sesudah kedua migration sukses:** Bila pelabuhan nasional (`kabkota_id = NULL`) sudah masuk atau data pasca-sync sudah berjalan, `Stage 1 down()` akan memblokir rollback demi keamanan — gunakan **restore penuh** dari backup `.sql`.

---

## 5. Checklist Kesiapan Pra-Migration Stage 1 & Stage 2

Seluruh butir di bawah **wajib** terpenuhi sebelum menjalankan `php artisan migrate` pada database target:

- [ ] **1. Backup SQL penuh terbaru berhasil & tervalidasi:** Dijalankan melalui `scripts\backup-sidatex-db.ps1` dengan exit code `0`, ukuran wajar (`>= 35 MB` untuk kondisi saat ini), penanda `-- Dump completed on` terverifikasi, dan hash SHA-256 dicatat.
- [ ] **2. Uji restore backup pada database sementara lulus:** Backup terbaru sudah diuji restore ke DB MySQL sementara (`sidatex_restore_verify`) dengan hasil jumlah tabel (`28`), FK (`36`), index (`101`), jumlah baris, `SUM(nilai)`/`SUM(berat)` Distribusi & Neraca, serta `monthly_trade_summaries` cocok 100%, lalu DB sementara dibersihkan.
- [ ] **3. Backup `.env` dan `storage/app/` tersedia:** Salinan aman `.env` dan folder `storage/app/` (termasuk Excel & DBF mentah) tersimpan lengkap di direktori arsip eksternal di luar Git.
- [ ] **4. Git working tree diperiksa:** Menjalankan `git status` dan `git diff --check`; tidak ada konflik merge, skrip tak dikenal, atau modifikasi tak disengaja pada file migration.
- [ ] **5. File migration sesuai hasil audit:** [2026_12_11_000001](file:///d:/laragon/www/sidatex/database/migrations/2026_12_11_000001_upgrade_master_pelabuhan_for_national_and_unlocode.php) dan [2026_12_11_000002](file:///d:/laragon/www/sidatex/database/migrations/2026_12_11_000002_add_kode2_to_master_negara_and_placeholder_flag_to_master_hs.php) tidak diubah setelah lulus simulasi MySQL 8.0.30 & 36 suite tes PHPUnit SQLite `:memory:`.
- [ ] **6. Data operasional telah diperiksa read-only:** Dipastikan `0` duplikat `un_locode` non-kosong, `0` orphan FK `distribusi_transactions` / `neraca_transactions` / `monthly_trade_summaries`, `98` kode placeholder HS6 tanpa atribut klasifikasi/referensi transaksi, dan baris anomali `pelabuhan_id=40` (`RIAU`) memiliki `0` referensi.
- [ ] **7. Persetujuan eksplisit tersedia:** Persetujuan tertulis dari penanggung jawab SIDATEX / tim BPS sudah diterima sebelum jendela pemeliharaan (`php artisan down` -> `migrate` -> verifikasi skema -> `php artisan up`), serta dipahami bahwa tahap sinkronisasi master lanjutan tetap menunggu keputusan tim BPS (untuk `IDFTG`, `IDBAH`/`IDJYP`, `000`/`116`/`572`, `61099020`, 10 wilayah luar Riau, `1472`, dan pembersihan anomali).
