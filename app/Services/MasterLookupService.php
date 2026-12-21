<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Service terpusat untuk resolusi master data SIDATEX (Pelabuhan, Negara, dan HS8).
 * Menggantikan lookup ad-hoc di validator, ingestion, dan controller dengan aturan
 * deterministik yang menjaga akurasi metodologi Distribusi vs Neraca serta anti N+1.
 */
class MasterLookupService
{
    public function normalizeLocode(?string $locode): string
    {
        return strtoupper(trim((string) ($locode ?? '')));
    }

    public function normalizePortCode(?string $code): string
    {
        $trimmed = trim((string) ($code ?? ''));
        if ($trimmed === '') {
            return '';
        }

        // Pertahankan titik dan akhiran (misalnya 14243.a, 14278.a) sambil menormalkan huruf akhiran.
        return strtolower($trimmed);
    }

    public function normalizeProvinceCode(?string $provinsiCode): string
    {
        $trimmed = trim((string) ($provinsiCode ?? ''));
        if ($trimmed === '') {
            return '';
        }

        if (ctype_digit($trimmed) && strlen($trimmed) === 1) {
            return str_pad($trimmed, 2, '0', STR_PAD_LEFT);
        }

        return $trimmed;
    }

    public function normalizeCountryBpsCode(?string $bpsCode): string
    {
        return trim((string) ($bpsCode ?? ''));
    }

    public function normalizeCountryIso2(?string $iso2): string
    {
        return strtoupper(trim((string) ($iso2 ?? '')));
    }

    public function normalizeHsCode(?string $hsCode): string
    {
        // Pertahankan string agar nol di depan (leading zero) tidak pernah hilang.
        return trim((string) ($hsCode ?? ''));
    }

    /**
     * Menentukan provinsi pelabuhan terverifikasi berdasarkan metodologi sumber & jenis transaksi.
     *
     * - Distribusi Ekspor: menggunakan PROVPOD.
     * - Distribusi Impor: menggunakan KD_PROV (tersimpan di field kd_prov / provpod dari parser).
     * - Neraca (Ekspor/Impor): TIDAK PERNAH menggunakan PROVPOD, PROVORIG2, atau PROV_KPPBC.
     */
    public function resolveVerifiedPortProvince(string $sourceType, string $transactionType, array $row): ?string
    {
        $source = strtolower(trim($sourceType));
        $trans = strtolower(trim($transactionType));

        if ($source !== 'distribusi') {
            return null;
        }

        if ($trans === 'ekspor') {
            $prov = $this->normalizeProvinceCode($row['provpod'] ?? ($row['raw']['PROVPOD'] ?? null));
            return $prov !== '' ? $prov : null;
        }

        if ($trans === 'impor') {
            $prov = $this->normalizeProvinceCode(
                $row['kd_prov'] ?? ($row['raw']['KD_PROV'] ?? ($row['provpod'] ?? null))
            );
            return $prov !== '' ? $prov : null;
        }

        return null;
    }

    /**
     * Memuat seluruh index master pelabuhan ke memori sekali per proses.
     */
    public function buildPortIndex(): array
    {
        $columns = Schema::getColumnListing('master_pelabuhan');
        $hasStage1Cols = in_array('kode_bps_5', $columns, true)
            && in_array('kode_bps_3', $columns, true)
            && in_array('kode_provinsi', $columns, true);

        $kabProvMap = DB::table('master_kabkota')
            ->join('master_provinsi', 'master_kabkota.provinsi_id', '=', 'master_provinsi.provinsi_id')
            ->pluck('master_provinsi.kode_provinsi', 'master_kabkota.kabkota_id')
            ->toArray();

        $selectCols = ['pelabuhan_id', 'kabkota_id', 'kode_pelabuhan', 'nama_pelabuhan', 'un_locode'];
        if ($hasStage1Cols) {
            $selectCols = array_merge($selectCols, ['kode_provinsi', 'kode_bps_5', 'kode_bps_3', 'moda']);
        }

        $ports = DB::table('master_pelabuhan')->select($selectCols)->get();

        $byLocode = [];
        $byBps5 = [];
        $byProvAndBps3 = [];
        $byId = [];

        foreach ($ports as $port) {
            $portId = (int) $port->pelabuhan_id;
            $locode = $this->normalizeLocode($port->un_locode ?? null);
            $kodePel = $this->normalizePortCode($port->kode_pelabuhan ?? null);

            $provCode = $this->normalizeProvinceCode(
                ($hasStage1Cols ? ($port->kode_provinsi ?? null) : null)
                ?? ($port->kabkota_id !== null ? ($kabProvMap[$port->kabkota_id] ?? null) : null)
            );

            $bps5 = $hasStage1Cols ? $this->normalizePortCode($port->kode_bps_5 ?? null) : '';
            if ($bps5 === '' && $kodePel !== '' && preg_match('/^\d{5}(?:\.[a-z0-9]+)?$/i', $kodePel)) {
                $bps5 = $kodePel;
            }

            $bps3 = $hasStage1Cols ? $this->normalizePortCode($port->kode_bps_3 ?? null) : '';
            if ($bps3 === '') {
                if ($kodePel !== '' && preg_match('/^\d{3}(?:\.[a-z0-9]+)?$/i', $kodePel)) {
                    $bps3 = $kodePel;
                } elseif ($bps5 !== '' && preg_match('/^\d{5}(?:\.[a-z0-9]+)?$/i', $bps5)) {
                    $bps3 = substr($bps5, 2);
                }
            }

            $entry = (object) [
                'pelabuhan_id' => $portId,
                'kabkota_id' => $port->kabkota_id !== null ? (int) $port->kabkota_id : null,
                'kode_provinsi' => $provCode !== '' ? $provCode : null,
                'kode_pelabuhan' => $port->kode_pelabuhan,
                'kode_bps_5' => $bps5 !== '' ? $bps5 : null,
                'kode_bps_3' => $bps3 !== '' ? $bps3 : null,
                'un_locode' => $locode !== '' ? $locode : null,
                'nama_pelabuhan' => $port->nama_pelabuhan,
                'moda' => $hasStage1Cols ? ($port->moda ?? null) : null,
            ];

            $byId[$portId] = $entry;

            if ($locode !== '') {
                $byLocode[$locode][$portId] = $entry;
            }

            if ($bps5 !== '') {
                $byBps5[$bps5][$portId] = $entry;
            }

            if ($provCode !== '' && $bps3 !== '') {
                $byProvAndBps3[$provCode][$bps3][$portId] = $entry;
            }
        }

        return [
            'by_locode' => $byLocode,
            'by_bps5' => $byBps5,
            'by_prov_bps3' => $byProvAndBps3,
            'by_id' => $byId,
        ];
    }

    /**
     * Resolusi pelabuhan deterministik sesuai prioritas final Tahap 2:
     * 1. Exact UN/LOCODE jika terisi (jika tidak ketemu -> not_found, dilarang fallback).
     * 2. Exact kode BPS 5 digit (pertahankan akhiran seperti 14243.a).
     * 3. Fallback kode BPS 3 digit HANYA jika provinsi terverifikasi dan hasil tunggal.
     */
    public function resolvePort(
        array $portIndex,
        ?string $locode,
        ?string $bpsCode,
        ?string $verifiedProvinsi = null
    ): array {
        $locodeNorm = $this->normalizeLocode($locode);
        $bpsRaw = trim((string) ($bpsCode ?? ''));
        $bpsNorm = $this->normalizePortCode($bpsRaw);
        $provNorm = $this->normalizeProvinceCode($verifiedProvinsi);

        if ($locodeNorm !== '') {
            $candidates = array_values($portIndex['by_locode'][$locodeNorm] ?? []);

            if (count($candidates) === 1) {
                return $this->matchedPortResult($candidates[0], 'un_locode');
            }

            if (count($candidates) > 1) {
                return $this->ambiguousPortResult(
                    $candidates,
                    'un_locode',
                    "UN/LOCODE '{$locodeNorm}' ambigu (" . count($candidates) . ' kandidat ditemukan).'
                );
            }

            return $this->notFoundPortResult(
                "UN/LOCODE '{$locodeNorm}' tidak ditemukan di Master Pelabuhan (tanpa fallback)."
            );
        }

        if ($bpsNorm === '') {
            return $this->notFoundPortResult('Kode pelabuhan dan UN/LOCODE kosong.');
        }

        $bps5Candidates = array_values($portIndex['by_bps5'][$bpsNorm] ?? []);
        if (count($bps5Candidates) === 1) {
            return $this->matchedPortResult($bps5Candidates[0], 'kode_bps_5');
        }

        if (count($bps5Candidates) > 1) {
            return $this->ambiguousPortResult(
                $bps5Candidates,
                'kode_bps_5',
                "Kode pelabuhan BPS 5 digit '{$bpsRaw}' ambigu (" . count($bps5Candidates) . ' kandidat ditemukan).'
            );
        }

        if ($provNorm === '') {
            return $this->notFoundPortResult(
                "Pelabuhan '{$bpsRaw}' tidak ditemukan pada kode BPS 5 digit dan provinsi pelabuhan tidak terverifikasi untuk fallback 3 digit."
            );
        }

        $bps3Key = $this->extractBps3LookupKey($bpsNorm);
        if ($bps3Key === null) {
            return $this->notFoundPortResult(
                "Pelabuhan '{$bpsRaw}' tidak ditemukan di Master Pelabuhan."
            );
        }

        $bps3Candidates = array_values($portIndex['by_prov_bps3'][$provNorm][$bps3Key] ?? []);
        if (count($bps3Candidates) === 1) {
            return $this->matchedPortResult($bps3Candidates[0], 'kode_bps_3');
        }

        if (count($bps3Candidates) > 1) {
            return $this->ambiguousPortResult(
                $bps3Candidates,
                'kode_bps_3',
                "Fallback kode 3 digit '{$bps3Key}' pada provinsi '{$provNorm}' ambigu (" . count($bps3Candidates) . ' kandidat ditemukan).'
            );
        }

        return $this->notFoundPortResult(
            "Pelabuhan '{$bpsRaw}' tidak ditemukan di Master Pelabuhan pada provinsi '{$provNorm}'."
        );
    }

    /**
     * Memuat seluruh index master negara ke memori sekali per proses.
     */
    public function buildCountryIndex(): array
    {
        $hasKode2 = Schema::hasColumn('master_negara', 'kode_2');
        $selectCols = $hasKode2
            ? ['negara_id', 'kode_negara', 'kode_2', 'nama_negara']
            : ['negara_id', 'kode_negara', 'nama_negara'];

        $countries = DB::table('master_negara')->select($selectCols)->get();

        $byBps = [];
        $byIso2 = [];
        $byId = [];

        foreach ($countries as $country) {
            $negaraId = (int) $country->negara_id;
            $bpsCode = $this->normalizeCountryBpsCode($country->kode_negara ?? null);
            $iso2 = $hasKode2 ? $this->normalizeCountryIso2($country->kode_2 ?? null) : '';

            $entry = (object) [
                'negara_id' => $negaraId,
                'kode_negara' => $bpsCode,
                'kode_2' => $iso2 !== '' ? $iso2 : null,
                'nama_negara' => $country->nama_negara,
            ];

            $byId[$negaraId] = $entry;

            if ($bpsCode !== '') {
                $byBps[$bpsCode][$negaraId] = $entry;
            }

            if ($iso2 !== '') {
                $byIso2[$iso2][$negaraId] = $entry;
            }
        }

        return [
            'by_bps' => $byBps,
            'by_iso2' => $byIso2,
            'by_id' => $byId,
        ];
    }

    /**
     * Resolusi negara:
     * 1. Kode negara BPS sebagai pencarian utama.
     * 2. Jika kode BPS tidak tersedia (kosong), fallback ke kode_2 (ISO2 uppercase).
     * 3. Tidak membandingkan ISO2 dengan kolom nation dan menolak hasil ambigu.
     */
    public function resolveCountry(
        array $countryIndex,
        ?string $bpsCode,
        ?string $iso2Code = null,
        bool $padNumericBps = false
    ): array {
        $bpsRaw = $this->normalizeCountryBpsCode($bpsCode);
        $isoNorm = $this->normalizeCountryIso2($iso2Code);

        if ($bpsRaw !== '') {
            $bpsLookup = $bpsRaw;
            $bpsCandidates = array_values($countryIndex['by_bps'][$bpsLookup] ?? []);

            if (empty($bpsCandidates) && $padNumericBps && ctype_digit($bpsRaw) && strlen($bpsRaw) < 3) {
                $bpsPadded = str_pad($bpsRaw, 3, '0', STR_PAD_LEFT);
                $bpsCandidates = array_values($countryIndex['by_bps'][$bpsPadded] ?? []);
            }

            if (count($bpsCandidates) === 1) {
                return $this->matchedCountryResult($bpsCandidates[0], 'kode_negara');
            }

            if (count($bpsCandidates) > 1) {
                return $this->ambiguousCountryResult(
                    $bpsCandidates,
                    'kode_negara',
                    "Kode negara BPS '{$bpsRaw}' ambigu (" . count($bpsCandidates) . ' kandidat ditemukan).'
                );
            }

            return $this->notFoundCountryResult("Negara dengan kode BPS '{$bpsRaw}' tidak ditemukan di Master Negara.");
        }

        if ($isoNorm === '') {
            return $this->notFoundCountryResult('Kode negara BPS dan ISO2 kosong.');
        }

        $isoCandidates = array_values($countryIndex['by_iso2'][$isoNorm] ?? []);
        if (count($isoCandidates) === 1) {
            return $this->matchedCountryResult($isoCandidates[0], 'kode_2');
        }

        if (count($isoCandidates) > 1) {
            return $this->ambiguousCountryResult(
                $isoCandidates,
                'kode_2',
                "Kode negara ISO2 '{$isoNorm}' ambigu (" . count($isoCandidates) . ' kandidat ditemukan).'
            );
        }

        return $this->notFoundCountryResult("Negara dengan ISO2 '{$isoNorm}' tidak ditemukan di Master Negara.");
    }

    /**
     * Memuat master HS8 resmi saja (is_placeholder = false dan tepat 8 digit).
     */
    public function buildHsIndex(): array
    {
        $hasPlaceholderCol = Schema::hasColumn('master_hs', 'is_placeholder');
        $hasOilgrpCodeCol = Schema::hasColumn('master_hs', 'oilgrp_code');
        $query = DB::table('master_hs')
            ->select(
                'hs_id',
                'hs_code',
                'hs2',
                'hs2_desc',
                'comm_desc',
                'sektor',
                $hasOilgrpCodeCol ? 'oilgrp_code' : DB::raw('NULL as oilgrp_code'),
                $hasPlaceholderCol ? 'is_placeholder' : DB::raw('0 as is_placeholder'),
                'oilgrp_desc',
                'bec_desc'
            )
            ->whereRaw('LENGTH(TRIM(hs_code)) = 8');

        if ($hasPlaceholderCol) {
            $query->where('is_placeholder', false);
        }

        $rows = $query->get();

        $byCode = [];
        $ambiguousCodes = [];

        foreach ($rows as $row) {
            $code = $this->normalizeHsCode($row->hs_code ?? null);
            if ($code === '' || strlen($code) !== 8) {
                continue;
            }

            if (isset($byCode[$code])) {
                $ambiguousCodes[$code][] = $row;
                continue;
            }

            $byCode[$code] = $row;
        }

        foreach ($ambiguousCodes as $code => $extras) {
            $byCode[$code] = array_merge([$byCode[$code]], $extras);
        }

        return [
            'by_code' => $byCode,
            'ambiguous_codes' => array_keys($ambiguousCodes),
        ];
    }

    /**
     * Memuat fallback deskripsi bab HS2 hanya untuk pelabelan tampilan preview (bukan lookup transaksi).
     */
    public function buildHs2FallbackIndex(): array
    {
        return DB::table('master_hs')
            ->whereNotNull('hs2_desc')
            ->select('hs2', 'hs2_desc', 'sektor')
            ->get()
            ->keyBy('hs2')
            ->all();
    }

    /**
     * Resolusi HS8 resmi. Tidak pernah menerima placeholder HS2 atau konversi integer.
     */
    public function resolveHs(array $hsIndex, ?string $hsCode): array
    {
        $code = $this->normalizeHsCode($hsCode);
        if ($code === '') {
            return [
                'status' => 'not_found',
                'hs_id' => null,
                'record' => null,
                'candidates' => [],
                'reason' => 'Kode HS kosong.',
            ];
        }

        $entry = $hsIndex['by_code'][$code] ?? null;
        if ($entry === null) {
            return [
                'status' => 'not_found',
                'hs_id' => null,
                'record' => null,
                'candidates' => [],
                'reason' => "Kode HS '{$code}' tidak ditemukan di Master HS8 resmi.",
            ];
        }

        if (is_array($entry)) {
            return [
                'status' => 'ambiguous',
                'hs_id' => null,
                'record' => null,
                'candidates' => $entry,
                'reason' => "Kode HS '{$code}' ambigu pada Master HS.",
            ];
        }

        return [
            'status' => 'matched',
            'hs_id' => (int) $entry->hs_id,
            'record' => $entry,
            'candidates' => [$entry],
            'reason' => null,
        ];
    }

    protected function extractBps3LookupKey(string $bpsNorm): ?string
    {
        if (preg_match('/^\d{5}(?:\.[a-z0-9]+)?$/i', $bpsNorm)) {
            return substr($bpsNorm, 2);
        }

        if (preg_match('/^\d{3}(?:\.[a-z0-9]+)?$/i', $bpsNorm)) {
            return $bpsNorm;
        }

        return null;
    }

    protected function matchedPortResult(object $port, string $matchType): array
    {
        return [
            'status' => 'matched',
            'pelabuhan_id' => (int) $port->pelabuhan_id,
            'nama_pelabuhan' => $port->nama_pelabuhan,
            'match_type' => $matchType,
            'candidates' => [$port],
            'reason' => null,
        ];
    }

    protected function ambiguousPortResult(array $candidates, string $matchType, string $reason): array
    {
        return [
            'status' => 'ambiguous',
            'pelabuhan_id' => null,
            'nama_pelabuhan' => null,
            'match_type' => $matchType,
            'candidates' => $candidates,
            'reason' => $reason,
        ];
    }

    protected function notFoundPortResult(string $reason): array
    {
        return [
            'status' => 'not_found',
            'pelabuhan_id' => null,
            'nama_pelabuhan' => null,
            'match_type' => null,
            'candidates' => [],
            'reason' => $reason,
        ];
    }

    protected function matchedCountryResult(object $country, string $matchType): array
    {
        return [
            'status' => 'matched',
            'negara_id' => (int) $country->negara_id,
            'nama_negara' => $country->nama_negara,
            'match_type' => $matchType,
            'candidates' => [$country],
            'reason' => null,
        ];
    }

    protected function ambiguousCountryResult(array $candidates, string $matchType, string $reason): array
    {
        return [
            'status' => 'ambiguous',
            'negara_id' => null,
            'nama_negara' => null,
            'match_type' => $matchType,
            'candidates' => $candidates,
            'reason' => $reason,
        ];
    }

    /**
     * Memetakan header Excel yang wajib ada secara konsisten antara preview dan penyimpanan.
     * PROVORIG hanya wajib untuk Ekspor Distribusi; Impor Distribusi boleh tidak menyertakannya.
     *
     * @param array<int, string> $headerNames Header ternormalisasi huruf kapital & trim
     * @return array<int, string> Daftar nama kolom wajib yang hilang
     */
    public function findMissingExcelColumns(array $headerNames, string $jenisTransaksi): array
    {
        $normalized = array_values(array_unique(array_filter(array_map(
            fn ($h) => strtoupper(trim((string) $h)),
            $headerNames
        ), fn ($h) => $h !== '')));

        $isImpor = strtolower(trim($jenisTransaksi)) === 'impor';
        $missing = [];

        if (empty(array_intersect($normalized, ['BULAN', 'BLN', 'MONTH', 'MTH']))) {
            $missing[] = 'BULAN';
        }
        if (empty(array_intersect($normalized, ['TAHUN', 'THN', 'YEAR']))) {
            $missing[] = 'TAHUN';
        }
        if (empty(array_intersect($normalized, ['KODE HS', 'HS', 'HS_CODE', 'KODEHS']))) {
            $missing[] = 'KODE HS';
        }
        if (empty(array_intersect($normalized, ['KODE_NGR', 'NEGARA', 'KODE_NEGARA', 'NGR']))) {
            $missing[] = 'KODE_NGR';
        }
        if (empty(array_intersect($normalized, ['NETTO (KG)', 'BERAT', 'NETTO', 'WEIGHT']))) {
            $missing[] = 'NETTO (KG)';
        }
        if (empty(array_intersect($normalized, ['FOB (US$)', 'CIF (US$)', 'NILAI', 'FOB', 'CIF', 'VAL', 'VALUE']))) {
            $missing[] = $isImpor ? 'CIF/FOB/NILAI' : 'FOB (US$)';
        }
        if (!$isImpor && empty(array_intersect($normalized, ['PROVORIG', 'PROPASAL']))) {
            $missing[] = 'PROVORIG';
        }

        return $missing;
    }

    /**
     * Memuat indeks referensi wilayah (Provinsi, Kabupaten/Kota Riau, dan Master Wilayah BPS nasional)
     * satu kali per proses unggah Excel untuk menghindari query N+1.
     *
     * @return array<string, mixed>
     */
    public function buildExcelRegionIndex(): array
    {
        $provinsiByCode = [];
        foreach (DB::table('master_provinsi')->select('provinsi_id', 'kode_provinsi')->get() as $p) {
            $normCode = $this->normalizeProvinceCode($p->kode_provinsi ?? null);
            if ($normCode !== '') {
                $provinsiByCode[$normCode] = (int) $p->provinsi_id;
            }
        }
        $defaultRiauProvinsiId = $provinsiByCode['14'] ?? (!empty($provinsiByCode) ? reset($provinsiByCode) : 4);

        $kabkotaByCode = [];
        foreach (DB::table('master_kabkota')->select('kabkota_id', 'kode_kabkota')->get() as $k) {
            $kode = trim((string) ($k->kode_kabkota ?? ''));
            if ($kode !== '') {
                $kabkotaByCode[$kode] = (int) $k->kabkota_id;
            }
        }

        // Ekuivalensi resmi Kota Dumai: master SQLite memakai '1472', master MySQL memakai '1473'.
        // Pertahankan kode provorig aktual saat simpan sementara relasi kabkota_id tetap terhubung.
        if (!isset($kabkotaByCode['1473']) && isset($kabkotaByCode['1472'])) {
            $kabkotaByCode['1473'] = $kabkotaByCode['1472'];
        } elseif (!isset($kabkotaByCode['1472']) && isset($kabkotaByCode['1473'])) {
            $kabkotaByCode['1472'] = $kabkotaByCode['1473'];
        }

        $nationalWilayah4Digit = [];
        if (Schema::hasTable('master_wilayah_bps')) {
            foreach (DB::table('master_wilayah_bps')->select('kode_wilayah', 'nama_wilayah')->get() as $w) {
                $kode = trim((string) ($w->kode_wilayah ?? ''));
                // Hanya terima kode wilayah 4 digit resmi non-Riau (kecualikan anomali nama bulan 1-11 & agregat 2 digit)
                if (preg_match('/^\d{4}$/', $kode) === 1 && !str_starts_with($kode, '14') && substr($kode, 2, 2) !== '00') {
                    $nationalWilayah4Digit[$kode] = (string) $w->nama_wilayah;
                }
            }
        }

        return [
            'provinsi_by_code' => $provinsiByCode,
            'default_riau_provinsi_id' => $defaultRiauProvinsiId,
            'kabkota_by_code' => $kabkotaByCode,
            'national_wilayah_by_code' => $nationalWilayah4Digit,
        ];
    }

    /**
     * Memisahkan resolusi provinsi pelabuhan muat/pelaporan (PROVPOD -> provinsi_id)
     * dan wilayah asal komoditas 4 digit (PROVORIG -> provorig & kabkota_id).
     *
     * @param array<string, mixed> $regionIndex
     * @param array<string, mixed> $portIndex
     * @param array<string, mixed> $inputs
     * @return array{status:string, provinsi_id:?int, kabkota_id:?int, provorig:?string, reason:?string}
     */
    public function resolveExcelRegion(
        array $regionIndex,
        array $portIndex,
        string $jenisTransaksi,
        array $inputs
    ): array {
        $isImpor = strtolower(trim($jenisTransaksi)) === 'impor';

        // 1. Resolusi provinsi_id khusus dari PROVPOD/KD_PROV, header provinsi eksplisit, atau pelabuhan Riau terverifikasi
        // (tidak pernah menggunakan PROVORIG).
        $provPodNorm = $this->normalizeProvinceCode($inputs['provpod_raw'] ?? null);
        $legacyProvNorm = $this->normalizeProvinceCode($inputs['provinsi_legacy_raw'] ?? null);
        $pelabuhanId = isset($inputs['pelabuhan_id']) && $inputs['pelabuhan_id'] !== null
            ? (int) $inputs['pelabuhan_id']
            : null;
        $portProvCode = '';
        if ($pelabuhanId !== null && isset($portIndex['by_id'][$pelabuhanId])) {
            $portProvCode = $this->normalizeProvinceCode($portIndex['by_id'][$pelabuhanId]->kode_provinsi ?? null);
        }

        if ($provPodNorm !== '') {
            if ($provPodNorm !== '14') {
                return [
                    'status' => 'error',
                    'provinsi_id' => null,
                    'kabkota_id' => null,
                    'provorig' => null,
                    'reason' => "PROVPOD '{$provPodNorm}' bukan pelabuhan wilayah Riau (14).",
                ];
            }
            $provinsiId = $regionIndex['provinsi_by_code']['14'] ?? $regionIndex['default_riau_provinsi_id'];
        } elseif ($legacyProvNorm !== '') {
            if (!isset($regionIndex['provinsi_by_code'][$legacyProvNorm])) {
                return [
                    'status' => 'error',
                    'provinsi_id' => null,
                    'kabkota_id' => null,
                    'provorig' => null,
                    'reason' => "Kode provinsi '{$legacyProvNorm}' tidak terdaftar di Master Provinsi.",
                ];
            }
            $provinsiId = $regionIndex['provinsi_by_code'][$legacyProvNorm];
        } elseif ($pelabuhanId !== null) {
            if ($portProvCode === '14') {
                $provinsiId = $regionIndex['provinsi_by_code']['14'] ?? $regionIndex['default_riau_provinsi_id'];
            } else {
                $portCodeLabel = $portProvCode !== '' ? $portProvCode : 'NULL';
                return [
                    'status' => 'error',
                    'provinsi_id' => null,
                    'kabkota_id' => null,
                    'provorig' => null,
                    'reason' => "Provinsi pelaporan tidak dapat dipastikan karena PROVPOD kosong dan kode_provinsi pelabuhan '{$portCodeLabel}' bukan Riau (14).",
                ];
            }
        } elseif (!empty($inputs['has_provpod_col']) || !empty($inputs['has_prov_legacy_col'])) {
            return [
                'status' => 'error',
                'provinsi_id' => null,
                'kabkota_id' => null,
                'provorig' => null,
                'reason' => 'Kolom provinsi pelaporan (PROVPOD/PROPINSI) kosong dan tidak tersedia pelabuhan Riau terverifikasi.',
            ];
        } else {
            // Template ringkas Riau tanpa kolom PROVPOD, PROPINSI, maupun pelabuhan non-Riau.
            $provinsiId = $regionIndex['provinsi_by_code']['14'] ?? $regionIndex['default_riau_provinsi_id'];
        }

        // 2. Resolusi wilayah asal komoditas 4 digit (PROVORIG -> provorig & kabkota_id)
        $provOrigRaw = trim((string) ($inputs['provorig_raw'] ?? ''));

        if ($provOrigRaw === '') {
            if (!$isImpor) {
                return [
                    'status' => 'error',
                    'provinsi_id' => null,
                    'kabkota_id' => null,
                    'provorig' => null,
                    'reason' => 'Kode wilayah asal komoditas (PROVORIG) kosong.',
                ];
            }

            return [
                'status' => 'matched',
                'provinsi_id' => $provinsiId,
                'kabkota_id' => null,
                'provorig' => null,
                'reason' => null,
            ];
        }

        if (preg_match('/^\d{4}$/', $provOrigRaw) !== 1) {
            return [
                'status' => 'error',
                'provinsi_id' => null,
                'kabkota_id' => null,
                'provorig' => null,
                'reason' => "Kode PROVORIG '{$provOrigRaw}' tidak valid: harus berupa kode wilayah BPS 4 digit.",
            ];
        }

        // Kode 1400 merupakan agregat Provinsi Riau resmi, bukan kabupaten/kota spesifik
        if ($provOrigRaw === '1400') {
            return [
                'status' => 'matched',
                'provinsi_id' => $provinsiId,
                'kabkota_id' => null,
                'provorig' => '1400',
                'reason' => null,
            ];
        }

        // Kode Riau (14xx) wajib cocok dengan master kabupaten/kota Riau (termasuk ekuivalensi Dumai 1472/1473)
        if (str_starts_with($provOrigRaw, '14')) {
            $kabkotaId = $regionIndex['kabkota_by_code'][$provOrigRaw] ?? null;
            if ($kabkotaId === null) {
                return [
                    'status' => 'error',
                    'provinsi_id' => null,
                    'kabkota_id' => null,
                    'provorig' => null,
                    'reason' => "Kode wilayah Riau PROVORIG '{$provOrigRaw}' tidak terdaftar di Master Kabupaten/Kota Riau.",
                ];
            }

            return [
                'status' => 'matched',
                'provinsi_id' => $provinsiId,
                'kabkota_id' => $kabkotaId,
                'provorig' => $provOrigRaw,
                'reason' => null,
            ];
        }

        // Kode luar Riau wajib terverifikasi di referensi resmi Master Wilayah BPS nasional
        if (!isset($regionIndex['national_wilayah_by_code'][$provOrigRaw])) {
            return [
                'status' => 'error',
                'provinsi_id' => null,
                'kabkota_id' => null,
                'provorig' => null,
                'reason' => "Kode wilayah luar Riau PROVORIG '{$provOrigRaw}' belum terverifikasi di Master Wilayah BPS nasional.",
            ];
        }

        return [
            'status' => 'matched',
            'provinsi_id' => $provinsiId,
            'kabkota_id' => null,
            'provorig' => $provOrigRaw,
            'reason' => null,
        ];
    }

    protected function notFoundCountryResult(string $reason): array
    {
        return [
            'status' => 'not_found',
            'negara_id' => null,
            'nama_negara' => null,
            'match_type' => null,
            'candidates' => [],
            'reason' => $reason,
        ];
    }
}
