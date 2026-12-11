<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use XMLReader;
use ZipArchive;
use SimpleXMLElement;

class ExcelTransactionParser
{
    protected MasterLookupService $masterLookup;

    public function __construct(?MasterLookupService $masterLookup = null)
    {
        $this->masterLookup = $masterLookup ?? app(MasterLookupService::class);
    }

    /**
     * Memproses file Excel dan menyimpan baris transaksi ke tabel transactions.
     * Mengembalikan jumlah baris transaksi yang berhasil disimpan.
     */
    public function parseAndInsert(string $filePath, int $batchId, string $jenisTransaksi): int
    {
        if (!file_exists($filePath)) {
            throw new \Exception("File Excel tidak ditemukan pada path: {$filePath}");
        }

        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new \Exception("Gagal membuka file Excel (.xlsx).");
        }

        // 1. Preload data master terpusat ke memori (anti N+1)
        $hsIndex = $this->masterLookup->buildHsIndex();
        $countryIndex = $this->masterLookup->buildCountryIndex();
        $portIndex = $this->masterLookup->buildPortIndex();

        $masterProvinsiMap = [];
        foreach (DB::table('master_provinsi')->select('provinsi_id', 'kode_provinsi')->get() as $p) {
            $code = trim($p->kode_provinsi);
            $masterProvinsiMap[$code] = $p->provinsi_id;
            $masterProvinsiMap[str_pad($code, 2, '0', STR_PAD_LEFT)] = $p->provinsi_id;
        }
        $defaultProvinsiId = $masterProvinsiMap['14'] ?? (!empty($masterProvinsiMap) ? reset($masterProvinsiMap) : 4);

        $masterKabkotaMap = [];
        foreach (DB::table('master_kabkota')->select('kabkota_id', 'kode_kabkota', 'nama_kabkota')->get() as $k) {
            $masterKabkotaMap[trim($k->kode_kabkota)] = $k->kabkota_id;
            $cleanName = mb_strtolower(trim(preg_replace('/^(Kabupaten|Kab\.|Kota)\s*/i', '', $k->nama_kabkota)));
            $masterKabkotaMap[$cleanName] = $k->kabkota_id;
        }

        // 2. Baca daftar sheet dari xl/workbook.xml & relasi
        $wbXml = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if (!$wbXml || !$relsXml) {
            $zip->close();
            throw new \Exception("Struktur workbook Excel tidak valid.");
        }

        $wb = simplexml_load_string($wbXml);
        $rels = simplexml_load_string($relsXml);

        $relMap = [];
        foreach ($rels->Relationship as $r) {
            $relMap[(string)$r['Id']] = (string)$r['Target'];
        }

        $sheetMap = [];
        foreach ($wb->sheets->sheet as $s) {
            $name = (string)$s['name'];
            $rid = (string)$s->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            if (isset($relMap[$rid])) {
                $target = $relMap[$rid];
                $sheetMap[$name] = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/' . $target;
            }
        }

        // Tentukan sheet yang dituju
        $targetSheetPath = null;
        $sheetPriority = $jenisTransaksi === 'Impor'
            ? ['Impor', 'Import', 'RawDataImpor', 'Raw_Data_Impor', 'DataImpor', 'Data_Impor', 'RawData', 'Sheet1']
            : ['Ekspor', 'Export', 'RawDataEkspor', 'Raw_Data_Ekspor', 'DataEkspor', 'Data_Ekspor', 'RawData', 'Sheet1'];

        // 1. Coba pencarian persis dari daftar prioritas
        foreach ($sheetPriority as $sName) {
            if (isset($sheetMap[$sName])) {
                $targetSheetPath = $sheetMap[$sName];
                break;
            }
        }

        // 2. Coba pencarian case-insensitive atau parsial
        if (!$targetSheetPath) {
            $targetKeyword = strtolower($jenisTransaksi);
            $altKeyword = $jenisTransaksi === 'Impor' ? 'import' : 'export';

            foreach ($sheetMap as $sName => $sPath) {
                $cleanName = strtolower(trim($sName));
                if (str_contains($cleanName, $targetKeyword) || str_contains($cleanName, $altKeyword)) {
                    $targetSheetPath = $sPath;
                    break;
                }
            }
        }

        // 3. Fallback jika hanya ada 1 sheet di workbook
        if (!$targetSheetPath && count($sheetMap) === 1) {
            $targetSheetPath = reset($sheetMap);
        }

        if (!$targetSheetPath || $zip->locateName($targetSheetPath) === false) {
            $availableList = !empty($sheetMap) ? implode(', ', array_keys($sheetMap)) : 'Kosong / Tidak Ada Sheet';
            $zip->close();
            throw new \Exception("Worksheet untuk data {$jenisTransaksi} tidak ditemukan. Sheet yang tersedia: [{$availableList}]. Silakan periksa file Excel yang dipilih.");
        }

        // 3. Baca shared strings
        $sharedStrings = [];
        if ($zip->locateName('xl/sharedStrings.xml') !== false) {
            $reader = new XMLReader();
            $reader->XML($zip->getFromName('xl/sharedStrings.xml'));
            while ($reader->read()) {
                if ($reader->nodeType === XMLReader::ELEMENT && $reader->localName === 'si') {
                    $item = simplexml_load_string($reader->readOuterXML());
                    $text = '';
                    foreach ($item->xpath('.//*[local-name()="t"]') as $t) {
                        $text .= (string)$t;
                    }
                    $sharedStrings[] = $text;
                }
            }
            $reader->close();
        }

        // 4. Baca sheet XML secara streaming
        $xml = new XMLReader();
        $xml->XML($zip->getFromName($targetSheetPath));

        $colMap = []; // 'BULAN' => 'B', dst.
        $chunk = [];
        $totalInserted = 0;
        $now = now();

        while ($xml->read()) {
            if ($xml->nodeType !== XMLReader::ELEMENT || $xml->localName !== 'row') {
                continue;
            }

            $rowElem = simplexml_load_string($xml->readOuterXML());
            $rowNum = (int)$rowElem['r'];

            // Baris 1: Header kolom
            if ($rowNum === 1) {
                foreach ($rowElem->c as $cell) {
                    $ref = (string)$cell['r'];
                    preg_match('/^[A-Z]+/', $ref, $m);
                    $col = $m[0] ?? '';
                    $val = $this->extractCellText($cell, $sharedStrings);
                    $headerClean = strtoupper(trim($val));
                    $colMap[$headerClean] = $col;
                }
                continue;
            }

            // Ambil data baris (pertahankan sel teks/inlineStr agar leading zero tidak hilang)
            $rowData = [];
            foreach ($rowElem->c as $cell) {
                $ref = (string)$cell['r'];
                preg_match('/^[A-Z]+/', $ref, $m);
                $col = $m[0] ?? '';
                $rowData[$col] = trim($this->extractCellText($cell, $sharedStrings));
            }

            // Helper untuk mengambil nilai berdasarkan variasi nama header
            $getVal = function(array $headers) use ($colMap, $rowData) {
                foreach ($headers as $h) {
                    if (isset($colMap[$h]) && isset($rowData[$colMap[$h]]) && $rowData[$colMap[$h]] !== '') {
                        return $rowData[$colMap[$h]];
                    }
                }
                return null;
            };

            // Parse Bulan (mendukung angka, nama bulan ID/EN, tanggal, & serial date Excel)
            $bulanRaw = $getVal(['BULAN', 'BLN', 'MONTH']);
            if ($bulanRaw === null) continue;

            $bulan = DbfReaderService::parseSpreadsheetMonth($bulanRaw);
            if (!$bulan || $bulan < 1 || $bulan > 12) continue;

            // Parse Tahun (mendukung 2/4 digit, tanggal, & serial date Excel)
            $tahunRaw = $getVal(['TAHUN', 'THN', 'YEAR']);
            if ($tahunRaw === null) continue;
            $tahun = DbfReaderService::parseSpreadsheetYear($tahunRaw);
            if (!$tahun || $tahun < 2000) continue;

            // Parse Nilai FOB / CIF (presisi string desimal tanpa null -> 0 diam-diam)
            $nilaiRaw = $getVal(['FOB (US$)', 'CIF (US$)', 'NILAI', 'FOB', 'CIF', 'VAL', 'VALUE']);
            $nilai = $this->parseDecimalString($nilaiRaw);
            if ($nilai === null) {
                $xml->close();
                $zip->close();
                $rawInfo = ($nilaiRaw === null || trim((string) $nilaiRaw) === '') ? '(Kosong/Null)' : $nilaiRaw;
                throw new \Exception("Baris {$rowNum}: Nilai transaksi (FOB/CIF) tidak valid atau kosong: '{$rawInfo}'.");
            }

            // Parse Berat Netto (presisi string desimal tanpa null -> 0 diam-diam)
            $beratRaw = $getVal(['NETTO (KG)', 'BERAT', 'NETTO', 'WEIGHT']);
            $berat = $this->parseDecimalString($beratRaw);
            if ($berat === null) {
                $xml->close();
                $zip->close();
                $rawInfo = ($beratRaw === null || trim((string) $beratRaw) === '') ? '(Kosong/Null)' : $beratRaw;
                throw new \Exception("Baris {$rowNum}: Berat netto tidak valid atau kosong: '{$rawInfo}'.");
            }

            // Parse HS Code -> hs_id (Wajib terdaftar di Master HS8 resmi non-placeholder, pertahankan nol di depan)
            $hsRaw = $getVal(['KODE HS', 'HS', 'HS_CODE', 'KODEHS']);
            $hsClean = $hsRaw ? preg_replace('/[^0-9]/', '', (string) $hsRaw) : '';
            $hsCandidate = strlen($hsClean) > 8 ? substr($hsClean, 0, 8) : $hsClean;
            $hsResult = $this->masterLookup->resolveHs($hsIndex, $hsCandidate);
            $hsId = $hsResult['hs_id'];

            if ($hsResult['status'] !== 'matched') {
                $xml->close();
                $zip->close();
                $kodeBermasalah = $hsRaw ?: '(Kosong)';
                throw new \Exception("Baris {$rowNum}: Kode HS '{$kodeBermasalah}' tidak ditemukan pada Master HS8 resmi. Periksa kembali kode pada file Excel atau pastikan Master HS sudah diperbarui.");
            }

            // Parse Negara -> negara_id (Wajib terdaftar di Master Negara: BPS utama, fallback kode_2 ISO2)
            $negaraRaw = $getVal(['KODE_NGR', 'NEGARA', 'KODE_NEGARA', 'NGR']);
            $negaraIsoRaw = $getVal(['NGRTUJUAN', 'NEG_ASAL', 'ISO2', 'KODE_2']);
            $negaraClean = $negaraRaw ? trim((string) $negaraRaw) : '';
            $negaraBpsArg = preg_match('/^[A-Za-z]{2}$/', $negaraClean) ? '' : $negaraClean;
            $negaraIsoArg = $negaraIsoRaw ? trim((string) $negaraIsoRaw) : (preg_match('/^[A-Za-z]{2}$/', $negaraClean) ? $negaraClean : null);
            $countryResult = $this->masterLookup->resolveCountry($countryIndex, $negaraBpsArg, $negaraIsoArg, true);
            $negaraId = $countryResult['negara_id'];

            if ($countryResult['status'] !== 'matched') {
                $xml->close();
                $zip->close();
                $kodeBermasalah = $negaraRaw ?: ($negaraIsoArg ?: '(Kosong)');
                throw new \Exception("Baris {$rowNum}: Kode negara '{$kodeBermasalah}' tidak ditemukan pada Master Negara. Periksa kembali kode pada file Excel atau pastikan Master Negara sudah diperbarui.");
            }

            // Parse Provinsi -> provinsi_id
            $provRaw = $getVal(['PROVORIG', 'PROPINSI', 'PROVINSI', 'PROPASAL', 'PROV']);
            $provClean = $provRaw ? trim($provRaw) : '';
            $provinsiId = $defaultProvinsiId;
            if ($provClean !== '') {
                $provinsiId = $masterProvinsiMap[$provClean] 
                           ?? $masterProvinsiMap[str_pad($provClean, 2, '0', STR_PAD_LEFT)] 
                           ?? $defaultProvinsiId;
            }

            // Parse Kabkota (opsional) -> kabkota_id
            $kabRaw = $getVal(['KABUPATEN/KOTA', 'KABKOTA', 'KODE_KABKOTA', 'KAB']);
            $kabkotaId = null;
            if ($kabRaw !== null && $kabRaw !== '') {
                $kabClean = trim($kabRaw);
                $kabName = mb_strtolower(preg_replace('/^(Kabupaten|Kab\.|Kota)\s*/i', '', $kabClean));
                $kabkotaId = $masterKabkotaMap[$kabClean] 
                          ?? $masterKabkotaMap[$kabName] 
                          ?? null;
            }

            // Parse Pelabuhan (opsional pada Excel umum, tolak kandidat ambigu)
            $pelRaw = $getVal(['PELABUHAN', 'KODE_PELABUHAN', 'PORT']);
            $locodeRaw = $getVal(['PEL_MUAT', 'PEL_BONG', 'UN_LOCODE', 'ID_PEL']);
            $provPodRaw = $getVal(['PROVPOD', 'KD_PROV', 'PROV_PEL']);
            $pelabuhanId = null;
            if (($pelRaw !== null && trim((string) $pelRaw) !== '') || ($locodeRaw !== null && trim((string) $locodeRaw) !== '')) {
                $verifiedProv = $this->masterLookup->normalizeProvinceCode($provPodRaw) ?: null;
                $portResult = $this->masterLookup->resolvePort($portIndex, $locodeRaw, $pelRaw, $verifiedProv);
                if ($portResult['status'] === 'ambiguous') {
                    $xml->close();
                    $zip->close();
                    throw new \Exception("Baris {$rowNum}: " . ($portResult['reason'] ?? 'Pelabuhan ambigu di Master Pelabuhan.'));
                }
                $pelabuhanId = $portResult['pelabuhan_id'];
            }

            // Siapkan row transaksi (kode bulan 2 digit dan kode tahun 4 digit sebagai string)
            $chunk[] = [
                'batch_id' => $batchId,
                'hs_id' => $hsId,
                'negara_id' => $negaraId,
                'provinsi_id' => $provinsiId,
                'kabkota_id' => $kabkotaId,
                'pelabuhan_id' => $pelabuhanId,
                'jenis_transaksi' => $jenisTransaksi,
                'bulan' => sprintf('%02d', $bulan),
                'tahun' => sprintf('%04d', $tahun),
                'berat' => $berat,
                'nilai' => $nilai,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            // Bulk insert setiap 1000 baris
            if (count($chunk) >= 1000) {
                DB::table('distribusi_transactions')->insert($chunk);
                $totalInserted += count($chunk);
                $chunk = [];
            }
        }

        // Insert sisa baris
        if (!empty($chunk)) {
            DB::table('distribusi_transactions')->insert($chunk);
            $totalInserted += count($chunk);
            $chunk = [];
        }

        $xml->close();
        $zip->close();

        return $totalInserted;
    }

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

        return (string) ($cell->v ?? '');
    }

    private function parseDecimalString(?string $value): ?string
    {
        $parsed = DbfReaderService::parseSpreadsheetNumeric($value, 6);
        if ($parsed['status'] === 'ok' && $parsed['value'] !== null && bccomp($parsed['value'], '0', 6) >= 0) {
            return $parsed['value'];
        }

        return null;
    }
}
