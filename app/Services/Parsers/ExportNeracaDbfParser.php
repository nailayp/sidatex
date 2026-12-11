<?php

namespace App\Services\Parsers;

use App\Services\Contracts\DbfParserInterface;
use App\Services\DbfReaderService;
use Exception;
use Generator;

/**
 * Parser khusus berkas DBF Ekspor Neraca (PROVORIG-based / Asal Produsen Komoditas Riau).
 * Mendukung 2 variasi header BPS resmi:
 * - Format v1 (Jan–Mei 2026): YEAR, MTH, KODE_HS, HS2, PEL_MUAT, PROVPOD,   PROVORIG, NGRTUJUAN, NEGARA, PELABUHAN, NETTO, FOB, KETERANGAN
 * - Format v2 (Jun 2026+):    YEAR, MTH, KODE_HS, HS2, PEL_MUAT, PROVORIG2, PROVORIG, NGRTUJUAN, NEGARA, PELABUHAN, NETTO, FOB, KETERANGAN
 * Tabel Target: `neraca_transactions`.
 *
 * Perbedaan Domain vs Distribusi:
 * - PROVORIG adalah kode kab/kota asal barang (4 digit, misal 1471, 1405, 1473).
 * - PROVORIG2 (v2) atau PROVPOD (v1) adalah kode provinsi asal Riau (2 digit, '14').
 * - PEL_MUAT dapat berada di luar provinsi Riau (misal: IDCGK Bandara Soekarno-Hatta Jakarta atau IDTPP Tanjung Priok).
 * - Transaksi Neraca mendukung kode HS unmapped (hs_code_raw disimpan, hs_id nullable, mapping_status = 'unmapped').
 */
class ExportNeracaDbfParser implements DbfParserInterface
{
    protected DbfReaderService $dbfReader;

    public function __construct(DbfReaderService $dbfReader)
    {
        $this->dbfReader = $dbfReader;
    }

    /**
     * {@inheritdoc}
     */
    public function inspect(string $filePath, ?string $originalFilename = null): array
    {
        if (!$this->dbfReader->isDbf($filePath)) {
            throw new Exception("Berkas bukan format DBF (dBase III) yang valid.");
        }

        $meta = $this->dbfReader->getHeader($filePath);
        $fields = array_keys($meta['fields']);

        $required = ['YEAR', 'MTH', 'KODE_HS', 'PEL_MUAT', 'PROVORIG', 'NGRTUJUAN', 'NETTO', 'FOB'];
        $missing = array_diff($required, $fields);

        if (!empty($missing)) {
            throw new Exception("Struktur berkas Ekspor Neraca tidak valid. Kolom wajib tidak ditemukan: " . implode(', ', $missing));
        }

        $hasProvOrig2 = in_array('PROVORIG2', $fields, true);
        $hasProvPod = in_array('PROVPOD', $fields, true);
        if (!$hasProvOrig2 && !$hasProvPod) {
            throw new Exception("Struktur berkas Ekspor Neraca tidak valid. Kolom wajib wilayah provinsi (PROVORIG2 atau PROVPOD) tidak ditemukan.");
        }

        $schemaVariant = $hasProvOrig2 ? 'provorig2_v2' : 'provpod_v1';

        $firstRows = iterator_to_array($this->parseStream($filePath, 5, 0, $originalFilename));
        $tahun = null;
        $bulan = null;

        if (!empty($firstRows)) {
            $tahun = $firstRows[0]['tahun'];
            $bulan = $firstRows[0]['bulan'];
        }

        if (!$tahun || !$bulan) {
            if ($originalFilename && preg_match('/(?:^|[^0-9])([123]\d)(0[1-9]|1[0-2])(?=[^0-9]|$)/', pathinfo(basename($originalFilename), PATHINFO_FILENAME), $matches)) {
                $tahun = 2000 + (int) $matches[1];
                $bulan = (int) $matches[2];
            }
        }

        if (!$tahun || !$bulan) {
            throw new Exception("Periode transaksi (tahun dan bulan) tidak dapat dideteksi dari berkas Ekspor Neraca.");
        }

        return [
            'format' => 'DBF',
            'modul' => 'neraca',
            'jenis_transaksi' => 'ekspor',
            'schema_variant' => $schemaVariant,
            'tahun' => $tahun,
            'bulan' => $bulan,
            'total_baris' => $meta['num_records'],
            'fields' => $fields,
            'sample_rows' => $firstRows,
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function parseStream(string $filePath, ?int $limit = null, int $offset = 0, ?string $originalFilename = null): Generator
    {
        foreach ($this->dbfReader->streamRecords($filePath, $limit, $offset, true) as $row) {
            $hsRaw = trim((string)($row['KODE_HS'] ?? ''));
            $hsCode = str_pad(preg_replace('/[^0-9]/', '', $hsRaw), 8, '0', STR_PAD_LEFT);

            $tahun = (int)($row['YEAR'] ?? 0);
            $bulan = (int)($row['MTH'] ?? 0);

            // Kolom pelabuhan muat (bisa di luar Riau) & negara disimpan sebagai string
            $pelabuhanBps = trim((string)($row['PELABUHAN'] ?? ''));
            $pelabuhanLocode = trim((string)($row['PEL_MUAT'] ?? ''));
            $negaraKode = trim((string)($row['NEGARA'] ?? ''));
            $negaraIso = trim((string)($row['NGRTUJUAN'] ?? ''));

            // Wilayah Neraca Ekspor (pertahankan nilai aktual tanpa mengisi nilai perkiraan):
            // Format v2 (Jun 2026+): PROVORIG2 = kode provinsi (14), PROVORIG = kode kab/kota asal (misal 1471)
            // Format v1 (Jan–Mei 2026): PROVPOD = kode provinsi (14), PROVORIG = kode kab/kota asal (misal 1471)
            $hasProvOrig2 = array_key_exists('PROVORIG2', $row);
            $hasProvPod = array_key_exists('PROVPOD', $row);
            $provOrig2 = $hasProvOrig2 ? trim((string)$row['PROVORIG2']) : null;
            $provPod = $hasProvPod ? trim((string)$row['PROVPOD']) : null;
            $provOrig = trim((string)($row['PROVORIG'] ?? ''));

            $schemaVariant = $hasProvOrig2 ? 'provorig2_v2' : ($hasProvPod ? 'provpod_v1' : 'unknown');
            $provinsiCode = $hasProvOrig2 ? $provOrig2 : $provPod;

            $kategoriBarang = trim((string)($row['KETERANGAN'] ?? 'NonMigas'));

            // Presisi numerik mutlak: bedakan 0 asli, null/kosong, dan nilai gagal diproses
            $nettoParsed = DbfReaderService::parseNullableDecimal($row['NETTO'] ?? null, 6);
            $fobParsed = DbfReaderService::parseNullableDecimal($row['FOB'] ?? null, 6);
            $nettoKg = ($nettoParsed['status'] === 'ok') ? $nettoParsed['value'] : ($nettoParsed['status'] === 'invalid' ? $nettoParsed['raw'] : null);
            $fobUsd = ($fobParsed['status'] === 'ok') ? $fobParsed['value'] : ($fobParsed['status'] === 'invalid' ? $fobParsed['raw'] : null);

            yield [
                'raw' => $row,
                'schema_variant' => $schemaVariant,
                'hs_code_raw' => $hsRaw,
                'hs_code' => $hsCode,
                'hs2' => substr($hsCode, 0, 2),
                'tahun' => $tahun,
                'bulan' => $bulan,
                'pelabuhan_bps' => $pelabuhanBps,
                'pelabuhan_locode' => $pelabuhanLocode,
                'negara_kode' => $negaraKode,
                'negara_iso' => $negaraIso,
                'provinsi_id_code' => $provinsiCode,
                'kabkota_code' => $provOrig,
                'provorig' => $provOrig,
                'provorig2' => $provOrig2,
                'provpod' => $provPod,
                'kategori_barang' => $kategoriBarang,
                'berat_kg' => $nettoKg,
                'nilai_usd' => $fobUsd,
                'berat_status' => $nettoParsed['status'],
                'nilai_status' => $fobParsed['status'],
                'jenis_transaksi' => 'ekspor',
                'tipe_sumber' => 'neraca',
                'kode_kppbc' => null, // Ekspor tidak memiliki kolom KPPBC
                'nama_kppbc' => null,
            ];
        }
    }

    /**
     * Memvalidasi wilayah asal komoditas pada satu baris Ekspor Neraca (PROVORIG-based Riau).
     * Pada arsip BPS tahun 2025, kolom PROVORIG2 dapat terisi kode provinsi pelabuhan muat
     * (2 digit awal PELABUHAN, mis. 31 untuk IDCGK) selama PROVORIG berawalan 14 (Riau).
     *
     * @param array<string, mixed> $row
     * @param array<string, string> $masterWilayahBps
     * @return array<int, string>
     */
    public static function validateOriginRegionRow(array $row, array $masterWilayahBps): array
    {
        $errors = [];
        $provOrig = trim((string) ($row['provorig'] ?? ($row['kabkota_code'] ?? '')));
        $bpsPortCode = trim((string) ($row['pelabuhan_bps'] ?? ''));

        if (array_key_exists('provorig2', $row) && $row['provorig2'] !== null) {
            $provOrig2 = trim((string) $row['provorig2']);
            $isPortProvinceAlias = (
                $provOrig2 !== ''
                && $bpsPortCode !== ''
                && strlen($bpsPortCode) >= 2
                && substr($bpsPortCode, 0, 2) === $provOrig2
                && str_starts_with($provOrig, '14')
            );
            if ($provOrig2 === '' || ($provOrig2 !== '14' && !$isPortProvinceAlias)) {
                $errors[] = "PROVORIG2 '{$provOrig2}' bukan provinsi asal barang Riau (14).";
            }
        } elseif (array_key_exists('provpod', $row) && $row['provpod'] !== null) {
            $provPod = trim((string) $row['provpod']);
            if ($provPod === '' || $provPod !== '14') {
                $errors[] = "PROVPOD '{$provPod}' bukan provinsi wilayah Riau (14).";
            }
        } else {
            $errors[] = "Kolom wilayah provinsi (PROVORIG2 / PROVPOD) tidak ditemukan pada transaksi Ekspor Neraca.";
        }

        if ($provOrig === '') {
            $errors[] = "Kode Kab/Kota asal komoditas (PROVORIG) kosong pada transaksi Ekspor Neraca.";
        } elseif (!isset($masterWilayahBps[$provOrig])) {
            $errors[] = "Kab/Kota produsen '{$provOrig}' belum terdaftar di Master Wilayah.";
        } elseif (!str_starts_with($provOrig, '14')) {
            $errors[] = "PROVORIG '{$provOrig}' bukan kabupaten/kota asal barang Provinsi Riau (14).";
        }

        return $errors;
    }
}
