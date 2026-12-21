<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Menyediakan spesifikasi kolom DBF terverifikasi dan generator template Excel (.xlsx) resmi
 * sesuai parser & validator aktual SIDATEX BPS Provinsi Riau.
 */
class UploadTemplateService
{
    public const TEMPLATE_FILENAMES = [
        'distribusi-ekspor' => 'template_upload_distribusi_ekspor.xlsx',
        'distribusi-impor' => 'template_upload_distribusi_impor.xlsx',
        'neraca-ekspor' => 'template_upload_neraca_brs_ekspor.xlsx',
        'neraca-impor' => 'template_upload_neraca_brs_impor.xlsx',
    ];

    public function hasTemplate(string $templateKey): bool
    {
        return array_key_exists(strtolower(trim($templateKey)), self::TEMPLATE_FILENAMES);
    }

    public function getTemplateFilename(string $templateKey): string
    {
        $key = strtolower(trim($templateKey));
        if (!isset(self::TEMPLATE_FILENAMES[$key])) {
            throw new InvalidArgumentException("Template '{$templateKey}' tidak dikenali.");
        }

        return self::TEMPLATE_FILENAMES[$key];
    }

    /**
     * Daftar metadata template Excel (.xlsx) untuk tampilan UI dan generator file.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getExcelTemplateSpecs(): array
    {
        return [
            'distribusi-ekspor' => [
                'key' => 'distribusi-ekspor',
                'title' => 'Template Excel Distribusi Ekspor',
                'endpoint_label' => 'Unggah di halaman ini (/upload-data)',
                'is_primary_upload_page' => true,
                'modul' => 'Distribusi',
                'jenis' => 'Ekspor (FOB)',
                'sheet_name' => 'Ekspor',
                'filename' => self::TEMPLATE_FILENAMES['distribusi-ekspor'],
                'summary' => 'Sheet wajib bernama Ekspor dengan 11 kolom sesuai ExcelDistribusiWorkbookService. PROVORIG 4 digit wajib diisi untuk setiap baris.',
                'required_columns' => ['TAHUN', 'BULAN', 'KODE HS', 'KODE_NGR', 'PROVORIG', 'NETTO (KG)', 'FOB (US$)'],
                'optional_or_recommended_columns' => ['NGRTUJUAN', 'PEL_MUAT', 'PELABUHAN', 'PROVPOD'],
            ],
            'distribusi-impor' => [
                'key' => 'distribusi-impor',
                'title' => 'Template Excel Distribusi Impor',
                'endpoint_label' => 'Unggah di halaman ini (/upload-data)',
                'is_primary_upload_page' => true,
                'modul' => 'Distribusi',
                'jenis' => 'Impor (CIF)',
                'sheet_name' => 'Impor',
                'filename' => self::TEMPLATE_FILENAMES['distribusi-impor'],
                'summary' => 'Sheet wajib bernama Impor sesuai ExcelDistribusiWorkbookService. Kolom PROVORIG boleh kosong untuk Impor (jika diisi wajib kode BPS 4 digit terverifikasi).',
                'required_columns' => ['TAHUN', 'BULAN', 'KODE HS', 'KODE_NGR', 'NETTO (KG)', 'CIF (US$)'],
                'optional_or_recommended_columns' => ['NEG_ASAL', 'PEL_BONG', 'PELABUHAN', 'PROVPOD', 'PROVORIG'],
            ],
            'neraca-ekspor' => [
                'key' => 'neraca-ekspor',
                'title' => 'Template Excel Neraca BRS Ekspor',
                'endpoint_label' => 'Khusus halaman /neraca/upload (Pratinjau BRS)',
                'is_primary_upload_page' => false,
                'modul' => 'Neraca (BRS)',
                'jenis' => 'Ekspor (FOB)',
                'sheet_name' => 'RawDataEkspor',
                'filename' => self::TEMPLATE_FILENAMES['neraca-ekspor'],
                'summary' => 'Format workbook BRS resmi NeracaUploadService: sheet RawDataEkspor dengan 8 kolom wajib termasuk PROPASAL.',
                'required_columns' => NeracaUploadService::REQUIRED_HEADERS['ekspor']['headers'],
                'optional_or_recommended_columns' => [],
            ],
            'neraca-impor' => [
                'key' => 'neraca-impor',
                'title' => 'Template Excel Neraca BRS Impor',
                'endpoint_label' => 'Khusus halaman /neraca/upload (Pratinjau BRS)',
                'is_primary_upload_page' => false,
                'modul' => 'Neraca (BRS)',
                'jenis' => 'Impor (CIF)',
                'sheet_name' => 'RawDataImpor',
                'filename' => self::TEMPLATE_FILENAMES['neraca-impor'],
                'summary' => 'Format workbook BRS resmi NeracaUploadService: sheet RawDataImpor dengan 7 kolom wajib.',
                'required_columns' => NeracaUploadService::REQUIRED_HEADERS['impor']['headers'],
                'optional_or_recommended_columns' => [],
            ],
        ];
    }

    /**
     * Struktur lengkap 4 skema DBF aktual hasil verifikasi parser & arsip resmi referensi_bps.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getDbfColumnGuides(): array
    {
        return [
            'distribusi_ekspor' => [
                'key' => 'distribusi_ekspor',
                'title' => 'Ekspor Distribusi (POD-based)',
                'parser' => 'ExportDistributionDbfParser',
                'target_table' => 'distribusi_transactions',
                'filename_pattern' => '14_Atap_ekspor_YYMM_POD_based.dbf',
                'column_count' => 13,
                'notes' => [
                    'Mencatat arus fisik keluar melalui pintu pelabuhan muat di Provinsi Riau (PROVPOD = 14).',
                    'Periode transaksi dibaca dari kolom YEAR (4 digit) dan MTH (2 digit); atau pola YYMM pada nama berkas jika kosong.',
                    'UN/LOCODE pelabuhan pada PEL_MUAT (mis. IDPKU, IDDUM, IDPAI) wajib cocok dengan Master Pelabuhan.',
                ],
                'columns' => [
                    ['name' => 'YEAR', 'type' => 'C(4)', 'required' => true, 'example' => '2026', 'desc' => 'Tahun transaksi 4 digit (YYYY).'],
                    ['name' => 'MTH', 'type' => 'C(2)/C(4)', 'required' => true, 'example' => '01', 'desc' => 'Bulan transaksi (01–12).'],
                    ['name' => 'KODE_HS', 'type' => 'C(8)', 'required' => true, 'example' => '03019949', 'desc' => 'Kode HS 8 digit (leading zero dipertahankan).'],
                    ['name' => 'HS2', 'type' => 'C(2)', 'required' => false, 'example' => '03', 'desc' => 'Bab HS 2 digit (referensi).'],
                    ['name' => 'PEL_MUAT', 'type' => 'C(5)', 'required' => true, 'example' => 'IDPKU', 'desc' => 'UN/LOCODE pelabuhan muat resmi (5 karakter).'],
                    ['name' => 'PROVPOD', 'type' => 'C(2)', 'required' => true, 'example' => '14', 'desc' => 'Kode provinsi pelabuhan muat (wajib 14 untuk Riau).'],
                    ['name' => 'PROVORIG', 'type' => 'C(4)/C(5)', 'required' => true, 'example' => '1471', 'desc' => 'Kode wilayah asal komoditas 4 digit (kab/kota 14xx, 1400, atau wilayah BPS nasional).'],
                    ['name' => 'NGRTUJUAN', 'type' => 'C(2)', 'required' => true, 'example' => 'MY', 'desc' => 'Kode ISO-2 negara tujuan.'],
                    ['name' => 'NEGARA', 'type' => 'C(3)', 'required' => false, 'example' => '124', 'desc' => 'Kode negara 3 digit BPS (utama dalam pencocokan Master Negara).'],
                    ['name' => 'PELABUHAN', 'type' => 'C(5)', 'required' => false, 'example' => '14261', 'desc' => 'Kode pelabuhan 5 digit BPS.'],
                    ['name' => 'NETTO', 'type' => 'N(20.6)', 'required' => true, 'example' => '600.000000', 'desc' => 'Berat bersih komoditas dalam kilogram (kg), >= 0.'],
                    ['name' => 'FOB', 'type' => 'N(20.6)', 'required' => true, 'example' => '1743.4500', 'desc' => 'Nilai ekspor FOB dalam US$, >= 0.'],
                    ['name' => 'KETERANGAN', 'type' => 'C(8)/C(10)', 'required' => false, 'example' => 'NonMigas', 'desc' => 'Keterangan sumber DBF (klasifikasi Migas sistem membaca master_hs.oilgrp_code).'],
                ],
            ],
            'distribusi_impor' => [
                'key' => 'distribusi_impor',
                'title' => 'Impor Distribusi (KD_PROV)',
                'parser' => 'ImportDistributionDbfParser',
                'target_table' => 'distribusi_transactions',
                'filename_pattern' => '14_impor_atap_kdprov_MMYY.dbf',
                'column_count' => 13,
                'notes' => [
                    'Mencatat impor yang masuk melalui pintu pelabuhan bongkar di Provinsi Riau (KD_PROV = 14).',
                    'Kolom berat dan nilai bersifat dinamis mengikuti periode: B[MMYY] (kg Netto) dan N[MMYY] (US$ CIF), misal B0926 & N0926.',
                    'Jika arsip historis memakai nama kolom template B1026/N1026, periode transaksi dideteksi dari pola MMYY pada nama berkas (mis. _0125.dbf).',
                ],
                'columns' => [
                    ['name' => 'TIPE', 'type' => 'C(1)', 'required' => false, 'example' => 'I', 'desc' => 'Kode tipe arsip impor BPS (I / M).'],
                    ['name' => 'JENIS', 'type' => 'C(5)', 'required' => false, 'example' => 'NM', 'desc' => 'Kode jenis DBF sumber (M / NM).'],
                    ['name' => 'HS', 'type' => 'C(12)', 'required' => true, 'example' => '89019014', 'desc' => 'Kode HS 8 digit (dipad 8 digit oleh parser).'],
                    ['name' => 'K_NEGARA', 'type' => 'C(8)', 'required' => true, 'example' => '116', 'desc' => 'Kode negara asal 3 digit BPS.'],
                    ['name' => 'NEG_ASAL', 'type' => 'C(2)', 'required' => false, 'example' => 'CN', 'desc' => 'Kode ISO-2 negara asal.'],
                    ['name' => 'NM_NEGARA', 'type' => 'C(30)', 'required' => false, 'example' => 'CHINA', 'desc' => 'Nama negara asal deskriptif.'],
                    ['name' => 'K_PELB', 'type' => 'C(6)', 'required' => true, 'example' => '14225', 'desc' => 'Kode pelabuhan bongkar BPS (5 digit).'],
                    ['name' => 'PEL_BONG', 'type' => 'C(5)', 'required' => false, 'example' => 'IDDUM', 'desc' => 'UN/LOCODE pelabuhan bongkar (prioritas utama pencocokan pelabuhan).'],
                    ['name' => 'NM_PELABUH', 'type' => 'C(50)', 'required' => false, 'example' => 'DUMAI', 'desc' => 'Nama pelabuhan bongkar.'],
                    ['name' => 'KD_PROV', 'type' => 'C(7)', 'required' => true, 'example' => '14', 'desc' => 'Kode provinsi tujuan pelabuhan bongkar (wajib 14 untuk Riau).'],
                    ['name' => 'NM_PROP', 'type' => 'C(30)', 'required' => false, 'example' => 'Riau', 'desc' => 'Nama provinsi.'],
                    ['name' => 'B[MMYY]', 'type' => 'N(20.4)', 'required' => true, 'example' => 'B1026: 54820.0000', 'desc' => 'Kolom dinamis berat bersih (Netto kg) untuk bulan MM dan tahun YY.'],
                    ['name' => 'N[MMYY]', 'type' => 'N(20.4)', 'required' => true, 'example' => 'N1026: 187696.5451', 'desc' => 'Kolom dinamis nilai impor (CIF US$) untuk bulan MM dan tahun YY.'],
                ],
            ],
            'neraca_ekspor' => [
                'key' => 'neraca_ekspor',
                'title' => 'Ekspor Neraca (PROVORIG-based)',
                'parser' => 'ExportNeracaDbfParser',
                'target_table' => 'neraca_transactions',
                'filename_pattern' => '14_Atap_ekspor_YYMM_PROVORIG_based.dbf',
                'column_count' => 13,
                'notes' => [
                    'Mencatat ekspor barang yang diproduksi/berasal dari Provinsi Riau (PROVORIG berawalan 14xx), meskipun PEL_MUAT berada di luar Riau (mis. IDCGK).',
                    'Mendukung 2 varian kolom provinsi resmi BPS: v1 memakai PROVPOD, v2 memakai PROVORIG2 (salah satu wajib ada).',
                    'HS yang belum ada di master HS8 tetap disimpan dengan mapping_status = unmapped untuk akurasi total agregat Neraca BRS.',
                ],
                'columns' => [
                    ['name' => 'YEAR', 'type' => 'C(4)', 'required' => true, 'example' => '2026', 'desc' => 'Tahun transaksi 4 digit (YYYY).'],
                    ['name' => 'MTH', 'type' => 'C(2)/C(4)', 'required' => true, 'example' => '07', 'desc' => 'Bulan transaksi (01–12).'],
                    ['name' => 'KODE_HS', 'type' => 'C(8)', 'required' => true, 'example' => '03011195', 'desc' => 'Kode HS 8 digit (disimpan juga di hs_code_raw).'],
                    ['name' => 'HS2', 'type' => 'C(2)', 'required' => false, 'example' => '03', 'desc' => 'Bab HS 2 digit.'],
                    ['name' => 'PEL_MUAT', 'type' => 'C(5)', 'required' => true, 'example' => 'IDCGK', 'desc' => 'UN/LOCODE pelabuhan muat nasional (boleh di luar Riau).'],
                    ['name' => 'PROVORIG2 / PROVPOD', 'type' => 'C(2)', 'required' => true, 'example' => '14', 'desc' => 'Salah satu wajib ada. Kode provinsi asal/muat (arsip 2025 dapat berisi 2 digit kode pelabuhan muat jika PROVORIG berawalan 14).'],
                    ['name' => 'PROVORIG', 'type' => 'C(4)', 'required' => true, 'example' => '1471', 'desc' => 'Wajib kode kab/kota produsen Provinsi Riau 4 digit (14xx) yang terdaftar di Master Wilayah.'],
                    ['name' => 'NGRTUJUAN', 'type' => 'C(2)', 'required' => true, 'example' => 'CN', 'desc' => 'Kode ISO-2 negara tujuan.'],
                    ['name' => 'NEGARA', 'type' => 'C(3)', 'required' => false, 'example' => '116', 'desc' => 'Kode negara 3 digit BPS.'],
                    ['name' => 'PELABUHAN', 'type' => 'C(5)', 'required' => false, 'example' => '31434', 'desc' => 'Kode pelabuhan 5 digit BPS (mis. 31434 Soekarno-Hatta).'],
                    ['name' => 'NETTO', 'type' => 'N(20.6)', 'required' => true, 'example' => '520.000000', 'desc' => 'Berat bersih dalam kg, >= 0.'],
                    ['name' => 'FOB', 'type' => 'N(20.6)', 'required' => true, 'example' => '87556.480000', 'desc' => 'Nilai ekspor FOB dalam US$, >= 0.'],
                    ['name' => 'KETERANGAN', 'type' => 'C(8)/C(10)', 'required' => false, 'example' => 'NonMigas', 'desc' => 'Keterangan sumber DBF.'],
                ],
            ],
            'neraca_impor' => [
                'key' => 'neraca_impor',
                'title' => 'Impor Neraca (KPPBC)',
                'parser' => 'ImportNeracaDbfParser',
                'target_table' => 'neraca_transactions',
                'filename_pattern' => '14_impor_atap_kppbc_MMYY.dbf',
                'column_count' => 15,
                'notes' => [
                    'Mencatat impor berdasarkan pengawasan kantor pabean Bea Cukai Riau (PROV_KPPBC = 14) dengan 15 kolom khusus.',
                    'Tidak menggunakan dimensi kabupaten/kota konsumen (kabkota_id = NULL); dimensi kepabeanan disimpan pada kode_kppbc & nama_kppbc.',
                    'Kolom volume/nilai bersifat dinamis: B[MMYY] dan N[MMYY] (atau fallback periode MMYY dari nama berkas).',
                ],
                'columns' => [
                    ['name' => 'TIPE', 'type' => 'C(1)', 'required' => false, 'example' => 'I', 'desc' => 'Kode tipe arsip impor BPS (I / M).'],
                    ['name' => 'JENIS', 'type' => 'C(5)', 'required' => false, 'example' => 'NM', 'desc' => 'Kode jenis DBF sumber (NM / BHM / M).'],
                    ['name' => 'HS', 'type' => 'C(12)', 'required' => true, 'example' => '89019014', 'desc' => 'Kode HS 8 digit (disimpan juga di hs_code_raw).'],
                    ['name' => 'K_NEGARA', 'type' => 'C(8)', 'required' => true, 'example' => '116', 'desc' => 'Kode negara asal 3 digit BPS.'],
                    ['name' => 'NEG_ASAL', 'type' => 'C(2)', 'required' => false, 'example' => 'CN', 'desc' => 'Kode ISO-2 negara asal.'],
                    ['name' => 'NM_NEGARA', 'type' => 'C(30)', 'required' => false, 'example' => 'CHINA', 'desc' => 'Nama negara asal.'],
                    ['name' => 'K_PELB', 'type' => 'C(6)', 'required' => true, 'example' => '14242', 'desc' => 'Kode pelabuhan bongkar BPS (dapat luar Riau, mis. 12144 Belawan).'],
                    ['name' => 'PEL_BONG', 'type' => 'C(5)', 'required' => true, 'example' => 'IDTEM', 'desc' => 'UN/LOCODE pelabuhan bongkar (mis. IDTEM, IDBLW).'],
                    ['name' => 'NM_PELABUH', 'type' => 'C(50)', 'required' => false, 'example' => 'TEMBILAHAN', 'desc' => 'Nama pelabuhan bongkar.'],
                    ['name' => 'KPPBC', 'type' => 'C(6)', 'required' => true, 'example' => '021500', 'desc' => 'Kode kantor pengawasan Bea Cukai (6 digit).'],
                    ['name' => 'NAMA_KPPBC', 'type' => 'C(30)', 'required' => true, 'example' => 'KPPBC TEMBILAHAN', 'desc' => 'Nama kantor pabean Bea Cukai.'],
                    ['name' => 'PROV_KPPBC', 'type' => 'C(2)', 'required' => true, 'example' => '14', 'desc' => 'Kode provinsi kantor Bea Cukai (14 untuk Riau).'],
                    ['name' => 'NM_PROV_BC', 'type' => 'C(30)', 'required' => false, 'example' => 'RIAU', 'desc' => 'Nama provinsi kantor Bea Cukai.'],
                    ['name' => 'B[MMYY]', 'type' => 'N(20.4)', 'required' => true, 'example' => 'B0226: 1698000.0000', 'desc' => 'Kolom dinamis berat bersih (kg Netto).'],
                    ['name' => 'N[MMYY]', 'type' => 'N(20.4)', 'required' => true, 'example' => 'N0226: 14500000.0000', 'desc' => 'Kolom dinamis nilai impor (CIF US$).'],
                ],
            ],
        ];
    }

    /**
     * Menghasilkan file Excel (.xlsx) template terverifikasi ke $destinationPath.
     */
    public function generateExcelTemplate(string $templateKey, string $destinationPath): void
    {
        $key = strtolower(trim($templateKey));
        if (!$this->hasTemplate($key)) {
            throw new InvalidArgumentException("Template '{$templateKey}' tidak didukung.");
        }

        $samples = $this->resolveVerifiedMasterSamples();

        $wb = new Spreadsheet();
        $dataSheet = $wb->getActiveSheet();

        if ($key === 'distribusi-ekspor') {
            [$headers, $rows, $guideRows] = $this->buildDistribusiEksporPayload($samples);
            $sheetName = 'Ekspor';
            $guideTitle = 'PANDUAN PENGISIAN TEMPLATE EXCEL DISTRIBUSI EKSPOR (/upload-data)';
        } elseif ($key === 'distribusi-impor') {
            [$headers, $rows, $guideRows] = $this->buildDistribusiImporPayload($samples);
            $sheetName = 'Impor';
            $guideTitle = 'PANDUAN PENGISIAN TEMPLATE EXCEL DISTRIBUSI IMPOR (/upload-data)';
        } elseif ($key === 'neraca-ekspor') {
            [$headers, $rows, $guideRows] = $this->buildNeracaEksporPayload($samples);
            $sheetName = 'RawDataEkspor';
            $guideTitle = 'PANDUAN PENGISIAN TEMPLATE EXCEL NERACA BRS EKSPOR (/neraca/upload)';
        } else {
            [$headers, $rows, $guideRows] = $this->buildNeracaImporPayload($samples);
            $sheetName = 'RawDataImpor';
            $guideTitle = 'PANDUAN PENGISIAN TEMPLATE EXCEL NERACA BRS IMPOR (/neraca/upload)';
        }

        $dataSheet->setTitle($sheetName);
        $this->writeDataWorksheet($dataSheet, $headers, $rows);

        $guideSheet = $wb->createSheet();
        $guideSheet->setTitle('Panduan_Pengisian');
        $this->writeGuideWorksheet($guideSheet, $guideTitle, $guideRows);

        $wb->setActiveSheetIndex(0);

        $writer = new Xlsx($wb);
        $writer->save($destinationPath);
        $wb->disconnectWorksheets();
    }

    /**
     * Mengambil contoh kode resmi yang benar-benar ada di database aktif (MySQL maupun SQLite uji)
     * sehingga template langsung valid terhadap Master HS, Negara, Pelabuhan, dan Wilayah.
     *
     * @return array<string, mixed>
     */
    private function resolveVerifiedMasterSamples(): array
    {
        $hsQuery = DB::table('master_hs')
            ->select('hs_code', 'hs2_desc')
            ->whereRaw('LENGTH(TRIM(hs_code)) = 8');
        if (Schema::hasColumn('master_hs', 'is_placeholder')) {
            $hsQuery->where('is_placeholder', false);
        }
        $hsRows = $hsQuery->orderBy('hs_id')->limit(2)->get();
        $hs1 = $hsRows->get(0)->hs_code ?? '03019949';
        $hs2 = $hsRows->get(1)->hs_code ?? $hs1;

        $negaraSelect = Schema::hasColumn('master_negara', 'kode_2')
            ? ['kode_negara', 'kode_2', 'nama_negara']
            : ['kode_negara', 'nama_negara'];
        $negaraPref = DB::table('master_negara')
            ->select($negaraSelect)
            ->whereIn('kode_negara', ['124', '116', '311'])
            ->orderBy('negara_id')
            ->limit(2)
            ->get();
        if ($negaraPref->isEmpty()) {
            $negaraPref = DB::table('master_negara')->select($negaraSelect)->orderBy('negara_id')->limit(2)->get();
        }
        $neg1 = $negaraPref->get(0);
        $neg2 = $negaraPref->get(1) ?? $neg1;

        $portSelect = ['kode_pelabuhan', 'nama_pelabuhan', 'kode_provinsi'];
        if (Schema::hasColumn('master_pelabuhan', 'un_locode')) {
            $portSelect[] = 'un_locode';
        }
        $portsQuery = DB::table('master_pelabuhan')->select($portSelect)->where('kode_provinsi', '14');
        if (Schema::hasColumn('master_pelabuhan', 'un_locode')) {
            $portsQuery->orderByRaw('CASE WHEN un_locode IS NOT NULL THEN 0 ELSE 1 END');
        }
        $portRows = $portsQuery->orderBy('pelabuhan_id')->limit(2)->get();
        if ($portRows->isEmpty()) {
            $portRows = DB::table('master_pelabuhan')->select($portSelect)->orderBy('pelabuhan_id')->limit(2)->get();
        }
        $p1 = $portRows->get(0);
        $p2 = $portRows->get(1) ?? $p1;

        $kabRows = DB::table('master_kabkota')
            ->select('kode_kabkota', 'nama_kabkota')
            ->where('kode_kabkota', 'like', '14%')
            ->orderBy('kabkota_id')
            ->limit(2)
            ->get();
        $kab1 = $kabRows->get(0)->kode_kabkota ?? '1471';
        $kab2 = $kabRows->get(1)->kode_kabkota ?? $kab1;

        return [
            'hs1' => (string) $hs1,
            'hs2' => (string) $hs2,
            'neg1_kode' => (string) ($neg1->kode_negara ?? '124'),
            'neg1_iso2' => (string) ($neg1->kode_2 ?? ''),
            'neg1_nama' => (string) ($neg1->nama_negara ?? 'Malaysia'),
            'neg2_kode' => (string) ($neg2->kode_negara ?? '116'),
            'neg2_iso2' => (string) ($neg2->kode_2 ?? ''),
            'neg2_nama' => (string) ($neg2->nama_negara ?? 'China'),
            'port1_bps' => (string) ($p1->kode_pelabuhan ?? '14261'),
            'port1_locode' => (string) ($p1->un_locode ?? ''),
            'port2_bps' => (string) ($p2->kode_pelabuhan ?? '14225'),
            'port2_locode' => (string) ($p2->un_locode ?? ''),
            'kab1' => (string) $kab1,
            'kab2' => (string) $kab2,
        ];
    }

    /**
     * @param array<string, mixed> $samples
     * @return array{0: array<int, string>, 1: array<int, array<int, array{val:mixed, type:string}>>, 2: array<int, array<int, string>>}
     */
    private function buildDistribusiEksporPayload(array $samples): array
    {
        $headers = ['TAHUN', 'BULAN', 'KODE HS', 'KODE_NGR', 'NGRTUJUAN', 'PEL_MUAT', 'PELABUHAN', 'PROVPOD', 'PROVORIG', 'NETTO (KG)', 'FOB (US$)'];
        $rows = [
            [
                ['val' => '2026', 'type' => 'str'],
                ['val' => '11', 'type' => 'str'],
                ['val' => $samples['hs1'], 'type' => 'str'],
                ['val' => $samples['neg1_kode'], 'type' => 'str'],
                ['val' => $samples['neg1_iso2'], 'type' => 'str'],
                ['val' => $samples['port1_locode'], 'type' => 'str'],
                ['val' => $samples['port1_bps'], 'type' => 'str'],
                ['val' => '14', 'type' => 'str'],
                ['val' => $samples['kab1'], 'type' => 'str'],
                ['val' => 12500.5, 'type' => 'num'],
                ['val' => 24500.75, 'type' => 'num'],
            ],
            [
                ['val' => '2026', 'type' => 'str'],
                ['val' => '11', 'type' => 'str'],
                ['val' => $samples['hs2'], 'type' => 'str'],
                ['val' => $samples['neg2_kode'], 'type' => 'str'],
                ['val' => $samples['neg2_iso2'], 'type' => 'str'],
                ['val' => $samples['port2_locode'], 'type' => 'str'],
                ['val' => $samples['port2_bps'], 'type' => 'str'],
                ['val' => '14', 'type' => 'str'],
                ['val' => $samples['kab2'], 'type' => 'str'],
                ['val' => 8400.0, 'type' => 'num'],
                ['val' => 15200.0, 'type' => 'num'],
            ],
        ];

        $guide = [
            ['Kolom', 'Status', 'Format / Tipe', 'Aturan Validasi & Keterangan', 'Contoh'],
            ['TAHUN', 'Wajib', 'Angka 4 digit (YYYY)', 'Rentang tahun transaksi valid 2000–2100. Tidak boleh kosong.', '2026'],
            ['BULAN', 'Wajib', 'Angka 01–12 / Nama Bulan', 'Dapat diisi 01..12 atau nama bulan Indonesia/Inggris. Jangan duplikat kolom dengan MTH.', '11'],
            ['KODE HS', 'Wajib', 'Teks 8 digit (leading zero)', 'Wajib cocok dengan Master HS8 resmi (bukan placeholder). Simpan sebagai Text agar nol depan tidak hilang.', $samples['hs1']],
            ['KODE_NGR', 'Wajib', 'Teks 3 digit BPS', 'Kode negara BPS resmi pada Master Negara.', $samples['neg1_kode']],
            ['NGRTUJUAN', 'Opsional / Pendukung', 'Teks 2 huruf ISO2', 'Kode ISO-2 negara tujuan (opsional jika KODE_NGR sudah terisi).', $samples['neg1_iso2'] ?: 'MY'],
            ['PEL_MUAT', 'Direkomendasikan', 'UN/LOCODE 5 huruf', 'Jika pelabuhan diisi, wajib terverifikasi di Master Pelabuhan (tidak boleh membuat master baru).', $samples['port1_locode'] ?: 'IDPKU'],
            ['PELABUHAN', 'Direkomendasikan', 'Kode BPS 3 atau 5 digit', 'Mendukung kode BPS 5 digit (14261) atau 3 digit (261) bila PROVPOD tersedia.', $samples['port1_bps']],
            ['PROVPOD', 'Direkomendasikan', 'Kode Provinsi 2 digit', 'Kode provinsi pelabuhan muat Riau (14).', '14'],
            ['PROVORIG', 'Wajib (Ekspor)', 'Kode Wilayah BPS 4 digit', 'Kode kab/kota asal 4 digit (14xx Riau, 1400 agregat Riau, atau kode kab/kota nasional terverifikasi).', $samples['kab1']],
            ['NETTO (KG)', 'Wajib', 'Numerik desimal >= 0', 'Berat bersih dalam kilogram.', '12500.5'],
            ['FOB (US$)', 'Wajib', 'Numerik desimal >= 0', 'Nilai ekspor FOB dalam US$.', '24500.75'],
        ];

        return [$headers, $rows, $guide];
    }

    /**
     * @param array<string, mixed> $samples
     * @return array{0: array<int, string>, 1: array<int, array<int, array{val:mixed, type:string}>>, 2: array<int, array<int, string>>}
     */
    private function buildDistribusiImporPayload(array $samples): array
    {
        $headers = ['TAHUN', 'BULAN', 'KODE HS', 'KODE_NGR', 'NEG_ASAL', 'PEL_BONG', 'PELABUHAN', 'PROVPOD', 'PROVORIG', 'NETTO (KG)', 'CIF (US$)'];
        $rows = [
            [
                ['val' => '2026', 'type' => 'str'],
                ['val' => '11', 'type' => 'str'],
                ['val' => $samples['hs1'], 'type' => 'str'],
                ['val' => $samples['neg1_kode'], 'type' => 'str'],
                ['val' => $samples['neg1_iso2'], 'type' => 'str'],
                ['val' => $samples['port1_locode'], 'type' => 'str'],
                ['val' => $samples['port1_bps'], 'type' => 'str'],
                ['val' => '14', 'type' => 'str'],
                ['val' => '', 'type' => 'str'],
                ['val' => 9800.25, 'type' => 'num'],
                ['val' => 31400.5, 'type' => 'num'],
            ],
            [
                ['val' => '2026', 'type' => 'str'],
                ['val' => '11', 'type' => 'str'],
                ['val' => $samples['hs2'], 'type' => 'str'],
                ['val' => $samples['neg2_kode'], 'type' => 'str'],
                ['val' => $samples['neg2_iso2'], 'type' => 'str'],
                ['val' => $samples['port2_locode'], 'type' => 'str'],
                ['val' => $samples['port2_bps'], 'type' => 'str'],
                ['val' => '14', 'type' => 'str'],
                ['val' => $samples['kab1'], 'type' => 'str'],
                ['val' => 4500.0, 'type' => 'num'],
                ['val' => 11850.0, 'type' => 'num'],
            ],
        ];

        $guide = [
            ['Kolom', 'Status', 'Format / Tipe', 'Aturan Validasi & Keterangan', 'Contoh'],
            ['TAHUN', 'Wajib', 'Angka 4 digit (YYYY)', 'Rentang tahun transaksi valid 2000–2100.', '2026'],
            ['BULAN', 'Wajib', 'Angka 01–12 / Nama Bulan', 'Periode bulan transaksi. Jangan duplikat header lintas-alias seperti BULAN + MTH.', '11'],
            ['KODE HS', 'Wajib', 'Teks 8 digit (leading zero)', 'Wajib cocok dengan Master HS8 resmi (is_placeholder = false).', $samples['hs1']],
            ['KODE_NGR', 'Wajib', 'Teks 3 digit BPS', 'Kode negara asal pada Master Negara.', $samples['neg1_kode']],
            ['NEG_ASAL', 'Opsional / Pendukung', 'Teks 2 huruf ISO2', 'Kode ISO-2 negara asal.', $samples['neg1_iso2'] ?: 'MY'],
            ['PEL_BONG', 'Direkomendasikan', 'UN/LOCODE 5 huruf', 'Jika pelabuhan diisi, wajib cocok di Master Pelabuhan.', $samples['port1_locode'] ?: 'IDPKU'],
            ['PELABUHAN', 'Direkomendasikan', 'Kode BPS 3 atau 5 digit', 'Mendukung kode BPS 5 digit atau 3 digit + PROVPOD.', $samples['port1_bps']],
            ['PROVPOD', 'Direkomendasikan', 'Kode Provinsi 2 digit', 'Kode provinsi pelabuhan bongkar Riau (14).', '14'],
            ['PROVORIG', 'Opsional (Impor)', 'Kode Wilayah BPS 4 digit atau Kosong', 'Untuk Impor Distribusi boleh dikosongkan; bila diisi wajib kode wilayah 4 digit terverifikasi.', $samples['kab1']],
            ['NETTO (KG)', 'Wajib', 'Numerik desimal >= 0', 'Berat bersih barang impor dalam kg.', '9800.25'],
            ['CIF (US$)', 'Wajib', 'Numerik desimal >= 0', 'Nilai impor CIF dalam US$.', '31400.5'],
        ];

        return [$headers, $rows, $guide];
    }

    /**
     * @param array<string, mixed> $samples
     * @return array{0: array<int, string>, 1: array<int, array<int, array{val:mixed, type:string}>>, 2: array<int, array<int, string>>}
     */
    private function buildNeracaEksporPayload(array $samples): array
    {
        $headers = NeracaUploadService::REQUIRED_HEADERS['ekspor']['headers'];
        $rows = [
            [
                ['val' => '11', 'type' => 'str'],
                ['val' => '2026', 'type' => 'str'],
                ['val' => '14 Riau', 'type' => 'str'],
                ['val' => $samples['hs1'], 'type' => 'str'],
                ['val' => $samples['neg1_kode'] . ' - ' . $samples['neg1_nama'], 'type' => 'str'],
                ['val' => 12500.0, 'type' => 'num'],
                ['val' => 24500.0, 'type' => 'num'],
                ['val' => $samples['kab1'] . ' Kota Pekanbaru', 'type' => 'str'],
            ],
        ];

        $guide = [
            ['Kolom', 'Status', 'Format / Tipe', 'Aturan Validasi & Keterangan (/neraca/upload)', 'Contoh'],
            ['SHEET', 'Wajib', 'Nama Worksheet', 'Worksheet wajib bernama persis: RawDataEkspor.', 'RawDataEkspor'],
            ['BULAN', 'Wajib', 'Angka 1–12 / Nama Bulan', 'Periode bulan transaksi.', '11'],
            ['TAHUN', 'Wajib', 'Angka 4 digit (YYYY)', 'Periode tahun transaksi.', '2026'],
            ['PROPINSI', 'Wajib', 'Teks / Kode Provinsi', 'Awalan kode provinsi (14 untuk Riau).', '14 Riau'],
            ['HS', 'Wajib', 'Kode HS 8 digit', 'Mendukung format kode 8 digit atau kode+deskripsi.', $samples['hs1']],
            ['NEGARA', 'Wajib', 'Kode / Nama Negara', 'Kode 3 digit BPS di awal atau nama negara mitra.', $samples['neg1_kode'] . ' - ' . $samples['neg1_nama']],
            ['BERAT', 'Wajib', 'Numerik >= 0', 'Berat bersih Netto (kg).', '12500'],
            ['NILAI', 'Wajib', 'Numerik >= 0', 'Nilai ekspor FOB (US$).', '24500'],
            ['PROPASAL', 'Wajib (Ekspor BRS)', 'Kode Wilayah 4 digit', 'Kode kabupaten/kota asal komoditas (4 digit di awal).', $samples['kab1']],
        ];

        return [$headers, $rows, $guide];
    }

    /**
     * @param array<string, mixed> $samples
     * @return array{0: array<int, string>, 1: array<int, array<int, array{val:mixed, type:string}>>, 2: array<int, array<int, string>>}
     */
    private function buildNeracaImporPayload(array $samples): array
    {
        $headers = NeracaUploadService::REQUIRED_HEADERS['impor']['headers'];
        $rows = [
            [
                ['val' => '11', 'type' => 'str'],
                ['val' => '2026', 'type' => 'str'],
                ['val' => '14 Riau', 'type' => 'str'],
                ['val' => $samples['hs1'], 'type' => 'str'],
                ['val' => $samples['neg1_kode'] . ' - ' . $samples['neg1_nama'], 'type' => 'str'],
                ['val' => 9800.0, 'type' => 'num'],
                ['val' => 31400.0, 'type' => 'num'],
            ],
        ];

        $guide = [
            ['Kolom', 'Status', 'Format / Tipe', 'Aturan Validasi & Keterangan (/neraca/upload)', 'Contoh'],
            ['SHEET', 'Wajib', 'Nama Worksheet', 'Worksheet wajib bernama persis: RawDataImpor.', 'RawDataImpor'],
            ['BULAN', 'Wajib', 'Angka 1–12 / Nama Bulan', 'Periode bulan transaksi.', '11'],
            ['TAHUN', 'Wajib', 'Angka 4 digit (YYYY)', 'Periode tahun transaksi.', '2026'],
            ['PROPINSI', 'Wajib', 'Teks / Kode Provinsi', 'Awalan kode provinsi (14 untuk Riau).', '14 Riau'],
            ['HS', 'Wajib', 'Kode HS 8 digit', 'Kode HS 8 digit transaksi impor.', $samples['hs1']],
            ['NEGARA', 'Wajib', 'Kode / Nama Negara', 'Kode 3 digit BPS di awal atau nama negara asal.', $samples['neg1_kode'] . ' - ' . $samples['neg1_nama']],
            ['BERAT', 'Wajib', 'Numerik >= 0', 'Berat bersih Netto (kg).', '9800'],
            ['NILAI', 'Wajib', 'Numerik >= 0', 'Nilai impor CIF (US$).', '31400'],
        ];

        return [$headers, $rows, $guide];
    }

    /**
     * @param array<int, string> $headers
     * @param array<int, array<int, array{val:mixed, type:string}>> $rows
     */
    private function writeDataWorksheet($sheet, array $headers, array $rows): void
    {
        foreach ($headers as $colIdx => $colName) {
            $colLetter = Coordinate::stringFromColumnIndex($colIdx + 1);
            $sheet->setCellValueExplicit("{$colLetter}1", $colName, DataType::TYPE_STRING);
        }

        $lastCol = Coordinate::stringFromColumnIndex(count($headers));
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F1E3D']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);
        $sheet->freezePane('A2');

        $rowNum = 2;
        foreach ($rows as $rowCells) {
            foreach ($rowCells as $colIdx => $cellSpec) {
                $colLetter = Coordinate::stringFromColumnIndex($colIdx + 1);
                $coord = "{$colLetter}{$rowNum}";
                if ($cellSpec['type'] === 'num') {
                    $sheet->setCellValueExplicit($coord, $cellSpec['val'], DataType::TYPE_NUMERIC);
                } else {
                    $sheet->setCellValueExplicit($coord, (string) $cellSpec['val'], DataType::TYPE_STRING);
                }
            }
            $rowNum++;
        }

        for ($i = 1; $i <= count($headers); $i++) {
            $colLetter = Coordinate::stringFromColumnIndex($i);
            $sheet->getColumnDimension($colLetter)->setAutoSize(true);
        }
    }

    /**
     * @param array<int, array<int, string>> $guideRows
     */
    private function writeGuideWorksheet($sheet, string $title, array $guideRows): void
    {
        $sheet->setCellValueExplicit('A1', $title, DataType::TYPE_STRING);
        $sheet->mergeCells('A1:E1');
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 12, 'color' => ['rgb' => '0F1E3D']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(24);

        $sheet->setCellValueExplicit(
            'A2',
            'CATATAN: Baris 2–3 pada sheet data hanyalah contoh kode resmi terverifikasi. Ganti/isi dengan data transaksi aktual, simpan tetap dalam format .xlsx (bukan .xls), dan jangan mengubah header baris 1 menjadi duplikat lintas-alias.',
            DataType::TYPE_STRING
        );
        $sheet->mergeCells('A2:E2');
        $sheet->getStyle('A2')->applyFromArray([
            'font' => ['italic' => true, 'size' => 9.5, 'color' => ['rgb' => '9A3412']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFF7ED']],
            'alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(34);

        $rowNum = 4;
        foreach ($guideRows as $idx => $gRow) {
            foreach ($gRow as $cIdx => $text) {
                $colLetter = Coordinate::stringFromColumnIndex($cIdx + 1);
                $sheet->setCellValueExplicit("{$colLetter}{$rowNum}", $text, DataType::TYPE_STRING);
            }
            if ($idx === 0) {
                $sheet->getStyle("A{$rowNum}:E{$rowNum}")->applyFromArray([
                    'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '017A87']],
                ]);
            } else {
                $sheet->getStyle("A{$rowNum}:E{$rowNum}")->applyFromArray([
                    'font' => ['size' => 9.5, 'color' => ['rgb' => '1E293B']],
                    'borders' => [
                        'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']],
                    ],
                    'alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_TOP],
                ]);
            }
            $rowNum++;
        }

        $widths = ['A' => 18, 'B' => 20, 'C' => 24, 'D' => 56, 'E' => 22];
        foreach ($widths as $col => $w) {
            $sheet->getColumnDimension($col)->setWidth($w);
        }
    }
}
