# Laporan Phase 7.2 — Implementasi Keputusan Aturan C-to-C (`[P7-M02]`) SIDATEX

**Sistem:** SIDATEX — Sistem Informasi Data Ekspor–Impor BPS Provinsi Riau
**Tanggal:** 19 Desember 2026
**Status:** **`SELESAI & TERVERIFIKASI`**

---

## 1. Kondisi Implementasi Sebelum vs Sesudah

| Aspek | Kondisi Sebelum Phase 7.2 | Kondisi Sesudah Phase 7.2 |
|---|---|---|
| **`StatisticsCalculationService::getOfficialDashboardMetrics()`** | Memblokir `C-to-C` bila tahun berjalan ada celah bulan, namun tetap menghitung `C-to-C` apabila hanya tahun pembanding (`Y-1`) yang belum lengkap selama minimal ada 1 bulan di `Y-1` (`$hasAnyPrevCum`). | Mewajibkan kelengkapan **kedua tahun** (`empty($currCtocMissing) && empty($prevCtocMissing)`) untuk bulan `1..$latestMonth`; mengembalikan `ctoc = null`, `ctoc_volume = null`, dan `ctoc_reason = "Tidak dapat dihitung karena data periode pembanding belum lengkap."`. |
| **`DashboardController::computeCumulativeCtoc()`** | Hanya mengembalikan `null` bila tahun berjalan ada bulan kosong atau seluruh bulan `1..targetBulan` di `Y-1` kosong; bila hanya sebagian bulan `Y-1` kosong (mis. Sep kosong), tetap menghitung angka dengan peringatan. | Mengembalikan `fob = null`, `volume = null`, dan keterangan eksplisit `"Tidak dapat dihitung karena data periode pembanding belum lengkap (...)"` apabila satu bulan pun pada `1..targetBulan` di `Y-1` tidak tersedia. |
| **`DistributionStatisticsService::getSummaryMetrics()`** | Hanya mengecek `COUNT(*) > 0` pada rentang `01..$bulan` (ditambah `hasCurrM`), sehingga bulan pembanding yang bolong di tengah/ujung tetap menghasilkan angka `ctoc_total`/`ctoc_nonmigas`/`ctoc_migas`. | Memverifikasi jumlah bulan berbeda (*distinct months*) pada rentang `1..$bulan` bernilai tepat `$bulan` di **kedua tahun** (`$tahun` dan `$tahun - 1`), serta menyertakan `pertumbuhan.ctoc_reason`. |
| **`ExcelPreviewController::preview()`** | Simulasi `C-to-C` saat pratinjau DBF hanya memakai `$hasAnyPrevCum`, sehingga tetap menghitung angka jika hanya sebagian bulan `Y-1` tersedia. | Mewajibkan `$currCumComplete && $prevCumComplete` untuk seluruh bulan `1..$bulan`. |
| **`BrsAggregationService::lookupCumulativeValue()`** | Mengakumulasi bulan yang tersedia saja pada rentang `1..$bulan` bila ada bulan kosong di tengah/ujung untuk pengisian `growth_ctc` Tier-2. | Mengembalikan `null` seketika apabila ada bulan `1..$bulan` yang bernilai `null` pada salah satu tahun (berlaku untuk agregasi/unggah batch baru tanpa menyentuh data mart historis operasional). |
| **Dashboard Tooltip & Ekspor PDF/Excel** | Kartu Dashboard menampilkan alasan pada `#detailGrowthNilaiCtoc`, sedangkan atribut tooltip `title` serta ekspor PDF/Excel belum menampilkan ringkasan status `C-to-C`. | Kartu KPI (`#kpiCtoc`, `#kpiCtocVolume`, `#dirGrowth*`, `#detailGrowth*`) menyematkan atribut `title` alasan ketidaklengkapan; ekspor **Excel (`growth_mom` baris `A5`)** dan **PDF (`pertumbuhan_mom` subjudul)** menampilkan nilai `C-to-C` atau `'—'` beserta alasan konsisten. |
| **`DashboardGrowthAndMapSeparationTest`** | 2 skenario test (`L198` & `L267`) mengharapkan `C-to-C` tetap dihitung ketika `Y-1` kekurangan bulan ujung rentang. | Disesuaikan dengan keputusan bisnis BPS Phase 7.2 sehingga menegaskan `null` + `ctoc_reason`. |

---

## 2. File yang Diubah & Ditambahkan

1. [StatisticsCalculationService.php](file:///d:/laragon/www/sidatex/app/Services/StatisticsCalculationService.php#L320-L433) — Pengetatan kelengkapan `Y` dan `Y-1` untuk `ctoc`/`ctoc_volume` + penambahan field `ctoc_reason`.
2. [DashboardController.php](file:///d:/laragon/www/sidatex/app/Http/Controllers/DashboardController.php#L1673-L1685) & [DashboardController.php](file:///d:/laragon/www/sidatex/app/Http/Controllers/DashboardController.php#L1871-L1940) — Penegakan aturan `empty($currMissing) && empty($prevMissing)` pada `computeCumulativeCtoc()` dan alasan resmi `"Tidak dapat dihitung karena data periode pembanding belum lengkap..."`.
3. [DistributionStatisticsService.php](file:///d:/laragon/www/sidatex/app/Services/DistributionStatisticsService.php#L131-L248) — Pengecekan kelengkapan jumlah bulan `1..$bulan` pada kedua tahun di `getSummaryMetrics()` serta `pertumbuhan.ctoc_reason`.
4. [ExcelPreviewController.php](file:///d:/laragon/www/sidatex/app/Http/Controllers/ExcelPreviewController.php#L261-L280) — Kewajiban `$currCumComplete && $prevCumComplete` pada simulasi pratinjau DBF.
5. [BrsAggregationService.php](file:///d:/laragon/www/sidatex/app/Services/BrsAggregationService.php#L558-L564) & [BrsAggregationService.php](file:///d:/laragon/www/sidatex/app/Services/BrsAggregationService.php#L820-L840) — Penyelarasan `lookupCumulativeValue()` untuk batch agregasi baru tanpa mengubah mart historis yang sudah tersimpan.
6. [AnalisisController.php](file:///d:/laragon/www/sidatex/app/Http/Controllers/AnalisisController.php#L136-L147) — Menambahkan `growth_reasons.ctoc` pada respons JSON `/analisis-perdagangan/data`.
7. [dashboard.blade.php](file:///d:/laragon/www/sidatex/resources/views/dashboard.blade.php#L4085-L4114) — Menyematkan tooltip `title` pada elemen nilai/status/detail KPI pertumbuhan tanpa inline handler.
8. [DashboardExcelExportService.php](file:///d:/laragon/www/sidatex/app/Services/DashboardExcelExportService.php#L84-L103) & [DashboardPdfExportService.php](file:///d:/laragon/www/sidatex/app/Services/DashboardPdfExportService.php#L228-L240) — Sinkronisasi ringkasan dan alasan `C-to-C` ke ekspor Excel `growth_mom` (baris `A5`, tanpa menggeser header baris `6` / freeze pane `A7`) dan PDF `pertumbuhan_mom`.
9. [DashboardGrowthAndMapSeparationTest.php](file:///d:/laragon/www/sidatex/tests/Feature/DashboardGrowthAndMapSeparationTest.php#L193-L269) — Menyelaraskan 2 skenario lama dengan aturan Phase 7.2.
10. [Phase72CtoCRuleTest.php](file:///d:/laragon/www/sidatex/tests/Feature/Phase72CtoCRuleTest.php) *(baru)* — Menguji seluruh 7 kondisi aturan C-to-C yang dipersyaratkan.

---

## 3. Aturan Perhitungan yang Diterapkan

Indikator kumulatif **C-to-C** untuk bulan target `N` (`1..12`) hanya dihitung apabila:
1. Seluruh bulan `1..N` pada **tahun berjalan (`Y`)** tersedia pada seri aktif (berbasis `COUNT(*) > 0` atau baris mart terverifikasi sesuai hak akses role & status visibilitas).
2. Seluruh bulan `1..N` pada **tahun pembanding (`Y-1`)** tersedia lengkap pada kombinasi `tipe_sumber`, `jenis_transaksi`, dan filter dimensi yang sama.
3. Bulan tersedia yang bernilai transaksi riil `0,00` tetap dianggap ada (tidak memicu gap palsu); bila total kumulatif `Y-1` tepat nol, pertumbuhan mengembalikan `null` (cegah pembagian nol).
4. Jika syarat 1 atau 2 tidak terpenuhi, `ctoc`, `ctoc_volume`, dan seluruh metrik `ctoc_*` mengembalikan **`null`** dengan alasan jelas (`"Tidak dapat dihitung karena data periode pembanding belum lengkap."`), sedangkan **MoM** dan **YoY** tetap independen mengikuti ketersediaan pembanding masing-masing.

---

## 4. Hasil Seluruh Pengujian (`SQLite :memory:` & Browser QA Terisolasi)

### A. PHPUnit Suite Terarah & Lengkap (Dijalankan Setelah Edit Terakhir)
1. **Targeted Regression Suite** (`Phase72CtoCRuleTest`, `DashboardGrowthAndMapSeparationTest`, `Phase4DuplicationAndTimeSeriesGapTest`, `Phase2gStatisticsCalculationTest`, `Phase2gDistributionGrowthAuditTest`, `Phase2gBladeAlignmentTest`, `DirectPageExportTest`, `Phase2gBatchLifecycleAggregationTest`, `Phase2gBrsDecimalPrecisionTest`):
   - **Hasil:** **`46` tests passed (`938` assertions, `0` failed, `0` skipped)**.
2. **Full Suite (`php artisan test` dengan `phpunit.xml` `memory_limit=1024M`):**
   - **Hasil:** **`384` tests | `381` Passed | `0` Failed | `3` Skipped** (`@group external-bps-fixture`) | **`9.999` Assertions** (`112.990 ms`).

### B. Pemeriksaan Dashboard & Ekspor pada Browser Terisolasi (`http://127.0.0.1:8099`, Desktop `1440×900`)
- **Bukti Host:** `visited_origins: http://127.0.0.1:8099`, `blocked_origins: none`, [final_step_98.png](file:///C:/Users/M-SI/.gemini/antigravity/brain/76835688-1338-4742-b6e2-ffb6b6644504/browser_evidence/9c9a7b46-4aae-4ea6-8504-4441219022cb/final_step_98.png); **`0` console errors**, **`0` HTTP `>= 400`**.
- **Skenario 1 — `2026 Distribusi Ekspor` (`Jan–Okt 2026 vs Jan–Okt 2025` lengkap):**
  - `#kpiCtoc`: **`▲ +5,53%`** (`title="Jan–Okt 2026 vs Jan–Okt 2025"`).
  - `#detailGrowthNilaiCtoc`: `Pembanding: US$ 18.614.396.747,71 vs US$ 17.638.595.584,91`.
  - `#kpiCtocVolume`: **`▼ -5,17%`**.
- **Skenario 2 — `2025 Distribusi Impor` (`Jan–Nov 2025`, tahun pembanding `2024` belum tersedia):**
  - `#kpiCtoc`: **`—`** (`Belum tersedia`), dengan `title="Tidak dapat dihitung karena data periode pembanding belum lengkap (kosong 2024: Jan, Feb, Mar, Apr, Mei, Jun, Jul, Agu, Sep, Okt, Nov)."`
  - `#kpiCtocVolume`: **`—`** (`Belum tersedia`), `title` identik.
  - `#detailGrowthNilaiCtoc`: teks & `title` menampilkan pesan yang sama.
  - Ekspor **PDF (`pertumbuhan_mom`)** → **HTTP `200`** (`application/pdf`, `24.2 kB`) & **Excel (`growth_mom`)** → **HTTP `200`** (`.xlsx`, `7.983` bytes).

---

## 5. Konfirmasi Database Operasional (`sidatex` MySQL — Read-Only)

Pemeriksaan *read-only* setelah seluruh perubahan dan pengujian Phase 7.2 selesai (dan server uji sementara `task-5154` dimatikan) memastikan **0 perubahan** dibanding baseline pra-Phase 7.2:
- `data_batches`: `87` (`RILIS = 87`, `duplicate_batch_groups = 0`)
- `distribusi_transactions`: `37.679` (`SUM(nilai) = 44206616329.897500`, `SUM(berat) = 60620611806.562100`, cocok dengan `mts_dist_nilai = 44206616329.897500`)
- `neraca_transactions`: `45.846` (`SUM(nilai) = 44582285267.389400`, `SUM(berat) = 61430433894.115800`, cocok dengan `mts_neraca_nilai = 44582285267.389400`)
- `monthly_trade_summaries`: `82.152`, `monthly_origin_trade_summaries`: `1.399`, `brs_indicator_summaries`: `3.738`, `activity_logs`: `462`, `trash`: `0`, `0` FK orphan.

---

## 6. Temuan & Keterbatasan yang Masih Tersisa

1. **Data Mart Historis `brs_indicator_summaries` Eksisting di Operasional:** Sesuai larangan perubahan data mart operasional pada Phase 7.2, baris `brs_indicator_summaries` historis di MySQL tidak direkalkulasi; aturan `BrsAggregationService::lookupCumulativeValue()` akan berlaku otomatis pada setiap unggahan atau rekalkulasi batch baru di masa depan, sedangkan seluruh pembacaan dashboard dan ekspor (`StatisticsCalculationService`, `DashboardController`, `DistributionStatisticsService`) menghitung langsung secara real-time dengan aturan ketat baru.
2. **3 Test Eksternal Non-Repo (`@group external-bps-fixture`):** Tetap berstatus *skipped* hingga berkas `referensi_bps/2. (Olah Data BRS) Impor LN Riau.xlsx` tersedia di disk.
3. **Catatan Dokumentasi:** Dokumen paparan/manual (`SYSTEM_DOCUMENTATION.md` / `MATERI_PAPARAN_SIDATEX.md`) dapat diselaraskan pada rangkuman akhir Phase 8 bila diperlukan, dan perubahan kode masih ditahan lokal belum di-commit/push Git.
