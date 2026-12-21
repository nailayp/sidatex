<?php

namespace App\Services;

use Exception;
use Illuminate\Support\Facades\Log;
use SimpleXMLElement;
use XMLReader;
use ZipArchive;

/**
 * Service Parser & Profiler Berkas Spreadsheet Olah Data BRS (Ekspor & Impor)
 * Khusus Modul Neraca Perdagangan SIDATEX.
 *
 * Menggunakan arsitektur XML Streaming (XMLReader) langsung pada payload OpenXML XLSX
 * untuk mencegah memory exhaustion pada berkas berukuran besar (14 - 90+ MB).
 */
class NeracaUploadService
{
    protected MasterLookupService $masterLookup;
    protected ExcelDistribusiWorkbookService $workbookService;

    public function __construct(
        ?MasterLookupService $masterLookup = null,
        ?ExcelDistribusiWorkbookService $workbookService = null
    ) {
        $this->masterLookup = $masterLookup ?? app(MasterLookupService::class);
        $this->workbookService = $workbookService ?? app(ExcelDistribusiWorkbookService::class);
    }

    /**
     * Definisi Header Kolom Wajib untuk Masing-masing Jenis Sumber Neraca.
     */
    public const REQUIRED_HEADERS = [
        'ekspor' => [
            'sheet' => 'RawDataEkspor',
            'headers' => ['BULAN', 'TAHUN', 'PROPINSI', 'HS', 'NEGARA', 'BERAT', 'NILAI', 'PROPASAL']
        ],
        'impor' => [
            'sheet' => 'RawDataImpor',
            'headers' => ['BULAN', 'TAHUN', 'PROPINSI', 'HS', 'NEGARA', 'BERAT', 'NILAI']
        ]
    ];

    /**
     * Memvalidasi berkas dan menghasilkan Preview Metadata tanpa menyimpan data ke database.
     *
     * @param string $filePath Path lengkap berkas .xlsx
     * @param string $sourceType 'ekspor' atau 'impor'
     * @param int $previewLimit Jumlah sampel baris yang disertakan pada preview
     * @return array
     * @throws Exception
     */
    public function generatePreview(string $filePath, string $sourceType, int $previewLimit = 10): array
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(300);

        $sourceType = strtolower(trim($sourceType));
        if (!in_array($sourceType, ['ekspor', 'impor'])) {
            throw new Exception("Jenis sumber data tidak valid. Harus 'ekspor' atau 'impor'.");
        }

        if (!file_exists($filePath) || !is_readable($filePath)) {
            throw new Exception("Berkas tidak ditemukan atau tidak dapat dibaca: {$filePath}");
        }

        $fp = @fopen($filePath, 'rb');
        $magic = $fp ? fread($fp, 4) : '';
        if ($fp) {
            fclose($fp);
        }
        if ($magic !== "PK\x03\x04") {
            throw new Exception("Berkas bukan format ZIP / XLSX yang valid.");
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new Exception("Berkas bukan format ZIP / XLSX yang valid.");
        }

        $absZipPath = realpath($filePath) ?: $filePath;

        try {
            $this->workbookService->assertSafeZipLimits($zip);

            // 1. Ekstrak struktur Workbook dan cari Worksheet yang sesuai
            $workbookInfo = $this->parseWorkbookStructure($zip);
            $expectedSheet = self::REQUIRED_HEADERS[$sourceType]['sheet'];

            if (!isset($workbookInfo['sheets'][$expectedSheet])) {
                $available = implode(', ', array_keys($workbookInfo['sheets']));
                throw new Exception("Worksheet '{$expectedSheet}' tidak ditemukan. Worksheet yang tersedia: {$available}");
            }

            $targetXmlFile = $workbookInfo['sheets'][$expectedSheet];

            // 2. Baca Kamus Shared Strings yang diperlukan untuk header dan mapping teks
            // Gunakan streaming untuk efisiensi
            $headers = $this->readSheetHeaders($zip, $targetXmlFile, $absZipPath);

            // 3. Validasi Keberadaan Seluruh Header Wajib
            $missingHeaders = [];
            foreach (self::REQUIRED_HEADERS[$sourceType]['headers'] as $reqH) {
                if (!in_array($reqH, $headers)) {
                    $missingHeaders[] = $reqH;
                }
            }

            if (!empty($missingHeaders)) {
                $missingStr = implode(', ', $missingHeaders);
                throw new Exception("Header wajib tidak lengkap pada sheet '{$expectedSheet}'. Kolom hilang: {$missingStr}");
            }

            // Peta Kolom (misal: 'B' => 'BULAN', 'C' => 'TAHUN')
            $colToHeader = $headers; // asosiasi huruf kolom ke nama header
            $headerToCol = array_flip($headers);

            // 4. Baca Data Transaksi Secara Streaming dengan Validasi Presisi
            $stats = $this->streamProcessSheetData(
                $zip,
                $targetXmlFile,
                $headerToCol,
                $sourceType,
                $previewLimit,
                $absZipPath
            );

            return [
                'success' => true,
                'file_name' => basename($filePath),
                'file_size' => filesize($filePath),
                'file_size_formatted' => round(filesize($filePath) / (1024 * 1024), 2) . ' MB',
                'source_type' => $sourceType,
                'worksheet' => $expectedSheet,
                'total_rows_read' => $stats['total_rows_read'],
                'valid_rows_count' => $stats['valid_rows_count'],
                'invalid_rows_count' => $stats['invalid_rows_count'],
                'validation_errors' => $stats['validation_errors'],
                'periods' => [
                    'years_available' => array_keys($stats['period_matrix']),
                    'total_months' => $stats['total_distinct_months'],
                    'matrix' => $stats['period_matrix'],
                ],
                'totals' => [
                    'total_nilai' => $stats['sum_nilai'], // string presisi desimal 2 digit
                    'total_nilai_juta_usd' => round((float)$stats['sum_nilai'] / 1000000, 2),
                    'total_berat_kg' => $stats['sum_berat'], // string presisi desimal 3 digit
                    'total_berat_ribu_ton' => round((float)$stats['sum_berat'] / 1000000, 3),
                ],
                'dimensions' => [
                    'unique_hs_count' => count($stats['unique_hs']),
                    'unique_country_count' => count($stats['unique_countries']),
                    'unique_kabkota_count' => count($stats['unique_kabkota']),
                    'mapping_warnings' => $this->inspectDimensionMappings($stats['unique_hs'], $stats['unique_countries'], $stats['unique_kabkota'], $sourceType),
                ],
                'sample_data' => $stats['samples'],
            ];

        } finally {
            $zip->close();
        }
    }

    /**
     * Ekstrak relasi Workbook secara aman (LIBXML_NONET, batas sheet, & anti path traversal).
     */
    protected function parseWorkbookStructure(ZipArchive $zip): array
    {
        $wbXml = $this->workbookService->readCheckedSmallZipXml($zip, 'xl/workbook.xml');
        $relsXml = $this->workbookService->readCheckedSmallZipXml($zip, 'xl/_rels/workbook.xml.rels');

        $wb = $this->workbookService->parseSafeSimpleXml($wbXml, 'Struktur berkas XLSX korup: xl/workbook.xml tidak valid.');
        $rels = $this->workbookService->parseSafeSimpleXml($relsXml, 'Struktur relasi XLSX tidak valid.');

        $relMap = [];
        foreach ($rels->Relationship as $rel) {
            if (strtolower(trim((string) ($rel['TargetMode'] ?? ''))) === 'external') {
                throw new Exception('Berkas XLSX memuat relasi eksternal yang tidak diizinkan.');
            }
            $normalizedTarget = $this->workbookService->normalizeAndValidateZipTarget((string) ($rel['Target'] ?? ''));
            if ($normalizedTarget !== null) {
                $relMap[(string) $rel['Id']] = $normalizedTarget;
            }
        }

        $sheetMap = [];
        $sheetCount = 0;
        foreach ($wb->sheets->sheet as $sheet) {
            $sheetCount++;
            if ($sheetCount > ExcelDistribusiWorkbookService::MAX_WORKSHEETS) {
                throw new Exception('Jumlah worksheet dalam berkas melebihi batas maksimal.');
            }
            $name = (string)$sheet['name'];
            $rId = (string)$sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            if (isset($relMap[$rId])) {
                $sheetMap[$name] = $relMap[$rId];
            }
        }

        return ['sheets' => $sheetMap];
    }

    /**
     * Membaca header (baris 1) dari sheet secara streaming aman.
     */
    protected function readSheetHeaders(ZipArchive $zip, string $targetXmlFile, ?string $absZipPath = null): array
    {
        if ($absZipPath !== null) {
            $reader = $this->workbookService->openZipEntryXmlReader($absZipPath, $targetXmlFile);
        } else {
            $xmlContent = $this->workbookService->readCheckedSmallZipXml($zip, $targetXmlFile);
            if (stripos($xmlContent, '<!DOCTYPE') !== false || stripos($xmlContent, '<!ENTITY') !== false) {
                throw new Exception('Dokumen XML memuat deklarasi DOCTYPE/ENTITY yang tidak diizinkan.');
            }
            $reader = new XMLReader();
            $reader->xml($xmlContent, null, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_NOERROR | LIBXML_NOWARNING);
        }

        $headerCellIndices = [];
        try {
            while ($reader->read()) {
                $this->workbookService->guardXmlReaderNode($reader);
                if ($reader->nodeType == XMLReader::ELEMENT && $reader->localName == 'row') {
                    $rowXml = $this->workbookService->parseSafeSimpleXml($reader->readOuterXml(), 'Header worksheet XLSX tidak valid.');
                    foreach ($rowXml->c as $c) {
                        $colRef = preg_replace('/[0-9]/', '', (string)$c['r']);
                        $val = (string)$c->v;
                        $type = (string)$c['t'];
                        $headerCellIndices[$colRef] = ['type' => $type, 'val' => $val];
                    }
                    break; // hanya baris 1
                }
            }
        } finally {
            $reader->close();
        }

        // Kumpulkan shared string index yang dibutuhkan oleh header
        $targetStringIndices = [];
        foreach ($headerCellIndices as $col => $info) {
            if ($info['type'] === 's') {
                $targetStringIndices[(int)$info['val']] = $col;
            }
        }

        $resolvedHeaders = [];
        foreach ($headerCellIndices as $col => $info) {
            if ($info['type'] !== 's') {
                $resolvedHeaders[$col] = trim($info['val']);
            }
        }

        if (!empty($targetStringIndices) && $zip->locateName('xl/sharedStrings.xml') !== false) {
            $xmlReader = $absZipPath !== null
                ? $this->workbookService->openZipEntryXmlReader($absZipPath, 'xl/sharedStrings.xml')
                : new XMLReader();
            if ($absZipPath === null) {
                $ssXml = $this->workbookService->readCheckedSmallZipXml($zip, 'xl/sharedStrings.xml');
                if (stripos($ssXml, '<!DOCTYPE') !== false || stripos($ssXml, '<!ENTITY') !== false) {
                    throw new Exception('Dokumen sharedStrings memuat DOCTYPE/ENTITY tidak diizinkan.');
                }
                $xmlReader->xml($ssXml, null, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_NOERROR | LIBXML_NOWARNING);
            }

            $currentIndex = 0;
            try {
                while ($xmlReader->read()) {
                    $this->workbookService->guardXmlReaderNode($xmlReader);
                    if ($xmlReader->nodeType == XMLReader::ELEMENT && $xmlReader->localName == 'si') {
                        if (isset($targetStringIndices[$currentIndex])) {
                            $node = $this->workbookService->parseSafeSimpleXml($xmlReader->readOuterXml(), 'Entri sharedStrings tidak valid.');
                            $text = '';
                            if (isset($node->t)) {
                                $text = (string)$node->t;
                            } elseif (isset($node->r)) {
                                foreach ($node->r as $r) {
                                    $text .= (string)$r->t;
                                }
                            }
                            $col = $targetStringIndices[$currentIndex];
                            $resolvedHeaders[$col] = trim($text);
                        }
                        $currentIndex++;
                    }
                }
            } finally {
                $xmlReader->close();
            }
        }

        ksort($resolvedHeaders);
        return $resolvedHeaders;
    }

    /**
     * Membaca tabel sharedStrings.xml secara streaming ke memori dengan LIBXML_NONET.
     */
    protected function loadSharedStrings(ZipArchive $zip, ?string $absZipPath = null): array
    {
        if ($zip->locateName('xl/sharedStrings.xml') === false) {
            return [];
        }

        if ($absZipPath !== null) {
            $xmlReader = $this->workbookService->openZipEntryXmlReader($absZipPath, 'xl/sharedStrings.xml');
        } else {
            $ssContent = $this->workbookService->readCheckedSmallZipXml($zip, 'xl/sharedStrings.xml');
            if (stripos($ssContent, '<!DOCTYPE') !== false || stripos($ssContent, '<!ENTITY') !== false) {
                throw new Exception('Dokumen sharedStrings memuat DOCTYPE/ENTITY tidak diizinkan.');
            }
            $xmlReader = new XMLReader();
            $xmlReader->xml($ssContent, null, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_NOERROR | LIBXML_NOWARNING);
        }

        $sharedStrings = [];
        try {
            while ($xmlReader->read()) {
                $this->workbookService->guardXmlReaderNode($xmlReader);
                if ($xmlReader->nodeType == XMLReader::ELEMENT && $xmlReader->localName == 'si') {
                    $node = $this->workbookService->parseSafeSimpleXml($xmlReader->readOuterXml(), 'Entri sharedStrings tidak valid.');
                    $text = '';
                    if (isset($node->t)) {
                        $text = (string)$node->t;
                    } elseif (isset($node->r)) {
                        foreach ($node->r as $r) {
                            $text .= (string)$r->t;
                        }
                    }
                    $sharedStrings[] = trim($text);
                }
            }
        } finally {
            $xmlReader->close();
        }

        return $sharedStrings;
    }

    /**
     * Membaca dan menghitung agregat data transaksi secara streaming tanpa membebani memori.
     */
    protected function streamProcessSheetData(
        ZipArchive $zip,
        string $targetXmlFile,
        array $headerToCol,
        string $sourceType,
        int $previewLimit,
        ?string $absZipPath = null
    ): array {
        // Ekstrak shared strings jika ada untuk me-resolve sel string
        $sharedStrings = $this->loadSharedStrings($zip, $absZipPath);

        $colBulan = $headerToCol['BULAN'] ?? 'B';
        $colTahun = $headerToCol['TAHUN'] ?? 'C';
        $colNilai = $headerToCol['NILAI'] ?? 'I';
        $colBerat = $headerToCol['BERAT'] ?? 'H';
        $colHs = $headerToCol['HS'] ?? 'F';
        $colNegara = $headerToCol['NEGARA'] ?? 'G';
        $colKabKota = $headerToCol['Kabupaten/Kota'] ?? 'P';
        $colPropAsal = $headerToCol['PROPASAL'] ?? 'J';
        $colHsDesc = $headerToCol['COMMDESC'] ?? ($headerToCol['DeskripsiHS2'] ?? null);
        $colNegaraDesc = $headerToCol['Negara'] ?? null;
        $colSektor = $headerToCol['SEKTOR KOMODITAS'] ?? null;
        $colBec = $headerToCol['BECCODE'] ?? null;
        $colKbli = $headerToCol['DeskKBLI20'] ?? null;

        $reader = null;
        $totalRowsRead = 0;
        $validRowsCount = 0;
        $invalidRowsCount = 0;
        $validationErrors = [];
        $samples = [];

        $sumNilai = '0.00';
        $sumBerat = '0.000';

        $uniqueHs = [];
        $uniqueCountries = [];
        $uniqueKabkota = [];
        $periodMatrix = [];

        try {
            $reader = $absZipPath !== null
                ? $this->workbookService->openZipEntryXmlReader($absZipPath, $targetXmlFile)
                : new XMLReader();
            if ($absZipPath === null) {
                $sheetXml = $this->workbookService->readCheckedSmallZipXml($zip, $targetXmlFile);
                if (stripos($sheetXml, '<!DOCTYPE') !== false || stripos($sheetXml, '<!ENTITY') !== false) {
                    throw new Exception('Dokumen worksheet memuat DOCTYPE/ENTITY tidak diizinkan.');
                }
                $reader->xml($sheetXml, null, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_NOERROR | LIBXML_NOWARNING);
            }

            while ($reader->read()) {
            $this->workbookService->guardXmlReaderNode($reader);
            if ($reader->nodeType == XMLReader::ELEMENT && $reader->localName == 'row') {
                $totalRowsRead++;
                if ($totalRowsRead === 1) {
                    continue; // Skip baris header
                }

                $rowXml = $this->workbookService->parseSafeSimpleXml($reader->readOuterXml(), 'Baris worksheet XLSX tidak valid.');
                $cellVals = [];
                foreach ($rowXml->c as $c) {
                    $colRef = preg_replace('/[0-9]/', '', (string)$c['r']);
                    $val = (string)$c->v;
                    $type = (string)$c['t'];
                    // Resolve shared string jika bertipe 's'
                    if ($type === 's' && isset($sharedStrings[(int)$val])) {
                        $val = $sharedStrings[(int)$val];
                    }
                    $cellVals[$colRef] = $val;
                }

                // 1. Ekstrak dan Normalisasi Nilai & Berat dengan Presisi Tinggi
                $rawNilai = $cellVals[$colNilai] ?? '0';
                $rawBerat = $cellVals[$colBerat] ?? '0';

                if (!is_numeric($rawNilai) || !is_numeric($rawBerat)) {
                    $invalidRowsCount++;
                    if (count($validationErrors) < 10) {
                        $validationErrors[] = "Baris {$totalRowsRead}: Nilai atau berat tidak numerik (Nilai: {$rawNilai}, Berat: {$rawBerat})";
                    }
                    continue;
                }

                // Sesuai pembuktian Tahap 2P: BPS menggunakan round half-up 2 desimal untuk nilai, 3 desimal untuk berat
                $roundedNilai = sprintf('%.2f', round((float)$rawNilai, 2, PHP_ROUND_HALF_UP));
                $roundedBerat = sprintf('%.3f', round((float)$rawBerat, 3, PHP_ROUND_HALF_UP));

                // 2. Ekstrak dan Normalisasi Tahun & Bulan
                $rawTahun = $cellVals[$colTahun] ?? '';
                $rawBulan = $cellVals[$colBulan] ?? '';

                $normTahun = $this->normalizeYear($rawTahun);
                $normBulan = $this->normalizeMonth($rawBulan);

                if ($normTahun === null || $normBulan === null) {
                    $invalidRowsCount++;
                    if (count($validationErrors) < 10) {
                        $validationErrors[] = "Baris {$totalRowsRead}: Periode tidak valid (Tahun: {$rawTahun}, Bulan: {$rawBulan})";
                    }
                    continue;
                }

                // Valid
                $validRowsCount++;

                // Akumulasi agregasi dengan bcadd untuk jaminan presisi absolut
                $sumNilai = bcadd($sumNilai, $roundedNilai, 2);
                $sumBerat = bcadd($sumBerat, $roundedBerat, 3);

                // Catat matriks periode
                if (!isset($periodMatrix[$normTahun])) {
                    $periodMatrix[$normTahun] = [];
                }
                $periodMatrix[$normTahun][$normBulan] = ($periodMatrix[$normTahun][$normBulan] ?? 0) + 1;

                // Catat dimensi unik
                if (!empty($cellVals[$colHs])) {
                    $uniqueHs[$cellVals[$colHs]] = true;
                }
                if (!empty($cellVals[$colNegara])) {
                    $uniqueCountries[$cellVals[$colNegara]] = true;
                }
                if (!empty($cellVals[$colKabKota])) {
                    $uniqueKabkota[$cellVals[$colKabKota]] = true;
                }

                // Ambil sampel data preview
                if (count($samples) < $previewLimit) {
                    $samples[] = [
                        'row_index' => $totalRowsRead,
                        'tahun' => $normTahun,
                        'bulan' => $normBulan,
                        'nilai' => (float)$roundedNilai,
                        'berat' => (float)$roundedBerat,
                        'raw_hs' => $cellVals[$colHs] ?? '',
                        'hs_desc' => $colHsDesc && isset($cellVals[$colHsDesc]) ? $cellVals[$colHsDesc] : '',
                        'raw_negara' => $cellVals[$colNegara] ?? '',
                        'negara_nama' => $colNegaraDesc && isset($cellVals[$colNegaraDesc]) ? $cellVals[$colNegaraDesc] : '',
                        'raw_kabkota' => $cellVals[$colKabKota] ?? '',
                        'sektor' => $colSektor && isset($cellVals[$colSektor]) ? $cellVals[$colSektor] : '',
                        'bec' => $colBec && isset($cellVals[$colBec]) ? $cellVals[$colBec] : '',
                        'kbli' => $colKbli && isset($cellVals[$colKbli]) ? $cellVals[$colKbli] : '',
                        'propasal' => ($sourceType === 'ekspor') ? ($cellVals[$colPropAsal] ?? '') : null,
                    ];
                }
            }
        }
        } finally {
            if ($reader instanceof XMLReader) {
                $reader->close();
            }
        }

        ksort($periodMatrix);
        $totalMonths = 0;
        foreach ($periodMatrix as &$months) {
            ksort($months);
            $totalMonths += count($months);
        }

        return [
            'total_rows_read' => $totalRowsRead - 1,
            'valid_rows_count' => $validRowsCount,
            'invalid_rows_count' => $invalidRowsCount,
            'validation_errors' => $validationErrors,
            'sum_nilai' => $sumNilai,
            'sum_berat' => $sumBerat,
            'period_matrix' => $periodMatrix,
            'total_distinct_months' => $totalMonths,
            'unique_hs' => $uniqueHs,
            'unique_countries' => $uniqueCountries,
            'unique_kabkota' => $uniqueKabkota,
            'samples' => $samples,
        ];
    }

    /**
     * Normalisasi representasi tahun 2-digit atau 4-digit.
     */
    public function normalizeYear(string $rawYear): ?int
    {
        $rawYear = trim($rawYear);
        if ($rawYear === '') {
            return null;
        }

        // Kasus numeric langsung
        if (is_numeric($rawYear)) {
            $y = (int)$rawYear;
            if ($y >= 2000 && $y <= 2099) {
                return $y;
            }
            if ($y >= 0 && $y <= 99) {
                return 2000 + $y;
            }
            // Kasus khusus index string BPS: '207' -> 2019, '216' -> 2020, dst
            $indexYearMap = [
                207 => 2019,
                216 => 2020,
                224 => 2021,
                232 => 2022,
                240 => 2023,
                248 => 2024,
                257 => 2025,
                265 => 2026,
            ];
            if (isset($indexYearMap[$y])) {
                return $indexYearMap[$y];
            }
        }

        return DbfReaderService::parseSpreadsheetYear($rawYear);
    }

    /**
     * Normalisasi representasi bulan BPS menjadi integer 1..12.
     */
    public function normalizeMonth(string $rawMonth): ?int
    {
        $rawMonth = trim($rawMonth);
        if ($rawMonth === '') {
            return null;
        }

        if (is_numeric($rawMonth)) {
            $m = (int)$rawMonth;
            if ($m >= 1 && $m <= 12) {
                return $m;
            }
            // Kasus khusus shared string index bulan BPS
            $indexMonthMap = [
                23 => 1,
                37 => 2,
                47 => 3,
                59 => 4,
                70 => 5,
                81 => 6,
                92 => 7,
                103 => 8,
                114 => 9,
                126 => 10,
                137 => 11,
                148 => 12,
            ];
            if (isset($indexMonthMap[$m])) {
                return $indexMonthMap[$m];
            }
        }

        return DbfReaderService::parseSpreadsheetMonth($rawMonth);
    }

    /**
     * Evaluasi kelengkapan periode untuk menghitung Neraca Perdagangan.
     * Mengembalikan status apakah periode simetris atau asimetris.
     *
     * @param int $tahun
     * @param int|null $bulan
     * @param bool $hasEkspor
     * @param bool $hasImpor
     * @param float|null $totalFob
     * @param float|null $totalCif
     * @return array
     */
    public function evaluateTradeBalanceStatus(
        int $tahun,
        ?int $bulan,
        bool $hasEkspor,
        bool $hasImpor,
        ?float $totalFob = null,
        ?float $totalCif = null
    ): array {
        $hasComplete = ($hasEkspor && $hasImpor);

        if ($hasComplete) {
            $fob = $totalFob ?? 0.0;
            $cif = $totalCif ?? 0.0;
            $diff = $fob - $cif;

            if ($diff > 0) {
                $status = 'Surplus';
            } elseif ($diff < 0) {
                $status = 'Defisit';
            } else {
                $status = 'Seimbang';
            }

            return [
                'is_complete' => true,
                'status' => $status,
                'neraca_perdagangan' => $diff,
                'message' => 'Data Ekspor dan Impor tersedia lengkap untuk periode ini.',
            ];
        }

        $neraca = null;
        if ($hasEkspor && !$hasImpor) {
            $status = 'Data Impor Belum Tersedia';
        } elseif (!$hasEkspor && $hasImpor) {
            $status = 'Data Ekspor Belum Tersedia';
        } else {
            $status = 'Data Belum Tersedia';
        }

        return [
            'is_complete' => false,
            'status' => $status,
            'neraca_perdagangan' => null,
            'message' => 'Perhitungan Neraca Perdagangan (FOB - CIF) tidak dapat dihitung karena data salah satu atau kedua sisi belum tersedia.',
        ];
    }

    /**
     * Memeriksa pemetaan master data tanpa melakukan fallback yang merusak informasi.
     */
    protected function inspectDimensionMappings(array $uniqueHs, array $uniqueCountries, array $uniqueKabkota, string $sourceType): array
    {
        $warnings = [
            'unregistered_hs' => [],
            'unregistered_hs_count' => 0,
            'unregistered_countries' => [],
            'unregistered_countries_count' => 0,
            'kabkota_normalization' => [],
            'status_indicator' => 'Valid',
        ];

        try {
            // 1. Cek Master HS8 resmi saja (is_placeholder = false, tepat 8 digit, pertahankan leading zero)
            if (!empty($uniqueHs)) {
                $hsIndex = $this->masterLookup->buildHsIndex();

                foreach (array_keys($uniqueHs) as $hs) {
                    $hsCode = $this->masterLookup->normalizeHsCode((string) $hs);
                    $hsResult = $this->masterLookup->resolveHs($hsIndex, $hsCode);
                    if ($hsResult['status'] !== 'matched') {
                        $warnings['unregistered_hs'][] = (string) $hs;
                    }
                }
                $warnings['unregistered_hs_count'] = count($warnings['unregistered_hs']);
            }

            // 2. Cek Master Negara (kode BPS prioritas, fallback kode_2 ISO2 ketika kode BPS tidak tersedia)
            if (!empty($uniqueCountries)) {
                $countryIndex = $this->masterLookup->buildCountryIndex();

                foreach (array_keys($uniqueCountries) as $c) {
                    $cTrim = trim((string) $c);
                    $isIso2Only = preg_match('/^[A-Za-z]{2}$/', $cTrim) === 1;
                    $countryResult = $this->masterLookup->resolveCountry(
                        $countryIndex,
                        $isIso2Only ? '' : $cTrim,
                        $isIso2Only ? $cTrim : null
                    );
                    if ($countryResult['status'] !== 'matched') {
                        $warnings['unregistered_countries'][] = (string) $c;
                    }
                }
                $warnings['unregistered_countries_count'] = count($warnings['unregistered_countries']);
            }

            // 3. Cek Master KabKota (khusus Ekspor Provinsi Riau)
            if ($sourceType === 'ekspor' && !empty($uniqueKabkota)) {
                $masterKab = \Illuminate\Support\Facades\DB::table('master_kabkota')
                    ->where('provinsi_id', 4)
                    ->get();
                $kabByName = [];
                foreach ($masterKab as $k) {
                    $kabByName[strtoupper(trim($k->nama_kabkota))] = $k->kabkota_id;
                }

                foreach (array_keys($uniqueKabkota) as $rawKab) {
                    $normName = $rawKab;
                    if (strcasecmp($rawKab, 'Meranti') === 0) {
                        $normName = 'Kab. Kepulauan Meranti';
                    } elseif (stripos($rawKab, 'Kab.') === false && stripos($rawKab, 'Kota') === false) {
                        if (in_array(strtoupper($rawKab), ['PEKANBARU', 'DUMAI'])) {
                            $normName = 'Kota ' . $rawKab;
                        } else {
                            $normName = 'Kab. ' . $rawKab;
                        }
                    }

                    $matchedId = $kabByName[strtoupper($normName)] ?? null;
                    if ($matchedId !== null) {
                        if ($normName !== $rawKab) {
                            $warnings['kabkota_normalization'][] = [
                                'raw' => $rawKab,
                                'normalized' => $normName,
                                'kabkota_id' => $matchedId,
                            ];
                        }
                    } else {
                        $warnings['kabkota_unmapped'][] = $rawKab;
                    }
                }
            }

            // Tentukan status indikator validasi
            if (!empty($warnings['unregistered_hs']) || !empty($warnings['unregistered_countries'])) {
                $warnings['status_indicator'] = 'Perlu Ditinjau';
            } elseif (!empty($warnings['kabkota_unmapped'])) {
                $warnings['status_indicator'] = 'Belum Terpetakan';
            } else {
                $warnings['status_indicator'] = 'Valid';
            }

        } catch (\Throwable $e) {
            Log::warning('NeracaUploadService gagal memeriksa mapping master data.', [
                'exception' => get_class($e),
                'error' => $e->getMessage(),
            ]);

            // Kembalikan pesan aman tanpa mengekspose exception SQL/internal
            $warnings['db_error'] = 'Pengecekan referensi master sementara tidak tersedia.';
            $warnings['status_indicator'] = 'Perlu Ditinjau';
        }

        return $warnings;
    }

    /**
     * Membaca halaman data sampel (pagination) dari file Excel tanpa memuat seluruh file ke memori.
     */
    public function getPaginatedRows(string $filePath, string $sourceType, int $page = 1, int $perPage = 20): array
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(300);

        if (!file_exists($filePath)) {
            throw new Exception("Berkas '{$filePath}' tidak ditemukan.");
        }

        $fp = @fopen($filePath, 'rb');
        $magic = $fp ? fread($fp, 4) : '';
        if ($fp) {
            fclose($fp);
        }
        if ($magic !== "PK\x03\x04") {
            throw new Exception("Berkas bukan format ZIP / XLSX yang valid.");
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new Exception("Berkas bukan format ZIP / XLSX yang valid.");
        }

        $absZipPath = realpath($filePath) ?: $filePath;

        try {
            $this->workbookService->assertSafeZipLimits($zip);
            $workbookInfo = $this->parseWorkbookStructure($zip);
            $expectedSheet = ($sourceType === 'ekspor') ? 'RawDataEkspor' : 'RawDataImpor';
            if (!isset($workbookInfo['sheets'][$expectedSheet])) {
                throw new Exception("Worksheet '{$expectedSheet}' tidak ditemukan dalam berkas.");
            }
            $targetXmlFile = $workbookInfo['sheets'][$expectedSheet];

            $headers = $this->readSheetHeaders($zip, $targetXmlFile, $absZipPath);
            $headerToCol = array_flip($headers);
            $sharedStrings = $this->loadSharedStrings($zip, $absZipPath);

            $colBulan = $headerToCol['BULAN'] ?? 'B';
            $colTahun = $headerToCol['TAHUN'] ?? 'C';
            $colNilai = $headerToCol['NILAI'] ?? 'I';
            $colBerat = $headerToCol['BERAT'] ?? 'H';
            $colHs = $headerToCol['HS'] ?? 'F';
            $colNegara = $headerToCol['NEGARA'] ?? 'G';
            $colKabKota = $headerToCol['Kabupaten/Kota'] ?? 'P';
            $colPropAsal = $headerToCol['PROPASAL'] ?? 'J';
            $colHsDesc = $headerToCol['COMMDESC'] ?? ($headerToCol['DeskripsiHS2'] ?? null);
            $colNegaraDesc = $headerToCol['Negara'] ?? null;
            $colSektor = $headerToCol['SEKTOR KOMODITAS'] ?? null;
            $colBec = $headerToCol['BECCODE'] ?? null;
            $colKbli = $headerToCol['DeskKBLI20'] ?? null;

            $reader = null;

            $startRow = ($page - 1) * $perPage + 1; // 1-based index transaksi (mengabaikan row 1 header)
            $endRow = $page * $perPage;

            $currentRow = 0;
            $rows = [];
            $totalCount = 0;

            try {
                $reader = $this->workbookService->openZipEntryXmlReader($absZipPath, $targetXmlFile);

                while ($reader->read()) {
                    $this->workbookService->guardXmlReaderNode($reader);
                    if ($reader->nodeType == XMLReader::ELEMENT && $reader->localName == 'row') {
                        $currentRow++;
                        if ($currentRow === 1) continue; // header

                        $totalCount++;
                        $dataRowIndex = $currentRow - 1;

                        if ($dataRowIndex >= $startRow && $dataRowIndex <= $endRow) {
                            $rowXml = $this->workbookService->parseSafeSimpleXml($reader->readOuterXml(), 'Baris worksheet XLSX tidak valid.');
                            $cellVals = [];
                            foreach ($rowXml->c as $c) {
                                $colRef = preg_replace('/[0-9]/', '', (string)$c['r']);
                                $val = (string)$c->v;
                                $type = (string)$c['t'];
                                if ($type === 's' && isset($sharedStrings[(int)$val])) {
                                    $val = $sharedStrings[(int)$val];
                                }
                                $cellVals[$colRef] = $val;
                            }

                            $rawNilai = $cellVals[$colNilai] ?? '0';
                            $rawBerat = $cellVals[$colBerat] ?? '0';
                            $normTahun = $this->normalizeYear($cellVals[$colTahun] ?? '');
                            $normBulan = $this->normalizeMonth($cellVals[$colBulan] ?? '');

                            $rows[] = [
                                'row_index' => $dataRowIndex,
                                'tahun' => $normTahun,
                                'bulan' => $normBulan,
                                'nilai' => (float)round((float)$rawNilai, 2, PHP_ROUND_HALF_UP),
                                'berat' => (float)round((float)$rawBerat, 3, PHP_ROUND_HALF_UP),
                                'raw_hs' => $cellVals[$colHs] ?? '',
                                'hs_desc' => $colHsDesc && isset($cellVals[$colHsDesc]) ? $cellVals[$colHsDesc] : '',
                                'raw_negara' => $cellVals[$colNegara] ?? '',
                                'negara_nama' => $colNegaraDesc && isset($cellVals[$colNegaraDesc]) ? $cellVals[$colNegaraDesc] : '',
                                'raw_kabkota' => $cellVals[$colKabKota] ?? '',
                                'sektor' => $colSektor && isset($cellVals[$colSektor]) ? $cellVals[$colSektor] : '',
                                'bec' => $colBec && isset($cellVals[$colBec]) ? $cellVals[$colBec] : '',
                                'kbli' => $colKbli && isset($cellVals[$colKbli]) ? $cellVals[$colKbli] : '',
                                'propasal' => ($sourceType === 'ekspor') ? ($cellVals[$colPropAsal] ?? '') : null,
                            ];
                        }
                    }
                }
            } finally {
                if ($reader instanceof XMLReader) {
                    $reader->close();
                }
            }

            $lastPage = (int)ceil($totalCount / $perPage);

            return [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $totalCount,
                'last_page' => $lastPage,
                'from' => $totalCount > 0 ? $startRow : 0,
                'to' => min($endRow, $totalCount),
                'data' => $rows,
            ];
        } finally {
            $zip->close();
        }
    }
}
