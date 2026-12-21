<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use SimpleXMLElement;
use XMLReader;
use ZipArchive;

/**
 * Service terpusat untuk pembacaan streaming OOXML (.xlsx) dan validasi
 * unggahan modul Distribusi secara konsisten antara preview dan penyimpanan.
 */
class ExcelDistribusiWorkbookService
{
    public const MAX_WORKSHEETS = 50;
    public const MAX_ZIP_ENTRIES = 1000;
    public const MAX_UNCOMPRESSED_BYTES = 536870912; // 512 MB (mengakomodasi file resmi BPS hingga 50 MB terkompresi)
    public const MAX_ENTRY_BYTES = 268435456; // 256 MB per entri XML

    protected MasterLookupService $masterLookup;

    public function __construct(?MasterLookupService $masterLookup = null)
    {
        $this->masterLookup = $masterLookup ?? app(MasterLookupService::class);
    }

    /**
     * Daftar kandidat nama sheet berdasarkan jenis transaksi Distribusi.
     *
     * @return array<int, string>
     */
    public function getSheetPriority(string $jenisTransaksi): array
    {
        return strtolower(trim($jenisTransaksi)) === 'impor'
            ? ['Impor', 'Import', 'RawDataImpor', 'Raw_Data_Impor', 'DataImpor', 'Data_Impor', 'RawData', 'Sheet1']
            : ['Ekspor', 'Export', 'RawDataEkspor', 'Raw_Data_Ekspor', 'DataEkspor', 'Data_Ekspor', 'RawData', 'Sheet1'];
    }

    /**
     * Memvalidasi bahwa berkas merupakan arsip ZIP/OOXML yang aman sebelum membaca isi workbook.
     *
     * @return array{sheets: array<string, string>, abs_path: string}
     */
    public function inspectSafeWorkbook(string $filePath): array
    {
        if (!file_exists($filePath) || !is_readable($filePath)) {
            throw new InvalidArgumentException('Berkas Excel tidak ditemukan atau tidak dapat dibaca.');
        }

        $fp = @fopen($filePath, 'rb');
        $magic = $fp ? fread($fp, 4) : '';
        if ($fp) {
            fclose($fp);
        }
        if ($magic !== "PK\x03\x04") {
            throw new InvalidArgumentException('Berkas bukan format Excel (.xlsx) OOXML yang valid.');
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new InvalidArgumentException('Berkas Excel (.xlsx) rusak atau tidak dapat dibuka.');
        }

        try {
            $this->assertSafeZipLimits($zip);

            $wbXml = $this->readCheckedSmallZipXml($zip, 'xl/workbook.xml');
            $relsXml = $this->readCheckedSmallZipXml($zip, 'xl/_rels/workbook.xml.rels');

            $wb = $this->parseSafeSimpleXml($wbXml, 'Struktur xl/workbook.xml tidak valid.');
            $rels = $this->parseSafeSimpleXml($relsXml, 'Struktur relasi workbook Excel tidak valid.');

            $relMap = [];
            foreach ($rels->Relationship as $rel) {
                $targetMode = strtolower(trim((string) ($rel['TargetMode'] ?? '')));
                if ($targetMode === 'external') {
                    throw new InvalidArgumentException('Berkas Excel memuat relasi eksternal yang tidak diizinkan.');
                }

                $rawTarget = (string) ($rel['Target'] ?? '');
                $normalizedTarget = $this->normalizeAndValidateZipTarget($rawTarget);
                if ($normalizedTarget !== null) {
                    $relMap[(string) $rel['Id']] = $normalizedTarget;
                }
            }

            $sheetMap = [];
            if (!isset($wb->sheets->sheet)) {
                throw new InvalidArgumentException('Workbook Excel tidak memiliki daftar worksheet yang valid.');
            }

            $sheetCount = 0;
            foreach ($wb->sheets->sheet as $sheet) {
                $sheetCount++;
                if ($sheetCount > self::MAX_WORKSHEETS) {
                    throw new InvalidArgumentException('Jumlah worksheet di dalam berkas Excel melebihi batas maksimal (' . self::MAX_WORKSHEETS . ').');
                }
                $name = (string) $sheet['name'];
                $rid = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                if (isset($relMap[$rid])) {
                    $sheetMap[$name] = $relMap[$rid];
                }
            }

            if (empty($sheetMap)) {
                throw new InvalidArgumentException('Workbook Excel tidak memiliki worksheet yang dapat dibaca.');
            }

            $absPath = realpath($filePath) ?: $filePath;

            return [
                'sheets' => $sheetMap,
                'abs_path' => $absPath,
            ];
        } finally {
            $zip->close();
        }
    }

    /**
     * Memilih satu worksheet target secara seragam (prioritas nama -> kata kunci -> fallback sheet tunggal).
     *
     * @param array<string, string> $sheetMap
     * @return array{name: string, path: string}
     */
    public function resolveTargetSheet(array $sheetMap, string $jenisTransaksi): array
    {
        $priority = $this->getSheetPriority($jenisTransaksi);
        foreach ($priority as $candidate) {
            if (isset($sheetMap[$candidate])) {
                return ['name' => $candidate, 'path' => $sheetMap[$candidate]];
            }
        }

        $targetKeyword = strtolower(trim($jenisTransaksi));
        $altKeyword = $targetKeyword === 'impor' ? 'import' : 'export';
        foreach ($sheetMap as $sheetName => $sheetPath) {
            $cleanName = strtolower(trim($sheetName));
            if (str_contains($cleanName, $targetKeyword) || str_contains($cleanName, $altKeyword)) {
                return ['name' => $sheetName, 'path' => $sheetPath];
            }
        }

        $oppositeKeyword = $targetKeyword === 'impor' ? 'ekspor' : 'impor';
        $oppositeAlt = $targetKeyword === 'impor' ? 'export' : 'import';
        if (count($sheetMap) === 1) {
            $singleName = (string) array_key_first($sheetMap);
            $cleanSingle = strtolower(trim($singleName));
            if (!str_contains($cleanSingle, $oppositeKeyword) && !str_contains($cleanSingle, $oppositeAlt)) {
                return ['name' => $singleName, 'path' => $sheetMap[$singleName]];
            }
        }

        $availableList = !empty($sheetMap) ? implode(', ', array_keys($sheetMap)) : 'Kosong / Tidak Ada Sheet';
        throw new InvalidArgumentException(
            "Worksheet untuk data {$jenisTransaksi} tidak ditemukan. Sheet yang tersedia: [{$availableList}]. Silakan periksa file Excel yang dipilih."
        );
    }

    /**
     * Mengalirkan baris mentah dari SATU worksheet target secara streaming (O(1) per baris).
     * Mengabaikan baris kosong penuh termasuk trailing styled rows tanpa memuat workbook penuh ke RAM.
     *
     * @param callable(int $excelRowNum, array<string, string> $rowCells, array<string, string> $headersByCol, array<string, string> $colByHeader): void $onDataRow
     * @return array{sheet_name: string, headers_ordered: array<int, string>, has_header: bool, streamed_data_rows: int}
     */
    public function streamTargetWorksheetRows(
        string $filePath,
        string $jenisTransaksi,
        callable $onDataRow,
        ?callable $onHeadersReady = null
    ): array {
        $wbInfo = $this->inspectSafeWorkbook($filePath);
        $targetSheet = $this->resolveTargetSheet($wbInfo['sheets'], $jenisTransaksi);
        $absPath = $wbInfo['abs_path'];

        $sharedStrings = $this->loadSharedStringsStreaming($absPath);

        $reader = $this->openZipEntryXmlReader($absPath, $targetSheet['path']);
        $headersByCol = [];
        $colByHeader = [];
        $headersOrdered = [];
        $hasHeader = false;
        $streamedDataRows = 0;

        try {
            $sequentialRow = 0;
            while ($reader->read()) {
                $this->guardXmlReaderNode($reader);

                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'row') {
                    continue;
                }

                $sequentialRow++;
                $outerXml = $reader->readOuterXml();
                if ($outerXml === '') {
                    continue;
                }
                $rowElem = $this->parseSafeSimpleXml($outerXml, 'Struktur baris XML Excel tidak valid.');
                $attrRow = (int) ($rowElem['r'] ?? 0);
                $rowNum = $attrRow > 0 ? $attrRow : $sequentialRow;

                $rowCells = $this->extractRowCells($rowElem, $sharedStrings);

                if ($rowNum === 1 && !$hasHeader) {
                    $hasHeader = true;
                    $seenHeaders = [];
                    foreach ($rowCells as $col => $rawVal) {
                        $trimmed = trim($rawVal);
                        $cleanHeader = $trimmed === ''
                            ? ''
                            : (preg_replace('/\s+/', ' ', strtoupper($trimmed)) ?? strtoupper($trimmed));
                        if ($cleanHeader === '') {
                            continue;
                        }
                        if (isset($seenHeaders[$cleanHeader])) {
                            throw new InvalidArgumentException("Header kolom duplikat ditemukan: '{$cleanHeader}'. Pastikan setiap nama kolom hanya muncul satu kali.");
                        }
                        $seenHeaders[$cleanHeader] = true;
                        $headersByCol[$col] = $cleanHeader;
                        $colByHeader[$cleanHeader] = $col;
                        $headersOrdered[] = $cleanHeader;
                    }

                    if ($onHeadersReady !== null) {
                        $onHeadersReady($headersOrdered, $headersByCol, $colByHeader);
                    }
                    continue;
                }

                if (!$hasHeader) {
                    throw new InvalidArgumentException('Baris header (baris pertama) tidak ditemukan pada worksheet Excel.');
                }

                // Abaikan baris kosong penuh termasuk trailing rows yang hanya memiliki formatting/style
                if (implode('', $rowCells) === '') {
                    continue;
                }

                $streamedDataRows++;
                $onDataRow($rowNum, $rowCells, $headersByCol, $colByHeader);
            }
        } finally {
            $reader->close();
        }

        return [
            'sheet_name' => $targetSheet['name'],
            'headers_ordered' => $headersOrdered,
            'has_header' => $hasHeader,
            'streamed_data_rows' => $streamedDataRows,
        ];
    }

    /**
     * Memvalidasi header wajib dan memetakan seluruh kolom kunci dari satu sumber kebenaran.
     *
     * @param array<int, string> $headersOrdered
     * @param array<string, string> $colByHeader
     * @return array<string, ?string>
     */
    public function resolveHeaderColumnMap(array $headersOrdered, array $colByHeader, string $jenisTransaksi): array
    {
        $missingCols = $this->masterLookup->findMissingExcelColumns($headersOrdered, $jenisTransaksi);
        if (!empty($missingCols)) {
            throw new InvalidArgumentException('Kolom wajib tidak ditemukan: ' . implode(', ', $missingCols));
        }

        $aliasGroups = [
            'hs' => ['KODE HS', 'HS', 'HS_CODE', 'KODEHS'],
            'ngr' => ['KODE_NGR', 'NEGARA', 'KODE_NEGARA', 'NGR'],
            'ngr_iso' => ['NGRTUJUAN', 'NEG_ASAL', 'ISO2', 'KODE_2'],
            'pel' => ['PELABUHAN', 'KODE_PELABUHAN', 'PORT'],
            'locode' => ['PEL_MUAT', 'PEL_BONG', 'UN_LOCODE', 'ID_PEL'],
            'provpod' => ['PROVPOD', 'KD_PROV', 'PROV_PEL'],
            'provorig' => ['PROVORIG', 'PROPASAL'],
            'prov_legacy' => ['PROPINSI', 'PROVINSI', 'PROV'],
            'netto' => ['NETTO (KG)', 'BERAT', 'NETTO', 'WEIGHT'],
            'nilai' => ['FOB (US$)', 'CIF (US$)', 'NILAI', 'FOB', 'CIF', 'VAL', 'VALUE'],
            'tahun' => ['TAHUN', 'THN', 'YEAR'],
            'bulan' => ['BULAN', 'BLN', 'MONTH', 'MTH'],
            'uraian' => ['URAIAN', 'KOMODITAS', 'COMMODITY', 'DESKRIPSI', 'HS_DESC'],
        ];

        $resolved = [];
        foreach ($aliasGroups as $field => $candidates) {
            $matchedHeaders = [];
            foreach ($candidates as $cand) {
                if (isset($colByHeader[$cand])) {
                    $matchedHeaders[] = $cand;
                }
            }

            if (count($matchedHeaders) > 1) {
                // Pengecualian struktur resmi BPS Distribusi: KODE_NGR (kode) dan NEGARA (nama deskriptif) sah berdampingan.
                if ($field === 'ngr' && $matchedHeaders === ['KODE_NGR', 'NEGARA']) {
                    $resolved[$field] = $colByHeader['KODE_NGR'];
                    continue;
                }

                $joinedAliases = implode("', '", $matchedHeaders);
                throw new InvalidArgumentException(
                    "Header kolom duplikat lintas-alias ditemukan untuk tujuan '{$field}': '{$joinedAliases}'. Pastikan setiap kolom tujuan hanya diwakili satu header."
                );
            }

            $resolved[$field] = count($matchedHeaders) === 1 ? $colByHeader[$matchedHeaders[0]] : null;
        }

        return $resolved;
    }

    /**
     * Memuat seluruh indeks master yang dibutuhkan pemrosesan Excel sekali per request (anti N+1).
     *
     * @return array<string, mixed>
     */
    public function loadMasterIndices(): array
    {
        return [
            'hs' => $this->masterLookup->buildHsIndex(),
            'country' => $this->masterLookup->buildCountryIndex(),
            'port' => $this->masterLookup->buildPortIndex(),
            'region' => $this->masterLookup->buildExcelRegionIndex(),
        ];
    }

    /**
     * Memvalidasi dan mengekstrak satu baris data Excel Distribusi secara identik untuk Preview & Simpan.
     * - Kegagalan master (HS, Negara, Pelabuhan not_found/ambiguous) melempar InvalidArgumentException (HTTP 422).
     * - Kesalahan baris data (Periode, Numerik, PROVPOD, PROVORIG) dikumpulkan di 'row_errors' (Preview: ERROR 200; Simpan: throw).
     *
     * @param array<string, string> $rData
     * @param array<string, ?string> $cols
     * @param array<string, mixed> $indices
     * @return array<string, mixed>
     */
    public function parseAndValidateRow(
        int $rowNum,
        array $rData,
        array $cols,
        array $indices,
        string $jenisTransaksi,
        bool $strictThrowAll = false
    ): array {
        $cell = fn (?string $colKey): string => ($colKey !== null && isset($rData[$colKey])) ? trim((string) $rData[$colKey]) : '';

        $rawTahunCell = $cell($cols['tahun'] ?? null);
        $rawBulanCell = $cell($cols['bulan'] ?? null);
        $parsedTahun = $rawTahunCell !== '' ? DbfReaderService::parseSpreadsheetYear($rawTahunCell) : null;
        $parsedBulan = $rawBulanCell !== '' ? DbfReaderService::parseSpreadsheetMonth($rawBulanCell) : null;
        $isBulanValid = ($parsedBulan !== null && $parsedBulan >= 1 && $parsedBulan <= 12);
        $isTahunValid = ($parsedTahun !== null && $parsedTahun >= 2000 && $parsedTahun <= 2100);
        $hasTransactionPeriod = ($isBulanValid && $isTahunValid);

        $rawHsCell = $cell($cols['hs'] ?? null);
        $rawNgrCell = $cell($cols['ngr'] ?? null);
        $rawNgrIsoCell = $cell($cols['ngr_iso'] ?? null);

        $hsNorm = $rawHsCell !== '' ? preg_replace('/[^0-9]/', '', $rawHsCell) : '';
        $hsCandidate = strlen($hsNorm) > 8 ? substr($hsNorm, 0, 8) : $hsNorm;
        $hsResult = $hsCandidate !== ''
            ? $this->masterLookup->resolveHs($indices['hs'], $hsCandidate)
            : ['status' => 'not_found', 'hs_id' => null, 'record' => null];

        $ngrBpsArg = preg_match('/^[A-Za-z]{2}$/', $rawNgrCell) ? '' : $rawNgrCell;
        $ngrIsoArg = $rawNgrIsoCell !== '' ? $rawNgrIsoCell : (preg_match('/^[A-Za-z]{2}$/', $rawNgrCell) ? $rawNgrCell : null);
        $countryResult = ($ngrBpsArg !== '' || $ngrIsoArg !== null)
            ? $this->masterLookup->resolveCountry($indices['country'], $ngrBpsArg, $ngrIsoArg, true)
            : ['status' => 'not_found', 'negara_id' => null, 'nama_negara' => null];

        $rawPelCell = $cell($cols['pel'] ?? null);
        $rawLocodeCell = $cell($cols['locode'] ?? null);
        $rawProvPodCell = $cell($cols['provpod'] ?? null);
        $portRes = null;
        if ($rawPelCell !== '' || $rawLocodeCell !== '') {
            $verifiedProv = $this->masterLookup->normalizeProvinceCode($rawProvPodCell) ?: null;
            $portRes = $this->masterLookup->resolvePort($indices['port'], $rawLocodeCell, $rawPelCell, $verifiedProv);
        }

        // Kesalahan master lookup -> HTTP 422
        if (($hasTransactionPeriod || $rawHsCell !== '' || $strictThrowAll) && $hsResult['status'] !== 'matched') {
            $kodeBermasalah = $rawHsCell !== '' ? $rawHsCell : '(Kosong)';
            throw new InvalidArgumentException("Baris {$rowNum}: Kode HS '{$kodeBermasalah}' tidak ditemukan pada Master HS8 resmi. Periksa kembali kode pada file Excel atau pastikan Master HS sudah diperbarui.");
        }
        if (($hasTransactionPeriod || $rawNgrCell !== '' || $rawNgrIsoCell !== '' || $strictThrowAll) && $countryResult['status'] !== 'matched') {
            $negErrKey = ($rawNgrCell !== '' ? $rawNgrCell : $rawNgrIsoCell) ?: '(Kosong)';
            throw new InvalidArgumentException("Baris {$rowNum}: Kode negara '{$negErrKey}' tidak ditemukan pada Master Negara. Periksa kembali kode pada file Excel atau pastikan Master Negara sudah diperbarui.");
        }
        if ($portRes !== null && $portRes['status'] !== 'matched') {
            throw new InvalidArgumentException("Baris {$rowNum}: " . ($portRes['reason'] ?? 'Pelabuhan tidak ditemukan di Master Pelabuhan.'));
        }

        $rawProvOrigCell = $cell($cols['provorig'] ?? null);
        $rawProvLegacyCell = $cell($cols['prov_legacy'] ?? null);
        $matchedPortId = ($portRes !== null && $portRes['status'] === 'matched') ? ($portRes['pelabuhan_id'] ?? null) : null;

        $regionRes = $this->masterLookup->resolveExcelRegion($indices['region'], $indices['port'], $jenisTransaksi, [
            'has_provpod_col' => ($cols['provpod'] ?? null) !== null,
            'has_prov_legacy_col' => ($cols['prov_legacy'] ?? null) !== null,
            'provorig_raw' => $rawProvOrigCell,
            'provpod_raw' => $rawProvPodCell,
            'provinsi_legacy_raw' => $rawProvLegacyCell,
            'pelabuhan_id' => $matchedPortId,
            'port_matched' => $portRes !== null,
        ]);

        $nilaiRawCell = ($cols['nilai'] ?? null) !== null && isset($rData[$cols['nilai']]) ? (string) $rData[$cols['nilai']] : null;
        $beratRawCell = ($cols['netto'] ?? null) !== null && isset($rData[$cols['netto']]) ? (string) $rData[$cols['netto']] : null;
        $nilaiParsed = DbfReaderService::parseSpreadsheetNumeric($nilaiRawCell, 6);
        $beratParsed = DbfReaderService::parseSpreadsheetNumeric($beratRawCell, 6);

        $rowErrs = [];
        if ($regionRes['status'] !== 'matched') {
            $rowErrs[] = $regionRes['reason'] ?? 'Wilayah asal komoditas (PROVORIG) tidak valid.';
        }

        if (($cols['bulan'] ?? null) === null || $rawBulanCell === '') {
            $rowErrs[] = 'Bulan transaksi kosong.';
        } elseif (!$isBulanValid) {
            $rowErrs[] = "Bulan transaksi tidak valid ('{$rawBulanCell}').";
        }

        if (($cols['tahun'] ?? null) === null || $rawTahunCell === '') {
            $rowErrs[] = 'Tahun transaksi kosong.';
        } elseif (!$isTahunValid) {
            $rowErrs[] = "Tahun transaksi tidak valid ('{$rawTahunCell}').";
        }

        if ($nilaiParsed['status'] === 'null') {
            $rowErrs[] = 'Nilai transaksi (FOB/CIF) kosong (null).';
        } elseif ($nilaiParsed['status'] === 'invalid' || bccomp((string) $nilaiParsed['value'], '0', 6) < 0) {
            $nilaiParsed['status'] = 'invalid';
            $nilaiParsed['value'] = null;
            $rowErrs[] = "Nilai transaksi tidak valid ('" . ($nilaiParsed['raw'] ?? '') . "').";
        }

        if ($beratParsed['status'] === 'null') {
            $rowErrs[] = 'Berat netto kosong (null).';
        } elseif ($beratParsed['status'] === 'invalid' || bccomp((string) $beratParsed['value'], '0', 6) < 0) {
            $beratParsed['status'] = 'invalid';
            $beratParsed['value'] = null;
            $rowErrs[] = "Berat netto tidak valid ('" . ($beratParsed['raw'] ?? '') . "').";
        }

        if ($strictThrowAll && !empty($rowErrs)) {
            throw new InvalidArgumentException("Baris {$rowNum}: " . implode('; ', $rowErrs));
        }

        return [
            'row_errors' => $rowErrs,
            'is_valid' => empty($rowErrs),
            'bulan' => $parsedBulan,
            'tahun' => $parsedTahun,
            'is_bulan_valid' => $isBulanValid,
            'is_tahun_valid' => $isTahunValid,
            'has_period' => $hasTransactionPeriod,
            'nilai_parsed' => $nilaiParsed,
            'berat_parsed' => $beratParsed,
            'hs_raw' => $rawHsCell,
            'hs_result' => $hsResult,
            'ngr_raw' => $rawNgrCell,
            'ngr_iso_raw' => $rawNgrIsoCell,
            'country_result' => $countryResult,
            'pel_raw' => $rawPelCell,
            'locode_raw' => $rawLocodeCell,
            'port_result' => $portRes,
            'provorig_raw' => $rawProvOrigCell,
            'region_result' => $regionRes,
            'uraian_raw' => $cell($cols['uraian'] ?? null),
        ];
    }

    /**
     * Memeriksa konflik periode batch aktif secara konsisten antara preview dan penyimpanan.
     *
     * @param array<int|string, array{tahun:int|string, bulan:int|string}> $periods
     */
    public function findConflictingBatchForPeriods(
        string $tipeSumber,
        string $jenisData,
        array $periods,
        ?int $excludeBatchId = null
    ): ?object {
        if (empty($periods)) {
            return null;
        }

        $normalizedPeriods = [];
        foreach ($periods as $p) {
            if (empty($p['tahun']) || empty($p['bulan'])) {
                continue;
            }
            $tStr = sprintf('%04d', (int) $p['tahun']);
            $bStr = sprintf('%02d', (int) $p['bulan']);
            $normalizedPeriods["{$tStr}-{$bStr}"] = ['tahun' => $tStr, 'bulan' => $bStr];
        }

        if (empty($normalizedPeriods)) {
            return null;
        }

        $normalizedTipeSumber = strtolower(trim($tipeSumber));
        $txTable = $normalizedTipeSumber === 'neraca' ? 'neraca_transactions' : 'distribusi_transactions';

        $query = DB::table('data_batches')
            ->where('tipe_sumber', $normalizedTipeSumber)
            ->whereRaw('LOWER(jenis_data) = ?', [strtolower(trim($jenisData))])
            ->whereNotIn('batch_id', function ($sub) {
                $sub->select('batch_id')->from('trash')->whereNull('restored_at');
            })
            ->where(function ($q) use ($normalizedPeriods, $txTable) {
                foreach ($normalizedPeriods as $p) {
                    $q->orWhere(function ($direct) use ($p) {
                        $direct->where('periode_tahun', $p['tahun'])->where('periode_bulan', $p['bulan']);
                    })->orWhereExists(function ($sub) use ($p, $txTable) {
                        $sub->select(DB::raw(1))
                            ->from("{$txTable} as dt")
                            ->whereColumn('dt.batch_id', 'data_batches.batch_id')
                            ->where('dt.tahun', $p['tahun'])
                            ->where('dt.bulan', $p['bulan']);
                    });
                }
            })
            ->orderByDesc('batch_id');

        if ($excludeBatchId !== null) {
            $query->where('batch_id', '!=', $excludeBatchId);
        }

        return $query->first();
    }

    /**
     * Memeriksa keamanan string XML berukuran kecil sebelum parsing SimpleXML.
     */
    public function parseSafeSimpleXml(string $xmlContent, string $errorMessage = 'Struktur XML Excel tidak valid.'): SimpleXMLElement
    {
        if (stripos($xmlContent, '<!DOCTYPE') !== false || stripos($xmlContent, '<!ENTITY') !== false) {
            throw new InvalidArgumentException('Dokumen XML memuat deklarasi DOCTYPE/ENTITY yang tidak diizinkan.');
        }

        $prevUseErrors = libxml_use_internal_errors(true);
        try {
            $xml = simplexml_load_string($xmlContent, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_NOERROR | LIBXML_NOWARNING);
            if ($xml === false) {
                throw new InvalidArgumentException($errorMessage);
            }

            return $xml;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);
        }
    }

    public function assertSafeZipLimits(ZipArchive $zip): void
    {
        $entryCount = $zip->numFiles;
        if ($entryCount <= 0 || $entryCount > self::MAX_ZIP_ENTRIES) {
            throw new InvalidArgumentException('Struktur arsip Excel tidak valid atau melebihi batas jumlah komponen yang diizinkan.');
        }

        $totalUncompressed = 0;
        for ($i = 0; $i < $entryCount; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false) {
                continue;
            }
            $entrySize = (int) ($stat['size'] ?? 0);
            if ($entrySize < 0 || $entrySize > self::MAX_ENTRY_BYTES) {
                throw new InvalidArgumentException('Ukuran konten XML di dalam berkas Excel melebihi batas aman.');
            }
            $totalUncompressed += $entrySize;
            if ($totalUncompressed > self::MAX_UNCOMPRESSED_BYTES) {
                throw new InvalidArgumentException('Total ukuran ekstraksi berkas Excel melebihi batas aman pemrosesan.');
            }
        }
    }

    public function readCheckedSmallZipXml(ZipArchive $zip, string $entryName): string
    {
        $stat = $zip->statName($entryName);
        if ($stat === false) {
            throw new InvalidArgumentException("Komponen wajib '{$entryName}' tidak ditemukan dalam berkas Excel.");
        }
        if ((int) ($stat['size'] ?? 0) > self::MAX_ENTRY_BYTES) {
            throw new InvalidArgumentException("Komponen '{$entryName}' melebihi batas ukuran aman.");
        }
        $content = $zip->getFromName($entryName);
        if ($content === false || $content === '') {
            throw new InvalidArgumentException("Komponen wajib '{$entryName}' rusak atau kosong.");
        }

        return $content;
    }

    public function normalizeAndValidateZipTarget(string $rawTarget): ?string
    {
        $target = str_replace('\\', '/', trim($rawTarget));
        if ($target === '') {
            return null;
        }

        if (str_contains($target, '..') || str_contains($target, ':')) {
            throw new InvalidArgumentException('Relasi worksheet Excel memuat path yang tidak aman.');
        }

        $clean = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/' . ltrim($target, './');
        if (str_contains($clean, '..') || !str_starts_with($clean, 'xl/')) {
            throw new InvalidArgumentException('Target worksheet berada di luar struktur workbook yang sah.');
        }

        return $clean;
    }

    /**
     * @return array<int, string>
     */
    private function loadSharedStringsStreaming(string $absZipPath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($absZipPath) !== true) {
            return [];
        }
        $hasSharedStrings = $zip->locateName('xl/sharedStrings.xml') !== false;
        $zip->close();

        if (!$hasSharedStrings) {
            return [];
        }

        $sharedStrings = [];
        $reader = $this->openZipEntryXmlReader($absZipPath, 'xl/sharedStrings.xml');

        try {
            while ($reader->read()) {
                $this->guardXmlReaderNode($reader);
                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->localName !== 'si') {
                    continue;
                }
                $siXml = $reader->readOuterXml();
                if ($siXml === '') {
                    $sharedStrings[] = '';
                    continue;
                }
                $item = $this->parseSafeSimpleXml($siXml, 'Struktur sharedStrings.xml tidak valid.');
                $text = '';
                foreach ($item->xpath('.//*[local-name()="t"]') ?: [] as $t) {
                    $text .= (string) $t;
                }
                $sharedStrings[] = $text;
            }
        } finally {
            $reader->close();
        }

        return $sharedStrings;
    }

    public function openZipEntryXmlReader(string $absZipPath, string $entryName): XMLReader
    {
        $uri = $this->buildZipEntryUri($absZipPath, $entryName);
        if ($uri !== null) {
            $prevUseErrors = libxml_use_internal_errors(true);
            $reader = XMLReader::open($uri, null, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_NOERROR | LIBXML_NOWARNING);
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);

            if ($reader instanceof XMLReader) {
                return $reader;
            }
        }

        // Fallback aman (misal bila path mengandung '#') dengan cek ukuran terlebih dahulu
        $zip = new ZipArchive();
        if ($zip->open($absZipPath) !== true) {
            throw new InvalidArgumentException('Gagal membuka berkas Excel (.xlsx).');
        }
        try {
            $content = $this->readCheckedSmallZipXml($zip, $entryName);
        } finally {
            $zip->close();
        }

        if (stripos($content, '<!DOCTYPE') !== false || stripos($content, '<!ENTITY') !== false) {
            throw new InvalidArgumentException('Komponen XML memuat deklarasi DOCTYPE/ENTITY yang tidak diizinkan.');
        }

        $reader = new XMLReader();
        $prevUseErrors = libxml_use_internal_errors(true);
        $opened = $reader->XML($content, null, LIBXML_NONET | LIBXML_NOCDATA | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prevUseErrors);

        if (!$opened) {
            throw new InvalidArgumentException('Gagal mem-parsing komponen XML berkas Excel.');
        }

        return $reader;
    }

    private function buildZipEntryUri(string $absZipPath, string $entryName): ?string
    {
        if (str_contains($absZipPath, '#') || str_contains($entryName, '#')) {
            return null;
        }

        return 'zip://' . $absZipPath . '#' . $entryName;
    }

    public function guardXmlReaderNode(XMLReader $reader): void
    {
        if ($reader->nodeType === XMLReader::DOC_TYPE || $reader->nodeType === XMLReader::ENTITY) {
            throw new InvalidArgumentException('Dokumen XML memuat deklarasi DOCTYPE/ENTITY yang tidak diizinkan.');
        }
    }

    /**
     * @param array<int, string> $sharedStrings
     * @return array<string, string>
     */
    private function extractRowCells(SimpleXMLElement $rowElem, array $sharedStrings): array
    {
        $rowData = [];
        $nextColIdx = 1;

        foreach ($rowElem->c as $cell) {
            $ref = (string) ($cell['r'] ?? '');
            if ($ref !== '' && preg_match('/^([A-Z]+)/i', $ref, $m)) {
                $col = strtoupper($m[1]);
                $nextColIdx = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($col) + 1;
            } else {
                $col = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($nextColIdx);
                $nextColIdx++;
            }

            $rowData[$col] = trim($this->extractCellText($cell, $sharedStrings));
        }

        return $rowData;
    }

    /**
     * @param array<int, string> $sharedStrings
     */
    private function extractCellText(SimpleXMLElement $cell, array $sharedStrings): string
    {
        $cellType = (string) ($cell['t'] ?? '');
        if ($cellType === 's') {
            $idx = (int) ($cell->v ?? 0);
            return (string) ($sharedStrings[$idx] ?? '');
        }
        if ($cellType === 'inlineStr') {
            if (isset($cell->is->t)) {
                return (string) $cell->is->t;
            }
            $inlineText = '';
            foreach ($cell->xpath('.//*[local-name()="t"]') ?: [] as $t) {
                $inlineText .= (string) $t;
            }
            return $inlineText;
        }
        if ($cellType === 'b') {
            return ((string) ($cell->v ?? '')) === '1' ? '1' : '0';
        }

        // Nilai cached formula (<f>...<v>...</v>) dan angka/teks langsung tersedia di <v>
        return (string) ($cell->v ?? '');
    }
}
