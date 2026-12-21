<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class ExportMasterSnapshot extends Command
{
    protected $signature = 'sidatex:export-master-snapshot
        {--output-dir= : Direktori tujuan ekspor JSON (default: database/seeders/data/snapshots)}
        {--dry-run : Audit kesiapan ekspor, validasi natural key/FK/pengecualian, dan bandingkan jumlah rekonsiliasi tanpa menulis JSON}
        {--allow-partial-counts : Pada mode --dry-run, izinkan jumlah baris di bawah target rekonsiliasi penuh untuk uji fixture parsial}';

    protected $description = 'Ekspor read-only seluruh tabel master referensi ke JSON bersih tanpa ID internal DB sumber, transaksi, batch, atau pengguna';

    /**
     * Target jumlah record sesuai Laporan Final Rekonsiliasi Master Data.
     *
     * @var array<string, int>
     */
    private const RECONCILIATION_TARGETS = [
        'master_provinsi' => 34,
        'master_kabkota' => 12,
        'master_pelabuhan' => 625,
        'master_wilayah_bps' => 23,
        'master_negara' => 258,
        'master_hs' => 11653,
    ];

    /**
     * Pelabuhan DBF 2026 yang belum memiliki nama dan moda resmi.
     *
     * @var array<string, string>
     */
    private const UNVERIFIED_EXTERNAL_PORTS = [
        'IDBAH' => '72004 (belum memiliki nama pelabuhan dan moda resmi pada referensi BPS/Excel)',
        'IDJYP' => '94974 (belum memiliki nama pelabuhan dan moda resmi pada referensi BPS/Excel)',
    ];

    /**
     * Kode wilayah luar Riau pada DBF referensi_bps yang belum memiliki nama resmi.
     *
     * @var array<int, string>
     */
    private const UNVERIFIED_EXTERNAL_WILAYAH = [
        '1212', '1274', '1275', '1303', '1375', '1507', '1803', '2171', '3525', '3571',
    ];

    /**
     * Kode negara dengan perbedaan ejaan nama_negara yang menunggu keputusan tim BPS.
     *
     * @var array<string, string>
     */
    private const UNVERIFIED_COUNTRY_SPELLING = [
        '116' => 'Perbedaan ejaan nama_negara (DB: Cina vs Excel: Tiongkok) menunggu keputusan tim BPS',
        '572' => 'Perbedaan ejaan nama_negara (DB: Fed Russia vs Excel: Rusia) menunggu keputusan tim BPS',
    ];

    /**
     * Daftar nama bulan Indonesia untuk mendeteksi anomali baris bulan pada master_wilayah_bps.
     *
     * @var array<int, string>
     */
    private const INDONESIAN_MONTH_NAMES = [
        'januari', 'februari', 'maret', 'april', 'mei', 'juni',
        'juli', 'agustus', 'september', 'oktober', 'november', 'desember',
    ];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $allowPartialCounts = (bool) $this->option('allow-partial-counts');
        $targetDir = $this->option('output-dir') ?: database_path('seeders/data/snapshots');

        $audit = $this->collectAuditAndExports();

        if ($dryRun) {
            $this->renderDryRunReport($audit, $allowPartialCounts);

            $hasMismatch = !$this->isDryRunPassed($audit, $allowPartialCounts);
            if ($hasMismatch) {
                $this->error('Audit --dry-run menemukan ketidaksesuaian/kekurangan kesiapan snapshot. Tidak ada berkas yang ditulis.');

                return self::FAILURE;
            }

            $this->info('Audit --dry-run lulus tanpa ketidaksesuaian. Tidak ada berkas yang ditulis.');

            return self::SUCCESS;
        }

        if (!empty($audit['errors'])) {
            foreach ($audit['errors'] as $error) {
                $this->error($error);
            }
            $this->error('Ekspor snapshot dibatalkan karena validasi integritas gagal.');

            return self::FAILURE;
        }

        File::ensureDirectoryExists($targetDir);

        foreach ($audit['exports'] as $filename => $data) {
            $path = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $filename;
            File::put(
                $path,
                json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL
            );
            $this->line(sprintf('Diekspor %-28s : %d baris -> %s', $filename, count($data), $path));
        }

        $this->renderSummaryNotices($audit);
        $this->newLine();
        $this->info('Ekspor snapshot master selesai (mode read-only; ID sumber, transaksi, batch, dan pengguna tidak disertakan).');

        return self::SUCCESS;
    }

    /**
     * Membaca seluruh data master secara read-only, menerapkan penyaringan anomali resmi,
     * dan memvalidasi natural key serta relasi antar-master.
     *
     * @return array<string, mixed>
     */
    private function collectAuditAndExports(): array
    {
        $errors = [];
        $excluded = [];
        $unverified = [];
        $sourceCounts = [];

        $schemaErrors = $this->validateSourceSchema();
        if ($schemaErrors !== []) {
            return [
                'exports' => [],
                'source_counts' => [],
                'errors' => $schemaErrors,
                'excluded' => [],
                'unverified' => [],
            ];
        }

        // 1. master_provinsi
        $provRows = DB::table('master_provinsi')
            ->select('provinsi_id', 'kode_provinsi', 'nama_provinsi')
            ->orderBy('kode_provinsi')
            ->get();
        $sourceCounts['master_provinsi'] = $provRows->count();

        $provMap = [];
        $provExports = [];
        $seenProvCodes = [];
        foreach ($provRows as $r) {
            $kode = trim((string) $r->kode_provinsi);
            $nama = trim((string) $r->nama_provinsi);
            $provMap[(int) $r->provinsi_id] = $kode;

            if ($kode === '' || $nama === '') {
                $errors[] = "master_provinsi: kode_provinsi atau nama_provinsi kosong (kode='{$kode}').";
                continue;
            }
            if (isset($seenProvCodes[$kode])) {
                $errors[] = "master_provinsi: duplikasi natural key kode_provinsi '{$kode}'.";
                continue;
            }
            $seenProvCodes[$kode] = true;
            $provExports[] = [
                'kode_provinsi' => $kode,
                'nama_provinsi' => $nama,
            ];
        }

        // 2. master_kabkota
        $kabRows = DB::table('master_kabkota')
            ->select('kabkota_id', 'provinsi_id', 'kode_kabkota', 'nama_kabkota')
            ->orderBy('kode_kabkota')
            ->get();
        $sourceCounts['master_kabkota'] = $kabRows->count();

        $kabMap = [];
        $kabExports = [];
        $seenKabCodes = [];
        foreach ($kabRows as $r) {
            $kodeKabkota = trim((string) $r->kode_kabkota);
            $namaKabkota = trim((string) $r->nama_kabkota);
            $kodeProv = $provMap[(int) $r->provinsi_id] ?? null;
            $kabMap[(int) $r->kabkota_id] = $kodeKabkota;

            if ($kodeKabkota === '' || $namaKabkota === '') {
                $errors[] = "master_kabkota: kode_kabkota atau nama_kabkota kosong (kode='{$kodeKabkota}').";
                continue;
            }
            if ($kodeProv === null || !isset($seenProvCodes[$kodeProv])) {
                $errors[] = "master_kabkota '{$kodeKabkota}': provinsi_id '{$r->provinsi_id}' tidak merujuk master_provinsi valid.";
            }
            if (isset($seenKabCodes[$kodeKabkota])) {
                $errors[] = "master_kabkota: duplikasi natural key kode_kabkota '{$kodeKabkota}'.";
                continue;
            }
            $seenKabCodes[$kodeKabkota] = true;
            $kabExports[] = [
                'kode_provinsi' => $kodeProv,
                'kode_kabkota' => $kodeKabkota,
                'nama_kabkota' => $namaKabkota,
            ];
        }

        // 3. master_pelabuhan
        [$pelCount, $pelExports] = $this->collectPelabuhan($kabMap, $seenKabCodes, $seenProvCodes, $errors, $excluded, $unverified);
        $sourceCounts['master_pelabuhan'] = $pelCount;

        // 4. master_wilayah_bps
        [$wilCount, $wilExports] = $this->collectWilayahBps($seenProvCodes, $errors, $excluded, $unverified);
        $sourceCounts['master_wilayah_bps'] = $wilCount;

        // 5. master_negara
        [$negCount, $negExports] = $this->collectNegara($errors, $excluded, $unverified);
        $sourceCounts['master_negara'] = $negCount;

        // 6. master_hs
        [$hsCount, $hsExports] = $this->collectHs($errors, $excluded, $unverified);
        $sourceCounts['master_hs'] = $hsCount;

        $exports = [
            'master_provinsi.json' => $provExports,
            'master_kabkota.json' => $kabExports,
            'master_pelabuhan.json' => $pelExports,
            'master_wilayah_bps.json' => $wilExports,
            'master_negara.json' => $negExports,
            'master_hs.json' => $hsExports,
        ];

        $this->assertNoSourceIdsLeaked($exports, $errors);

        return [
            'exports' => $exports,
            'source_counts' => $sourceCounts,
            'errors' => $errors,
            'excluded' => $excluded,
            'unverified' => $unverified,
        ];
    }

    /**
     * Validasi skema sebelum query data agar snapshot menghasilkan laporan audit
     * meskipun sumber lokal memiliki tabel atau kolom yang belum lengkap.
     *
     * @return array<int, string>
     */
    private function validateSourceSchema(): array
    {
        $requiredColumns = [
            'master_provinsi' => ['provinsi_id', 'kode_provinsi', 'nama_provinsi'],
            'master_kabkota' => ['kabkota_id', 'provinsi_id', 'kode_kabkota', 'nama_kabkota'],
            'master_pelabuhan' => [
                'pelabuhan_id', 'kabkota_id', 'kode_pelabuhan', 'nama_pelabuhan', 'un_locode',
                'kode_provinsi', 'kode_bps_5', 'kode_bps_3', 'moda',
            ],
            'master_wilayah_bps' => ['kode_wilayah', 'nama_wilayah', 'level', 'kode_provinsi', 'is_riau'],
            'master_negara' => ['negara_id', 'kode_negara', 'kode_2', 'nama_negara', 'nation'],
            'master_hs' => ['hs_id', 'hs_code', 'is_placeholder'],
            'master_hs_mappings' => ['hs22', 'hs17'],
        ];
        $errors = [];

        foreach ($requiredColumns as $table => $columns) {
            if (!Schema::hasTable($table)) {
                $errors[] = "Tabel wajib '{$table}' tidak tersedia pada database sumber.";

                continue;
            }

            $availableColumns = Schema::getColumnListing($table);
            foreach ($columns as $column) {
                if (!in_array($column, $availableColumns, true)) {
                    $errors[] = "Skema {$table} belum memiliki kolom wajib '{$column}'.";
                }
            }
        }

        return $errors;
    }

    /**
     * @param array<int, string> $kabMap
     * @param array<string, bool> $seenKabCodes
     * @param array<string, bool> $seenProvCodes
     * @param array<int, string> $errors
     * @param array<int, array<string, string>> $excluded
     * @param array<int, array<string, string>> $unverified
     * @return array{0:int, 1:array<int, array<string, mixed>>}
     */
    private function collectPelabuhan(
        array $kabMap,
        array $seenKabCodes,
        array $seenProvCodes,
        array &$errors,
        array &$excluded,
        array &$unverified
    ): array {
        $pelColumns = Schema::getColumnListing('master_pelabuhan');
        $hasUnLocode = in_array('un_locode', $pelColumns, true);
        $hasKodeKab = in_array('kode_kab', $pelColumns, true);
        $hasKodeProvinsi = in_array('kode_provinsi', $pelColumns, true);
        $hasKodeBps5 = in_array('kode_bps_5', $pelColumns, true);
        $hasKodeBps3 = in_array('kode_bps_3', $pelColumns, true);
        $hasModa = in_array('moda', $pelColumns, true);

        foreach (['pelabuhan_id', 'kabkota_id', 'kode_pelabuhan', 'nama_pelabuhan', 'un_locode', 'kode_provinsi', 'kode_bps_5', 'kode_bps_3', 'moda'] as $requiredCol) {
            if (!in_array($requiredCol, $pelColumns, true)) {
                $errors[] = "Skema master_pelabuhan belum memiliki kolom wajib '{$requiredCol}'.";
            }
        }

        if (!in_array('pelabuhan_id', $pelColumns, true)
            || !in_array('kabkota_id', $pelColumns, true)
            || !in_array('kode_pelabuhan', $pelColumns, true)
            || !in_array('nama_pelabuhan', $pelColumns, true)
            || !$hasUnLocode
            || !$hasKodeProvinsi
            || !$hasKodeBps5
            || !$hasKodeBps3
            || !$hasModa) {
            return [0, []];
        }

        $pelQuery = DB::table('master_pelabuhan')->orderBy('kode_pelabuhan');
        if ($hasUnLocode) {
            $pelQuery->orderBy('un_locode');
        }
        $pelQuery->orderBy('pelabuhan_id');
        $pelRows = $pelQuery->get();

        $exports = [];
        $seenLocodes = [];

        foreach ($pelRows as $r) {
            $kodePelabuhan = trim((string) $r->kode_pelabuhan);
            $namaPelabuhan = $r->nama_pelabuhan !== null ? trim((string) $r->nama_pelabuhan) : null;
            $locode = $hasUnLocode && $r->un_locode !== null ? strtoupper(trim((string) $r->un_locode)) : null;
            if ($locode === '') {
                $locode = null;
            }
            $moda = $hasModa && $r->moda !== null ? trim((string) $r->moda) : null;
            if ($moda === '') {
                $moda = null;
            }

            // Kecualikan baris anomali DB lokal (kode 'RIAU', un_locode '1473', nama kosong)
            if (strtoupper($kodePelabuhan) === 'RIAU' || ($locode === '1473' && ($namaPelabuhan === null || $namaPelabuhan === ''))) {
                $excluded[] = [
                    'table' => 'master_pelabuhan',
                    'key' => $kodePelabuhan !== '' ? $kodePelabuhan : (string) ($locode ?? $r->pelabuhan_id),
                    'reason' => 'Baris anomali pelabuhan lokal (kode RIAU / un_locode 1473 tanpa nama resmi).',
                ];
                continue;
            }

            // Pelabuhan tanpa nama atau IDBAH/IDJYP yang belum memiliki nama/moda resmi dikecualikan (tidak diisi nilai buatan)
            $isUnverifiedPortCode = $locode !== null && isset(self::UNVERIFIED_EXTERNAL_PORTS[$locode]);
            if ($namaPelabuhan === null || $namaPelabuhan === '' || ($isUnverifiedPortCode && $hasModa && $moda === null)) {
                $keyLabel = $locode ?? $kodePelabuhan;
                $reason = $isUnverifiedPortCode
                    ? self::UNVERIFIED_EXTERNAL_PORTS[$locode]
                    : 'Pelabuhan belum memiliki nama_pelabuhan resmi.';
                $excluded[] = [
                    'table' => 'master_pelabuhan',
                    'key' => $keyLabel,
                    'reason' => $reason,
                ];
                $unverified[] = [
                    'table' => 'master_pelabuhan',
                    'key' => $keyLabel,
                    'reason' => $reason,
                ];
                continue;
            }

            if ($hasModa && $moda === null) {
                $unverified[] = [
                    'table' => 'master_pelabuhan',
                    'key' => $locode ?? $kodePelabuhan,
                    'reason' => 'Kolom moda pelabuhan masih NULL (dipertahankan NULL sambil menunggu konfirmasi).',
                ];
            }

            if (!$hasUnLocode || $locode === null || !preg_match('/^[A-Z0-9]{5}$/', $locode)) {
                $errors[] = "master_pelabuhan '{$kodePelabuhan}' ({$namaPelabuhan}): un_locode tidak valid atau kosong ('" . ($locode ?? 'NULL') . "').";
                continue;
            }

            $kodeKabkota = null;
            if ($r->kabkota_id !== null) {
                $kabId = (int) $r->kabkota_id;
                if (!isset($kabMap[$kabId]) || !isset($seenKabCodes[$kabMap[$kabId]])) {
                    $errors[] = "master_pelabuhan '{$locode}': kabkota_id '{$kabId}' tidak merujuk master_kabkota yang valid.";
                } else {
                    $kodeKabkota = $kabMap[$kabId];
                }
            }

            $kodeProv = $hasKodeProvinsi && $r->kode_provinsi !== null && trim((string) $r->kode_provinsi) !== ''
                ? str_pad(trim((string) $r->kode_provinsi), 2, '0', STR_PAD_LEFT)
                : ($kodeKabkota !== null ? substr($kodeKabkota, 0, 2) : null);

            if ($kodeProv !== null && !empty($seenProvCodes) && !isset($seenProvCodes[$kodeProv])) {
                $errors[] = "master_pelabuhan '{$locode}': kode_provinsi '{$kodeProv}' tidak ditemukan pada master_provinsi.";
            }

            if ($kodeProv === '14' && $kodeKabkota === null) {
                $errors[] = "master_pelabuhan '{$locode}' ({$namaPelabuhan}): pelabuhan Riau wajib memiliki kode_kabkota valid.";
            }
            if ($kodeProv !== null && $kodeProv !== '14' && $kodeKabkota !== null) {
                $errors[] = "master_pelabuhan '{$locode}' ({$namaPelabuhan}): pelabuhan nasional luar Riau harus memiliki kode_kabkota NULL (ditemukan '{$kodeKabkota}').";
            }

            if ($locode === 'IDFTG') {
                if ($kodeKabkota !== '1405') {
                    $errors[] = "master_pelabuhan 'IDFTG': kode_kabkota wajib '1405' (Siak), ditemukan '" . ($kodeKabkota ?? 'NULL') . "'.";
                }
                $unverified[] = [
                    'table' => 'master_pelabuhan',
                    'key' => 'IDFTG',
                    'reason' => 'Pemetaan IDFTG (14003 / Futong Terminal) ke kode_kabkota 1405 (Kab. Siak) masih menunggu persetujuan resmi tim BPS.',
                ];
            }

            $item = [
                'un_locode' => $locode,
                'kode_pelabuhan' => $kodePelabuhan,
                'nama_pelabuhan' => $namaPelabuhan,
                'kode_kabkota' => $kodeKabkota,
            ];

            if ($hasKodeKab) {
                $val = $r->kode_kab !== null ? trim((string) $r->kode_kab) : null;
                $item['kode_kab'] = ($val !== null && $val !== '') ? $val : null;
            }
            if ($hasKodeProvinsi) {
                $item['kode_provinsi'] = $kodeProv;
            }
            if ($hasKodeBps5) {
                $val = $r->kode_bps_5 !== null ? trim((string) $r->kode_bps_5) : null;
                $item['kode_bps_5'] = ($val !== null && $val !== '') ? $val : null;
            }
            if ($hasKodeBps3) {
                $val = $r->kode_bps_3 !== null ? trim((string) $r->kode_bps_3) : null;
                $item['kode_bps_3'] = ($val !== null && $val !== '') ? $val : null;
            }
            if ($hasModa) {
                $item['moda'] = $moda;
            }

            if (isset($seenLocodes[$locode])) {
                $first = $seenLocodes[$locode];
                $isIdenticalDuplicate = ($first['kode_bps_5'] ?? null) === ($item['kode_bps_5'] ?? null)
                    && ($first['kode_pelabuhan'] ?? null) === ($item['kode_pelabuhan'] ?? null)
                    && ($first['kode_bps_3'] ?? null) === ($item['kode_bps_3'] ?? null)
                    && ($first['kode_kabkota'] ?? null) === ($item['kode_kabkota'] ?? null)
                    && (!$hasKodeKab || ($first['kode_kab'] ?? null) === ($item['kode_kab'] ?? null))
                    && strcasecmp($first['nama_pelabuhan'], $item['nama_pelabuhan']) === 0
                    && ($first['kode_provinsi'] ?? null) === ($item['kode_provinsi'] ?? null)
                    && ($first['moda'] ?? null) === ($item['moda'] ?? null);

                if ($locode === 'IDKIJ' && $isIdenticalDuplicate) {
                    $excluded[] = [
                        'table' => 'master_pelabuhan',
                        'key' => 'IDKIJ',
                        'reason' => 'Duplikat identik UN/LOCODE IDKIJ (21007 / Kijang); hanya 1 record yang diekspor.',
                    ];
                    continue;
                }

                $errors[] = "master_pelabuhan: duplikasi natural key un_locode '{$locode}'.";
                continue;
            }

            $seenLocodes[$locode] = $item;
            $exports[] = $item;
        }

        foreach (self::UNVERIFIED_EXTERNAL_PORTS as $extLocode => $extReason) {
            if (!isset($seenLocodes[$extLocode])) {
                $unverified[] = [
                    'table' => 'master_pelabuhan',
                    'key' => $extLocode,
                    'reason' => $extReason,
                ];
            }
        }

        return [$pelRows->count(), $exports];
    }

    /**
     * @param array<string, bool> $seenProvCodes
     * @param array<int, string> $errors
     * @param array<int, array<string, string>> $excluded
     * @param array<int, array<string, string>> $unverified
     * @return array{0:int, 1:array<int, array<string, mixed>>}
     */
    private function collectWilayahBps(
        array $seenProvCodes,
        array &$errors,
        array &$excluded,
        array &$unverified
    ): array {
        if (!Schema::hasTable('master_wilayah_bps')) {
            $errors[] = "Tabel wajib 'master_wilayah_bps' tidak tersedia pada database sumber.";

            return [0, []];
        }

        $rows = DB::table('master_wilayah_bps')
            ->select('kode_wilayah', 'nama_wilayah', 'level', 'kode_provinsi', 'is_riau')
            ->orderBy('kode_wilayah')
            ->get();

        $exports = [];
        $seenCodes = [];

        foreach ($rows as $r) {
            $kode = trim((string) $r->kode_wilayah);
            $nama = trim((string) $r->nama_wilayah);
            $kodeProv = $r->kode_provinsi !== null && trim((string) $r->kode_provinsi) !== ''
                ? trim((string) $r->kode_provinsi)
                : null;

            if ($this->isMonthAnomalyWilayah($kode, $nama)) {
                $excluded[] = [
                    'table' => 'master_wilayah_bps',
                    'key' => $kode,
                    'reason' => "Anomali record nama bulan ('{$nama}') tidak boleh diekspor sebagai wilayah resmi.",
                ];
                continue;
            }

            if ($kode === '' || $nama === '') {
                $errors[] = "master_wilayah_bps: kode_wilayah atau nama_wilayah kosong (kode='{$kode}').";
                continue;
            }

            if (isset($seenCodes[$kode])) {
                $errors[] = "master_wilayah_bps: duplikasi natural key kode_wilayah '{$kode}'.";
                continue;
            }

            if ($kodeProv !== null && !empty($seenProvCodes) && !isset($seenProvCodes[$kodeProv])) {
                $errors[] = "master_wilayah_bps '{$kode}': kode_provinsi '{$kodeProv}' tidak ditemukan pada master_provinsi.";
            }

            if ($kode === '1472') {
                $unverified[] = [
                    'table' => 'master_wilayah_bps',
                    'key' => '1472',
                    'reason' => 'Kode historis Kota Dumai (1472): perlakuannya (ekspor bersama 1473 atau eksklusi) masih menunggu keputusan tim BPS.',
                ];
            }

            $seenCodes[$kode] = true;
            $exports[] = [
                'kode_wilayah' => $kode,
                'nama_wilayah' => $nama,
                'level' => (int) $r->level,
                'kode_provinsi' => $kodeProv,
                'is_riau' => (bool) $r->is_riau,
            ];
        }

        foreach (self::UNVERIFIED_EXTERNAL_WILAYAH as $extKode) {
            if (!isset($seenCodes[$extKode])) {
                $unverified[] = [
                    'table' => 'master_wilayah_bps',
                    'key' => $extKode,
                    'reason' => 'Kode PROVORIG luar Riau dari DBF belum memiliki nama resmi di master_wilayah_bps (menunggu Master File Wilayah BPS).',
                ];
            }
        }

        return [$rows->count(), $exports];
    }

    /**
     * @param array<int, string> $errors
     * @param array<int, array<string, string>> $excluded
     * @param array<int, array<string, string>> $unverified
     * @return array{0:int, 1:array<int, array<string, mixed>>}
     */
    private function collectNegara(array &$errors, array &$excluded, array &$unverified): array
    {
        $negaraColumns = Schema::getColumnListing('master_negara');
        $hasKode2 = in_array('kode_2', $negaraColumns, true);
        if (!$hasKode2) {
            $errors[] = "Skema master_negara belum memiliki kolom Stage 2 'kode_2'.";
        }

        $select = $hasKode2
            ? ['negara_id', 'kode_negara', 'kode_2', 'nama_negara', 'nation']
            : ['negara_id', 'kode_negara', 'nama_negara', 'nation'];

        $rows = DB::table('master_negara')
            ->select($select)
            ->orderBy('kode_negara')
            ->orderBy('negara_id')
            ->get();

        $exports = [];
        $seenKodeNegara = [];
        $seenKode2 = [];

        foreach ($rows as $r) {
            $kodeNegara = str_pad(trim((string) $r->kode_negara), 3, '0', STR_PAD_LEFT);
            $namaNegara = $r->nama_negara !== null ? trim((string) $r->nama_negara) : '';
            $nation = $r->nation !== null && trim((string) $r->nation) !== ''
                ? trim((string) $r->nation)
                : null;

            if ($kodeNegara === '000') {
                $excluded[] = [
                    'table' => 'master_negara',
                    'key' => '000',
                    'reason' => 'Kode negara 000 (Indonesia legacy) tidak masuk snapshot; Indonesia resmi memakai kode 138 (ID).',
                ];
                continue;
            }

            if (!preg_match('/^\d{3}$/', $kodeNegara) || $namaNegara === '') {
                $errors[] = "master_negara: data tidak valid (kode='{$kodeNegara}', nama='{$namaNegara}').";
                continue;
            }

            if (isset($seenKodeNegara[$kodeNegara])) {
                $errors[] = "master_negara: duplikasi natural key kode_negara '{$kodeNegara}'.";
                continue;
            }

            $item = ['kode_negara' => $kodeNegara];

            if ($hasKode2) {
                $kode2 = $r->kode_2 !== null ? strtoupper(trim((string) $r->kode_2)) : null;
                if ($kode2 === '') {
                    $kode2 = null;
                }
                if ($kode2 === null || !preg_match('/^[A-Z]{2}$/', $kode2)) {
                    $errors[] = "master_negara '{$kodeNegara}' ({$namaNegara}): kode_2 ISO2 wajib 2 huruf kapital (ditemukan '" . ($kode2 ?? 'NULL') . "').";
                    continue;
                }
                if (isset($seenKode2[$kode2])) {
                    $errors[] = "master_negara: duplikasi kode_2 '{$kode2}' pada '{$kodeNegara}' dan '{$seenKode2[$kode2]}'.";
                    continue;
                }
                $seenKode2[$kode2] = $kodeNegara;
                $item['kode_2'] = $kode2;
            }

            if (isset(self::UNVERIFIED_COUNTRY_SPELLING[$kodeNegara])) {
                $unverified[] = [
                    'table' => 'master_negara',
                    'key' => $kodeNegara,
                    'reason' => self::UNVERIFIED_COUNTRY_SPELLING[$kodeNegara] . " (nilai sumber saat ini: '{$namaNegara}').",
                ];
            }

            $seenKodeNegara[$kodeNegara] = true;
            $item['nation'] = $nation;
            $item['nama_negara'] = $namaNegara;
            $exports[] = $item;
        }

        return [$rows->count(), $exports];
    }

    /**
     * @param array<int, string> $errors
     * @param array<int, array<string, string>> $excluded
     * @param array<int, array<string, string>> $unverified
     * @return array{0:int, 1:array<int, array<string, mixed>>}
     */
    private function collectHs(array &$errors, array &$excluded, array &$unverified): array
    {
        if (!Schema::hasTable('master_hs')) {
            $errors[] = "Tabel wajib 'master_hs' tidak tersedia pada database sumber.";

            return [0, []];
        }

        $hsColumns = Schema::getColumnListing('master_hs');
        $hasIsPlaceholder = in_array('is_placeholder', $hsColumns, true);
        if (!$hasIsPlaceholder) {
            $errors[] = "Skema master_hs belum memiliki kolom Stage 2 'is_placeholder'.";
        }

        $mappingsByHs22 = $this->loadUniqueHsMappings($errors);

        $rows = DB::table('master_hs')
            ->orderBy('hs_code')
            ->orderBy('hs_id')
            ->get();

        $exports = [];
        $seenHsCodes = [];
        $hs17FromMappingCount = 0;

        foreach ($rows as $r) {
            $arr = (array) $r;
            unset($arr['hs_id'], $arr['created_at'], $arr['updated_at']);

            $hsCode = trim((string) ($arr['hs_code'] ?? ''));
            if ($hsCode === '') {
                $errors[] = 'master_hs: ditemukan baris dengan hs_code kosong.';
                continue;
            }
            if (isset($seenHsCodes[$hsCode])) {
                $errors[] = "master_hs: duplikasi natural key hs_code '{$hsCode}'.";
                continue;
            }
            $seenHsCodes[$hsCode] = true;
            $arr['hs_code'] = $hsCode;

            $isPlaceholderPattern = preg_match('/^\d{2}0000$/', $hsCode) === 1 && $hsCode !== '770000';
            $isHs8Pattern = preg_match('/^\d{8}$/', $hsCode) === 1;

            if ($hasIsPlaceholder) {
                $rawFlag = $arr['is_placeholder'] ?? null;
                if ($rawFlag === null) {
                    $errors[] = "master_hs '{$hsCode}': kolom is_placeholder tidak boleh NULL.";
                    $arr['is_placeholder'] = $isPlaceholderPattern;
                } else {
                    $flag = (bool) $rawFlag;
                    if ($isPlaceholderPattern && !$flag) {
                        $errors[] = "master_hs '{$hsCode}': placeholder HS6 wajib memiliki is_placeholder=true.";
                    } elseif ($isHs8Pattern && $flag) {
                        $errors[] = "master_hs '{$hsCode}': kode HS8 wajib memiliki is_placeholder=false.";
                    }
                    $arr['is_placeholder'] = $flag;
                }
            } else {
                $arr['is_placeholder'] = $isPlaceholderPattern;
            }

            if ($isHs8Pattern) {
                $dbHs17 = array_key_exists('hs17', $arr) && $arr['hs17'] !== null && trim((string) $arr['hs17']) !== ''
                    ? trim((string) $arr['hs17'])
                    : null;
                $mappedHs17 = $mappingsByHs22[$hsCode] ?? null;

                if ($dbHs17 !== null && $mappedHs17 !== null && $dbHs17 !== $mappedHs17) {
                    $errors[] = "master_hs '{$hsCode}': kolom hs17 ('{$dbHs17}') tidak cocok dengan master_hs_mappings ('{$mappedHs17}').";
                } elseif ($dbHs17 === null && $mappedHs17 !== null) {
                    $arr['hs17'] = $mappedHs17;
                    $hs17FromMappingCount++;
                } elseif ($dbHs17 === null && !empty($mappingsByHs22)) {
                    $errors[] = "master_hs '{$hsCode}': kode HS8 belum terhubung ke hs17 pada master_hs maupun master_hs_mappings.";
                }
            }

            if ($hsCode === '61099020' && (!array_key_exists('hs_desc', $arr) || $arr['hs_desc'] === null || trim((string) $arr['hs_desc']) === '')) {
                // Pastikan nilai NULL dipertahankan (bukan string kosong)
                $arr['hs_desc'] = null;
                $unverified[] = [
                    'table' => 'master_hs',
                    'key' => '61099020',
                    'reason' => 'HS 61099020 memiliki hs_desc NULL (menunggu uraian resmi BTKI 2022 dari tim BPS).',
                ];
            }

            $exports[] = $arr;
        }

        if ($hs17FromMappingCount > 0) {
            $unverified[] = [
                'table' => 'master_hs',
                'key' => 'hs17',
                'reason' => "Sebanyak {$hs17FromMappingCount} record HS8 di DB sumber memiliki hs17 NULL dan ditautkan read-only dari master_hs_mappings.",
            ];
        }

        return [$rows->count(), $exports];
    }

    /**
     * @param array<int, string> $errors
     * @return array<string, string>
     */
    private function loadUniqueHsMappings(array &$errors): array
    {
        if (!Schema::hasTable('master_hs_mappings')) {
            $errors[] = "Tabel wajib 'master_hs_mappings' tidak tersedia pada database sumber.";

            return [];
        }

        $rows = DB::table('master_hs_mappings')
            ->select('hs22', 'hs17')
            ->orderBy('hs22')
            ->get();

        $map = [];
        foreach ($rows as $r) {
            $hs22 = trim((string) $r->hs22);
            $hs17 = trim((string) $r->hs17);
            if ($hs22 === '' || $hs17 === '') {
                continue;
            }
            if (isset($map[$hs22]) && $map[$hs22] !== $hs17) {
                $errors[] = "master_hs_mappings: HS22 '{$hs22}' memiliki lebih dari satu HS17 ('{$map[$hs22]}', '{$hs17}').";
                continue;
            }
            $map[$hs22] = $hs17;
        }

        return $map;
    }

    private function isMonthAnomalyWilayah(string $kode, string $nama): bool
    {
        if (!in_array(mb_strtolower(trim($nama)), self::INDONESIAN_MONTH_NAMES, true)) {
            return false;
        }

        return preg_match('/^\d{1,2}$/', $kode) === 1;
    }

    /**
     * Pastikan tidak ada primary key DB sumber yang bocor ke dalam payload snapshot JSON.
     *
     * @param array<string, array<int, mixed>> $exports
     * @param array<int, string> $errors
     */
    private function assertNoSourceIdsLeaked(array $exports, array &$errors): void
    {
        $forbiddenKeys = ['provinsi_id', 'kabkota_id', 'pelabuhan_id', 'negara_id', 'hs_id', 'created_at', 'updated_at'];

        foreach ($exports as $filename => $rows) {
            foreach ($rows as $idx => $row) {
                $rowArr = (array) $row;
                foreach ($forbiddenKeys as $forbidden) {
                    if (array_key_exists($forbidden, $rowArr)) {
                        $errors[] = "{$filename} baris #" . ($idx + 1) . ": ID/kolom internal DB sumber '{$forbidden}' tidak boleh diekspor.";
                    }
                }
            }
        }
    }

    /**
     * @param array<string, mixed> $audit
     */
    private function isDryRunPassed(array $audit, bool $allowPartialCounts): bool
    {
        if (!empty($audit['errors'])) {
            return false;
        }

        if (!empty($audit['unverified'])) {
            return false;
        }

        if ($allowPartialCounts) {
            return true;
        }

        foreach (self::RECONCILIATION_TARGETS as $table => $expected) {
            $actual = count($audit['exports'][$table . '.json'] ?? []);
            if ($actual !== $expected) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string, mixed> $audit
     */
    private function renderDryRunReport(array $audit, bool $allowPartialCounts): void
    {
        $this->info('=== AUDIT DRY-RUN SNAPSHOT MASTER SIDATEX (READ-ONLY, TANPA PENULISAN FILE) ===');
        $this->newLine();

        $rows = [];
        foreach (self::RECONCILIATION_TARGETS as $table => $expected) {
            $sourceCount = $audit['source_counts'][$table] ?? 0;
            $exportCount = count($audit['exports'][$table . '.json'] ?? []);
            $diff = $exportCount - $expected;
            $rows[] = [
                $table . '.json',
                (string) $sourceCount,
                (string) $exportCount,
                (string) $expected,
                ($diff >= 0 ? '+' : '') . $diff,
            ];
        }

        $this->table(['Berkas Snapshot', 'Sumber DB', 'Siap Ekspor', 'Target Rekonsiliasi', 'Selisih'], $rows);

        if ($allowPartialCounts) {
            $this->line('Catatan: opsi --allow-partial-counts aktif (selisih jumlah terhadap target penuh tidak menggagalkan uji struktur).');
        }

        $this->renderSummaryNotices($audit);

        if (!empty($audit['errors'])) {
            $this->newLine();
            $this->error('Temuan Kesalahan Struktural / Integritas (' . count($audit['errors']) . '):');
            foreach ($audit['errors'] as $err) {
                $this->line(' - [ERROR] ' . $err);
            }
        }
    }

    /**
     * @param array<string, mixed> $audit
     */
    private function renderSummaryNotices(array $audit): void
    {
        if (!empty($audit['excluded'])) {
            $this->newLine();
            $this->warn('Record Dikecualikan dari Snapshot (' . count($audit['excluded']) . '):');
            foreach ($audit['excluded'] as $item) {
                $this->line(" - [{$item['table']}] {$item['key']}: {$item['reason']}");
            }
        }

        if (!empty($audit['unverified'])) {
            $this->newLine();
            $this->warn('Record Belum Terverifikasi / Menunggu Keputusan Tim BPS (' . count($audit['unverified']) . '):');
            foreach ($audit['unverified'] as $item) {
                $this->line(" - [{$item['table']}] {$item['key']}: {$item['reason']}");
            }
        }
    }
}
