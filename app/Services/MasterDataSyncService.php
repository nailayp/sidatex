<?php

declare(strict_types=1);

namespace App\Services;

use Database\Seeders\MasterWilayahRiau1400Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Layanan sinkronisasi master data referensi SIDATEX secara idempoten.
 *
 * Menggunakan updateOrInsert / upsert berbasis kode unik tanpa truncate atau
 * delete massal, menjaga relasi foreign key serta tidak menyentuh tabel
 * transaksi, batch, maupun activity logs.
 */
class MasterDataSyncService
{
    private const CHUNK_SIZE = 500;

    /**
     * Daftar 34 provinsi resmi Indonesia sesuai MasterDataSeeder.
     *
     * @var array<int, array{kode_provinsi:string, nama_provinsi:string}>
     */
    private const PROVINSI_DATA = [
        ['kode_provinsi' => '11', 'nama_provinsi' => 'Aceh'],
        ['kode_provinsi' => '12', 'nama_provinsi' => 'Sumatera Utara'],
        ['kode_provinsi' => '13', 'nama_provinsi' => 'Sumatera Barat'],
        ['kode_provinsi' => '14', 'nama_provinsi' => 'Riau'],
        ['kode_provinsi' => '15', 'nama_provinsi' => 'Jambi'],
        ['kode_provinsi' => '16', 'nama_provinsi' => 'Sumatera Selatan'],
        ['kode_provinsi' => '17', 'nama_provinsi' => 'Bengkulu'],
        ['kode_provinsi' => '18', 'nama_provinsi' => 'Lampung'],
        ['kode_provinsi' => '19', 'nama_provinsi' => 'Kepulauan Bangka Belitung'],
        ['kode_provinsi' => '21', 'nama_provinsi' => 'Kepulauan Riau'],
        ['kode_provinsi' => '31', 'nama_provinsi' => 'DKI Jakarta'],
        ['kode_provinsi' => '32', 'nama_provinsi' => 'Jawa Barat'],
        ['kode_provinsi' => '33', 'nama_provinsi' => 'Jawa Tengah'],
        ['kode_provinsi' => '34', 'nama_provinsi' => 'DI Yogyakarta'],
        ['kode_provinsi' => '35', 'nama_provinsi' => 'Jawa Timur'],
        ['kode_provinsi' => '36', 'nama_provinsi' => 'Banten'],
        ['kode_provinsi' => '51', 'nama_provinsi' => 'Bali'],
        ['kode_provinsi' => '52', 'nama_provinsi' => 'Nusa Tenggara Barat'],
        ['kode_provinsi' => '53', 'nama_provinsi' => 'Nusa Tenggara Timur'],
        ['kode_provinsi' => '61', 'nama_provinsi' => 'Kalimantan Barat'],
        ['kode_provinsi' => '62', 'nama_provinsi' => 'Kalimantan Tengah'],
        ['kode_provinsi' => '63', 'nama_provinsi' => 'Kalimantan Selatan'],
        ['kode_provinsi' => '64', 'nama_provinsi' => 'Kalimantan Timur'],
        ['kode_provinsi' => '65', 'nama_provinsi' => 'Kalimantan Utara'],
        ['kode_provinsi' => '71', 'nama_provinsi' => 'Sulawesi Utara'],
        ['kode_provinsi' => '72', 'nama_provinsi' => 'Sulawesi Tengah'],
        ['kode_provinsi' => '73', 'nama_provinsi' => 'Sulawesi Selatan'],
        ['kode_provinsi' => '74', 'nama_provinsi' => 'Sulawesi Tenggara'],
        ['kode_provinsi' => '75', 'nama_provinsi' => 'Gorontalo'],
        ['kode_provinsi' => '76', 'nama_provinsi' => 'Sulawesi Barat'],
        ['kode_provinsi' => '81', 'nama_provinsi' => 'Maluku'],
        ['kode_provinsi' => '82', 'nama_provinsi' => 'Maluku Utara'],
        ['kode_provinsi' => '91', 'nama_provinsi' => 'Papua Barat'],
        ['kode_provinsi' => '94', 'nama_provinsi' => 'Papua'],
    ];

    /**
     * Daftar 12 kabupaten/kota Provinsi Riau sesuai kode wilayah BPS/SIDATEX.
     *
     * @var array<int, array{kode_kabkota:string, nama_kabkota:string}>
     */
    private const RIAU_KABKOTA_DATA = [
        ['kode_kabkota' => '1401', 'nama_kabkota' => 'Kab. Kuantan Singingi'],
        ['kode_kabkota' => '1402', 'nama_kabkota' => 'Kab. Indragiri Hulu'],
        ['kode_kabkota' => '1403', 'nama_kabkota' => 'Kab. Indragiri Hilir'],
        ['kode_kabkota' => '1404', 'nama_kabkota' => 'Kab. Pelalawan'],
        ['kode_kabkota' => '1405', 'nama_kabkota' => 'Kab. Siak'],
        ['kode_kabkota' => '1406', 'nama_kabkota' => 'Kab. Kampar'],
        ['kode_kabkota' => '1407', 'nama_kabkota' => 'Kab. Rokan Hulu'],
        ['kode_kabkota' => '1408', 'nama_kabkota' => 'Kab. Bengkalis'],
        ['kode_kabkota' => '1409', 'nama_kabkota' => 'Kab. Rokan Hilir'],
        ['kode_kabkota' => '1410', 'nama_kabkota' => 'Kab. Kepulauan Meranti'],
        ['kode_kabkota' => '1471', 'nama_kabkota' => 'Kota Pekanbaru'],
        ['kode_kabkota' => '1473', 'nama_kabkota' => 'Kota Dumai'],
    ];

    /**
     * Referensi negara terverifikasi dari config/sidatex_regions.php,
     * pengujian regresi BPS, dan kode ISO 3166-1 alpha-2 untuk lookup DBF.
     *
     * @var array<int, array{kode_negara:string, nama_negara:string, nation:string}>
     */
    private const VERIFIED_NEGARA_BASELINE = [
        ['kode_negara' => '000', 'nama_negara' => 'Indonesia', 'nation' => 'ID'],
        ['kode_negara' => '115', 'nama_negara' => 'Taiwan', 'nation' => 'TW'],
        ['kode_negara' => '116', 'nama_negara' => 'Tiongkok', 'nation' => 'CN'],
        ['kode_negara' => '121', 'nama_negara' => 'Thailand', 'nation' => 'TH'],
        ['kode_negara' => '122', 'nama_negara' => 'Singapura', 'nation' => 'SG'],
        ['kode_negara' => '123', 'nama_negara' => 'Filipina', 'nation' => 'PH'],
        ['kode_negara' => '124', 'nama_negara' => 'Malaysia', 'nation' => 'MY'],
        ['kode_negara' => '125', 'nama_negara' => 'Myanmar', 'nation' => 'MM'],
        ['kode_negara' => '126', 'nama_negara' => 'Kamboja', 'nation' => 'KH'],
        ['kode_negara' => '127', 'nama_negara' => 'Brunei Darussalam', 'nation' => 'BN'],
        ['kode_negara' => '128', 'nama_negara' => 'Laos', 'nation' => 'LA'],
        ['kode_negara' => '131', 'nama_negara' => 'Vietnam', 'nation' => 'VN'],
        ['kode_negara' => '158', 'nama_negara' => 'Siprus', 'nation' => 'CY'],
        ['kode_negara' => '391', 'nama_negara' => 'Timor-Leste', 'nation' => 'TL'],
        ['kode_negara' => '511', 'nama_negara' => 'Inggris', 'nation' => 'GB'],
        ['kode_negara' => '512', 'nama_negara' => 'Belanda', 'nation' => 'NL'],
        ['kode_negara' => '513', 'nama_negara' => 'Prancis', 'nation' => 'FR'],
        ['kode_negara' => '514', 'nama_negara' => 'Jerman', 'nation' => 'DE'],
        ['kode_negara' => '515', 'nama_negara' => 'Austria', 'nation' => 'AT'],
        ['kode_negara' => '516', 'nama_negara' => 'Belgia', 'nation' => 'BE'],
        ['kode_negara' => '518', 'nama_negara' => 'Luksemburg', 'nation' => 'LU'],
        ['kode_negara' => '521', 'nama_negara' => 'Denmark', 'nation' => 'DK'],
        ['kode_negara' => '523', 'nama_negara' => 'Swedia', 'nation' => 'SE'],
        ['kode_negara' => '524', 'nama_negara' => 'Finlandia', 'nation' => 'FI'],
        ['kode_negara' => '525', 'nama_negara' => 'Irlandia', 'nation' => 'IE'],
        ['kode_negara' => '526', 'nama_negara' => 'Italia', 'nation' => 'IT'],
        ['kode_negara' => '527', 'nama_negara' => 'Spanyol', 'nation' => 'ES'],
        ['kode_negara' => '528', 'nama_negara' => 'Portugal', 'nation' => 'PT'],
        ['kode_negara' => '531', 'nama_negara' => 'Yunani', 'nation' => 'GR'],
        ['kode_negara' => '542', 'nama_negara' => 'Hungaria', 'nation' => 'HU'],
        ['kode_negara' => '543', 'nama_negara' => 'Polandia', 'nation' => 'PL'],
        ['kode_negara' => '544', 'nama_negara' => 'Rumania', 'nation' => 'RO'],
        ['kode_negara' => '545', 'nama_negara' => 'Bulgaria', 'nation' => 'BG'],
        ['kode_negara' => '559', 'nama_negara' => 'Lithuania', 'nation' => 'LT'],
        ['kode_negara' => '560', 'nama_negara' => 'Latvia', 'nation' => 'LV'],
        ['kode_negara' => '561', 'nama_negara' => 'Estonia', 'nation' => 'EE'],
        ['kode_negara' => '563', 'nama_negara' => 'Kroasia', 'nation' => 'HR'],
        ['kode_negara' => '565', 'nama_negara' => 'Malta', 'nation' => 'MT'],
        ['kode_negara' => '566', 'nama_negara' => 'Slovakia', 'nation' => 'SK'],
        ['kode_negara' => '567', 'nama_negara' => 'Slovenia', 'nation' => 'SI'],
        ['kode_negara' => '568', 'nama_negara' => 'Republik Ceko', 'nation' => 'CZ'],
    ];

    /**
     * Menjalankan sinkronisasi seluruh tabel master sesuai urutan relasi foreign key.
     *
     * @param array<string, string> $snapshotOverridePaths Opsional path override per nama tabel untuk pengujian
     * @return array<string, mixed>
     */
    public function syncAll(array $snapshotOverridePaths = []): array
    {
        $report = [
            'tables' => [],
            'missing_sources' => [],
        ];

        $steps = [
            'master_provinsi' => fn () => $this->syncProvinsi($snapshotOverridePaths['master_provinsi'] ?? null),
            'master_kabkota' => fn () => $this->syncKabkota($snapshotOverridePaths['master_kabkota'] ?? null),
            'master_pelabuhan' => fn () => $this->syncPelabuhan($snapshotOverridePaths['master_pelabuhan'] ?? null),
            'master_wilayah_bps' => fn () => $this->syncWilayahBps($snapshotOverridePaths['master_wilayah_bps'] ?? null),
            'master_negara' => fn () => $this->syncNegara($snapshotOverridePaths['master_negara'] ?? null),
            'master_hs' => fn () => $this->syncHs($snapshotOverridePaths['master_hs'] ?? null),
            'master_hs_mappings' => fn () => $this->syncHsMappings(),
        ];

        foreach ($steps as $table => $runner) {
            $before = DB::table($table)->count();
            $stepResult = $runner();
            $after = DB::table($table)->count();

            $report['tables'][$table] = [
                'before' => $before,
                'after' => $after,
                'processed' => $stepResult['processed'],
                'source' => $stepResult['source'],
                'status' => $stepResult['status'],
                'note' => $stepResult['note'] ?? null,
            ];

            if (!empty($stepResult['missing_reason'])) {
                $report['missing_sources'][$table] = $stepResult['missing_reason'];
            }
        }

        return $report;
    }

    /**
     * @return array{processed:int, source:string, status:string, note?:string, missing_reason?:string}
     */
    private function syncProvinsi(?string $overridePath = null): array
    {
        $snapshotPath = $this->resolveSnapshotPath('master_provinsi.json', $overridePath);
        $rows = $snapshotPath !== null ? $this->readJsonArray($snapshotPath) : self::PROVINSI_DATA;
        $source = $snapshotPath !== null ? $this->relativeOrBase($snapshotPath) : 'MasterDataSeeder::PROVINSI_DATA (34 provinsi)';

        $validated = [];
        foreach ($rows as $idx => $row) {
            $lineNo = $idx + 1;
            if (!is_array($row)) {
                throw new RuntimeException("Data master_provinsi baris #{$lineNo} tidak valid (harus berupa objek/array).");
            }

            $rawKode = trim((string) ($row['kode_provinsi'] ?? ''));
            $nama = trim((string) ($row['nama_provinsi'] ?? ''));
            if ($rawKode === '' || $nama === '') {
                throw new RuntimeException("Data master_provinsi baris #{$lineNo} tidak valid: kode_provinsi atau nama_provinsi kosong.");
            }

            $kode = str_pad($rawKode, 2, '0', STR_PAD_LEFT);
            if (!preg_match('/^\d{2}$/', $kode)) {
                throw new RuntimeException("Data master_provinsi baris #{$lineNo} tidak valid: kode_provinsi '{$rawKode}' harus 2 digit angka.");
            }

            $validated[] = [
                'kode_provinsi' => $kode,
                'nama_provinsi' => $nama,
            ];
        }

        $processed = 0;
        DB::transaction(function () use ($validated, &$processed): void {
            foreach ($validated as $row) {
                DB::table('master_provinsi')->updateOrInsert(
                    ['kode_provinsi' => $row['kode_provinsi']],
                    ['nama_provinsi' => $row['nama_provinsi']]
                );
                $processed++;
            }
        });

        return [
            'processed' => $processed,
            'source' => $source,
            'status' => 'synced',
        ];
    }

    /**
     * @return array{processed:int, source:string, status:string, note?:string, missing_reason?:string}
     */
    private function syncKabkota(?string $overridePath = null): array
    {
        $snapshotPath = $this->resolveSnapshotPath('master_kabkota.json', $overridePath);
        $rows = $snapshotPath !== null ? $this->readJsonArray($snapshotPath) : self::RIAU_KABKOTA_DATA;
        $source = $snapshotPath !== null ? $this->relativeOrBase($snapshotPath) : 'MasterDataSeeder::RIAU_KABKOTA_DATA (12 kab/kota Riau)';

        $provinsiByCode = DB::table('master_provinsi')->pluck('provinsi_id', 'kode_provinsi')->toArray();
        if (!isset($provinsiByCode['14'])) {
            throw new RuntimeException('Provinsi Riau (kode 14) belum tersedia pada master_provinsi.');
        }

        $validated = [];
        foreach ($rows as $idx => $row) {
            $lineNo = $idx + 1;
            if (!is_array($row)) {
                throw new RuntimeException("Data master_kabkota baris #{$lineNo} tidak valid (harus berupa objek/array).");
            }

            $kode = trim((string) ($row['kode_kabkota'] ?? ''));
            $nama = trim((string) ($row['nama_kabkota'] ?? ''));
            if ($kode === '' || $nama === '') {
                throw new RuntimeException("Data master_kabkota baris #{$lineNo} tidak valid: kode_kabkota atau nama_kabkota kosong.");
            }

            $kodeProv = trim((string) ($row['kode_provinsi'] ?? substr($kode, 0, 2)));
            $kodeProv = $kodeProv !== '' ? str_pad($kodeProv, 2, '0', STR_PAD_LEFT) : '';
            if ($kodeProv === '' || !isset($provinsiByCode[$kodeProv])) {
                throw new RuntimeException("Data master_kabkota baris #{$lineNo} ({$kode}): kode_provinsi '{$kodeProv}' tidak ditemukan pada master_provinsi.");
            }

            $validated[] = [
                'kode_kabkota' => $kode,
                'provinsi_id' => (int) $provinsiByCode[$kodeProv],
                'nama_kabkota' => $nama,
            ];
        }

        $processed = 0;
        DB::transaction(function () use ($validated, &$processed): void {
            foreach ($validated as $row) {
                DB::table('master_kabkota')->updateOrInsert(
                    ['kode_kabkota' => $row['kode_kabkota']],
                    [
                        'provinsi_id' => $row['provinsi_id'],
                        'nama_kabkota' => $row['nama_kabkota'],
                    ]
                );
                $processed++;
            }
        });

        return [
            'processed' => $processed,
            'source' => $source,
            'status' => 'synced',
        ];
    }

    /**
     * @return array{processed:int, source:string, status:string, note?:string, missing_reason?:string}
     */
    private function syncPelabuhan(?string $overridePath = null): array
    {
        $snapshotPath = $this->resolveSnapshotPath('master_pelabuhan.json', $overridePath);
        if ($snapshotPath === null) {
            return [
                'processed' => 0,
                'source' => 'Tidak tersedia di repository/DB lokal',
                'status' => 'missing_source',
                'note' => 'Menunggu ekspor master_pelabuhan.json dari database pengembang.',
                'missing_reason' => 'File snapshot master_pelabuhan.json tidak ditemukan di repository maupun storage/app. Tidak ada data pelabuhan palsu yang disisipkan.',
            ];
        }

        $rows = $this->readJsonArray($snapshotPath);
        $kabkotaByCode = DB::table('master_kabkota')->pluck('kabkota_id', 'kode_kabkota')->toArray();
        if (empty($kabkotaByCode)) {
            throw new RuntimeException('Tabel master_kabkota kosong; sinkronkan master_kabkota sebelum master_pelabuhan.');
        }
        if (!isset($kabkotaByCode['1472']) && isset($kabkotaByCode['1473'])) {
            $kabkotaByCode['1472'] = $kabkotaByCode['1473'];
        }

        $hasUnLocode = Schema::hasColumn('master_pelabuhan', 'un_locode');
        $hasKodeKab = Schema::hasColumn('master_pelabuhan', 'kode_kab');

        // Validasi seluruh baris sebelum melakukan mutasi database
        $validated = [];
        foreach ($rows as $idx => $row) {
            $lineNo = $idx + 1;
            if (!is_array($row)) {
                throw new RuntimeException("Data master_pelabuhan baris #{$lineNo} tidak valid (harus berupa objek/array).");
            }

            $kode = trim((string) ($row['kode_pelabuhan'] ?? ''));
            $nama = trim((string) ($row['nama_pelabuhan'] ?? ''));
            if ($kode === '' || $nama === '') {
                throw new RuntimeException("Data master_pelabuhan baris #{$lineNo} tidak valid: kode_pelabuhan atau nama_pelabuhan kosong.");
            }

            $kodeKab = trim((string) ($row['kode_kabkota'] ?? ($row['kode_kab'] ?? '')));
            if ($kodeKab === '') {
                throw new RuntimeException("Data master_pelabuhan baris #{$lineNo} (pelabuhan '{$kode}'): kode_kabkota/kode_kab wajib diisi dan tidak boleh kosong.");
            }
            if (!isset($kabkotaByCode[$kodeKab])) {
                throw new RuntimeException("Data master_pelabuhan baris #{$lineNo} (pelabuhan '{$kode}'): kode_kabkota '{$kodeKab}' tidak dikenal di master_kabkota.");
            }

            $payload = [
                'kabkota_id' => (int) $kabkotaByCode[$kodeKab],
                'nama_pelabuhan' => $nama,
            ];
            if ($hasUnLocode) {
                $locode = strtoupper(trim((string) ($row['un_locode'] ?? '')));
                $payload['un_locode'] = $locode !== '' ? $locode : null;
            }
            if ($hasKodeKab) {
                $payload['kode_kab'] = $kodeKab;
            }

            $validated[] = [
                'kode_pelabuhan' => $kode,
                'payload' => $payload,
            ];
        }

        $processed = 0;
        DB::transaction(function () use ($validated, &$processed): void {
            foreach ($validated as $item) {
                DB::table('master_pelabuhan')->updateOrInsert(
                    ['kode_pelabuhan' => $item['kode_pelabuhan']],
                    $item['payload']
                );
                $processed++;
            }
        });

        return [
            'processed' => $processed,
            'source' => $this->relativeOrBase($snapshotPath),
            'status' => 'synced',
        ];
    }

    /**
     * @return array{processed:int, source:string, status:string, note?:string, missing_reason?:string}
     */
    private function syncWilayahBps(?string $overridePath = null): array
    {
        if (!Schema::hasTable('master_wilayah_bps')) {
            return [
                'processed' => 0,
                'source' => 'Tabel master_wilayah_bps belum ada',
                'status' => 'skipped',
            ];
        }

        $snapshotPath = $this->resolveSnapshotPath('master_wilayah_bps.json', $overridePath);
        $snapshotRows = $snapshotPath !== null ? $this->readJsonArray($snapshotPath) : [];

        // Validasi seluruh baris snapshot sebelum mutasi dimulai
        $validatedSnapshot = [];
        foreach ($snapshotRows as $idx => $row) {
            $lineNo = $idx + 1;
            if (!is_array($row)) {
                throw new RuntimeException("Data master_wilayah_bps baris #{$lineNo} tidak valid (harus berupa objek/array).");
            }
            $kode = trim((string) ($row['kode_wilayah'] ?? ''));
            $nama = trim((string) ($row['nama_wilayah'] ?? ''));
            if ($kode === '' || $nama === '') {
                throw new RuntimeException("Data master_wilayah_bps baris #{$lineNo} tidak valid: kode_wilayah atau nama_wilayah kosong.");
            }
            $kodeProv = trim((string) ($row['kode_provinsi'] ?? substr($kode, 0, 2)));
            $isRiau = array_key_exists('is_riau', $row) ? (bool) $row['is_riau'] : ($kodeProv === '14');
            $level = (int) ($row['level'] ?? (strlen($kode) <= 2 ? 1 : 2));

            $validatedSnapshot[] = [
                'kode_wilayah' => $kode,
                'nama_wilayah' => $nama,
                'level' => $level,
                'kode_provinsi' => $kodeProv !== '' ? $kodeProv : null,
                'is_riau' => $isRiau,
            ];
        }

        // 1. Pastikan kode 1400 (Provinsi Riau Kab/Kota Tidak Dirinci) tersedia (aman, menjaga created_at).
        (new MasterWilayahRiau1400Seeder())->run();

        $now = now();
        $processed = 1;

        $riauRows = array_map(fn (array $kab): array => [
            'kode_wilayah' => $kab['kode_kabkota'],
            'nama_wilayah' => $kab['nama_kabkota'],
            'level' => 2,
            'kode_provinsi' => '14',
            'is_riau' => true,
        ], self::RIAU_KABKOTA_DATA);

        $allWilayahRows = array_merge($riauRows, $validatedSnapshot);

        DB::transaction(function () use ($allWilayahRows, $now, &$processed): void {
            $existingCodes = array_flip(DB::table('master_wilayah_bps')->pluck('kode_wilayah')->toArray());

            foreach ($allWilayahRows as $item) {
                $kode = $item['kode_wilayah'];
                $payload = [
                    'nama_wilayah' => $item['nama_wilayah'],
                    'level' => $item['level'],
                    'kode_provinsi' => $item['kode_provinsi'],
                    'is_riau' => $item['is_riau'],
                    'updated_at' => $now,
                ];

                if (isset($existingCodes[$kode])) {
                    DB::table('master_wilayah_bps')
                        ->where('kode_wilayah', $kode)
                        ->update($payload);
                } else {
                    DB::table('master_wilayah_bps')->insert(array_merge([
                        'kode_wilayah' => $kode,
                        'created_at' => $now,
                    ], $payload));
                    $existingCodes[$kode] = true;
                }
                $processed++;
            }
        });

        if ($snapshotPath !== null) {
            return [
                'processed' => $processed,
                'source' => $this->relativeOrBase($snapshotPath) . ' + Riau 1400/14xx',
                'status' => 'synced',
            ];
        }

        return [
            'processed' => $processed,
            'source' => 'MasterWilayahRiau1400Seeder + 12 Kab/Kota Riau (parsial)',
            'status' => 'partial',
            'note' => '13 kode Riau tersinkron; kode kab/kota luar Riau menunggu snapshot master_wilayah_bps.json.',
            'missing_reason' => 'Snapshot master_wilayah_bps.json belum tersedia; hanya 13 kode wilayah Riau (1400 + 12 kab/kota Riau) yang disinkronkan tanpa mengarang kode luar Riau.',
        ];
    }

    /**
     * @return array{processed:int, source:string, status:string, note?:string, missing_reason?:string}
     */
    private function syncNegara(?string $overridePath = null): array
    {
        $snapshotPath = $this->resolveSnapshotPath('master_negara.json', $overridePath);
        $hasKode2 = Schema::hasColumn('master_negara', 'kode_2');
        if ($snapshotPath !== null) {
            $rows = $this->readJsonArray($snapshotPath);

            // Validasi seluruh baris JSON negara sebelum menyentuh database
            $validated = [];
            foreach ($rows as $idx => $row) {
                $lineNo = $idx + 1;
                if (!is_array($row)) {
                    throw new RuntimeException("Data master_negara baris #{$lineNo} tidak valid (harus berupa objek/array).");
                }

                $rawKode = trim((string) ($row['kode_negara'] ?? ''));
                $nama = trim((string) ($row['nama_negara'] ?? ''));
                if ($rawKode === '' || $nama === '') {
                    throw new RuntimeException("Data master_negara baris #{$lineNo} tidak valid: kode_negara atau nama_negara kosong.");
                }

                $kode = str_pad($rawKode, 3, '0', STR_PAD_LEFT);
                if (!preg_match('/^\d{3}$/', $kode)) {
                    throw new RuntimeException("Data master_negara baris #{$lineNo} tidak valid: kode_negara '{$rawKode}' harus 3 digit angka.");
                }

                $nationRaw = isset($row['nation']) ? strtoupper(trim((string) $row['nation'])) : '';
                $entry = [
                    'kode_negara' => $kode,
                    'nama_negara' => $nama,
                    'nation' => $nationRaw !== '' ? $nationRaw : null,
                ];

                if ($hasKode2 && array_key_exists('kode_2', $row)) {
                    $kode2Raw = strtoupper(trim((string) ($row['kode_2'] ?? '')));
                    if ($kode2Raw !== '' && !preg_match('/^[A-Z]{2}$/', $kode2Raw)) {
                        throw new RuntimeException("Data master_negara baris #{$lineNo} tidak valid: kode_2 '{$kode2Raw}' harus 2 huruf ISO.");
                    }
                    $entry['kode_2'] = $kode2Raw !== '' ? $kode2Raw : null;
                }

                $validated[] = $entry;
            }

            $processed = 0;
            DB::transaction(function () use ($validated, &$processed): void {
                foreach ($validated as $item) {
                    $attributes = [
                        'nama_negara' => $item['nama_negara'],
                        'nation' => $item['nation'],
                    ];
                    if (array_key_exists('kode_2', $item)) {
                        $attributes['kode_2'] = $item['kode_2'];
                    }

                    DB::table('master_negara')->updateOrInsert(
                        ['kode_negara' => $item['kode_negara']],
                        $attributes
                    );
                    $processed++;
                }
            });

            return [
                'processed' => $processed,
                'source' => $this->relativeOrBase($snapshotPath),
                'status' => 'synced',
            ];
        }

        $processed = 0;
        DB::transaction(function () use (&$processed): void {
            foreach (self::VERIFIED_NEGARA_BASELINE as $neg) {
                DB::table('master_negara')->updateOrInsert(
                    ['kode_negara' => $neg['kode_negara']],
                    [
                        'nama_negara' => $neg['nama_negara'],
                        'nation' => $neg['nation'],
                    ]
                );
                $processed++;
            }
        });

        return [
            'processed' => $processed,
            'source' => 'config/sidatex_regions.php + ISO 2-huruf terverifikasi (parsial)',
            'status' => 'partial',
            'note' => '41 negara terverifikasi disinkronkan; daftar lengkap 259 negara membutuhkan master_negara.json.',
            'missing_reason' => 'File master_negara.json (259 negara BPS) tidak ditemukan di repository maupun storage/app. Hanya 41 kode negara terverifikasi yang disinkronkan.',
        ];
    }

    /**
     * @return array{processed:int, source:string, status:string, note?:string, missing_reason?:string}
     */
    private function syncHs(?string $overridePath = null): array
    {
        $hs2DescMap = $this->loadHs2Descriptions();
        $mappingRows = $this->readHsMappingCsv();
        $hasHs17 = Schema::hasColumn('master_hs', 'hs17');

        $snapshotPath = $this->resolveSnapshotPath('master_hs.json', $overridePath);
        $groupedSnapshotRows = [];

        if ($snapshotPath !== null) {
            $snapshotRows = $this->readJsonArray($snapshotPath);
            $validColumns = array_flip(Schema::getColumnListing('master_hs'));
            unset($validColumns['hs_id']);

            // Validasi & kelompokkan baris snapshot hanya berdasarkan kolom yang benar-benar disediakan JSON
            foreach ($snapshotRows as $idx => $sRow) {
                $lineNo = $idx + 1;
                if (!is_array($sRow)) {
                    throw new RuntimeException("Data master_hs.json baris #{$lineNo} tidak valid (harus berupa objek/array).");
                }

                $code = trim((string) ($sRow['hs_code'] ?? ''));
                if ($code === '') {
                    throw new RuntimeException("Data master_hs.json baris #{$lineNo} tidak valid: hs_code kosong.");
                }

                $normalized = ['hs_code' => $code];
                foreach ($validColumns as $col => $_) {
                    if ($col === 'hs_code') {
                        continue;
                    }
                    if (array_key_exists($col, $sRow)) {
                        $normalized[$col] = $sRow[$col];
                    }
                }

                $cols = array_keys($normalized);
                sort($cols);
                $sig = implode('|', $cols);
                $groupedSnapshotRows[$sig]['cols'] = $cols;
                $groupedSnapshotRows[$sig]['rows'][$code] = $normalized;
            }
        }

        $hsBatch = [];
        $updateCols = $hasHs17 ? ['hs2', 'hs2_desc', 'hs17'] : ['hs2', 'hs2_desc'];
        foreach ($mappingRows as $pair) {
            $hs22 = $pair['hs22'];
            $hs17 = $pair['hs17'];
            $hs2 = substr($hs22, 0, 2);

            $row = [
                'hs_code' => $hs22,
                'hs2' => $hs2,
                'hs2_desc' => $hs2DescMap[$hs2] ?? null,
            ];
            if ($hasHs17) {
                $row['hs17'] = $hs17;
            }

            $hsBatch[$hs22] = $row;
        }

        $processed = 0;

        DB::transaction(function () use ($hs2DescMap, $hsBatch, $updateCols, $groupedSnapshotRows, &$processed): void {
            // 1. Sinkronkan entri grup HS2 placeholder (xx0000) dari daftar_hs2_sidatex.csv
            foreach ($hs2DescMap as $hs2 => $hs2Desc) {
                $existingHs = DB::table('master_hs')
                    ->where('hs2', $hs2)
                    ->orderBy('hs_id')
                    ->first();

                if ($existingHs) {
                    DB::table('master_hs')
                        ->where('hs_id', $existingHs->hs_id)
                        ->update(['hs2_desc' => $hs2Desc]);
                    $processed++;
                    continue;
                }

                $hsCode = $hs2 . '0000';
                $existingCode = DB::table('master_hs')->where('hs_code', $hsCode)->first();
                if ($existingCode) {
                    if ($existingCode->hs2 !== null && $existingCode->hs2 !== $hs2) {
                        throw new RuntimeException(
                            "Kode HS {$hsCode} sudah digunakan oleh HS2 {$existingCode->hs2}, sedangkan CSV memuat HS2 {$hs2}."
                        );
                    }

                    DB::table('master_hs')
                        ->where('hs_id', $existingCode->hs_id)
                        ->update([
                            'hs2' => $hs2,
                            'hs2_desc' => $hs2Desc,
                        ]);
                    $processed++;
                    continue;
                }

                DB::table('master_hs')->insert([
                    'hs_code' => $hsCode,
                    'hs2' => $hs2,
                    'hs2_desc' => $hs2Desc,
                ]);
                $processed++;
            }

            // 2. Sinkronkan 11.555 kode HS 8-digit dari master_hs_mapping.csv tanpa menimpa atribut klasifikasi rinci yang sudah ada.
            foreach (array_chunk(array_values($hsBatch), self::CHUNK_SIZE) as $chunk) {
                DB::table('master_hs')->upsert($chunk, ['hs_code'], $updateCols);
                $processed += count($chunk);
            }

            // 3. Jika snapshot master_hs.json tersedia, perbarui hanya kolom yang disediakan JSON (tanpa menimpa kolom lain menjadi NULL).
            foreach ($groupedSnapshotRows as $group) {
                $updateSnapCols = array_values(array_diff($group['cols'], ['hs_code']));
                $rowsToWrite = array_values($group['rows']);

                foreach (array_chunk($rowsToWrite, self::CHUNK_SIZE) as $chunk) {
                    if (empty($updateSnapCols)) {
                        DB::table('master_hs')->insertOrIgnore($chunk);
                    } else {
                        DB::table('master_hs')->upsert($chunk, ['hs_code'], $updateSnapCols);
                    }
                    $processed += count($chunk);
                }
            }
        });

        if ($snapshotPath !== null) {
            return [
                'processed' => $processed,
                'source' => 'daftar_hs2_sidatex.csv + master_hs_mapping.csv + ' . $this->relativeOrBase($snapshotPath),
                'status' => 'synced',
            ];
        }

        return [
            'processed' => $processed,
            'source' => 'daftar_hs2_sidatex.csv + master_hs_mapping.csv (11.555 kode 8-digit)',
            'status' => 'partial',
            'note' => 'Kode HS 8-digit & HS2 tersinkron, namun kolom klasifikasi rinci (sektor, BEC, oilgrp, uraian 8-digit) menunggu snapshot master_hs.json dari DB pengembang.',
            'missing_reason' => 'Atribut klasifikasi rinci master_hs (sektor, bec_desc, oilgrp_code/desc, comm_desc) tidak tersedia di CSV repository; menunggu snapshot master_hs.json.',
        ];
    }

    /**
     * @return array{processed:int, source:string, status:string}
     */
    private function syncHsMappings(): array
    {
        $mappingRows = $this->readHsMappingCsv();
        $now = now();
        $deduped = [];

        foreach ($mappingRows as $pair) {
            $key = $pair['hs22'] . '|' . $pair['hs17'];
            $deduped[$key] = [
                'hs22' => $pair['hs22'],
                'hs17' => $pair['hs17'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $processed = 0;
        DB::transaction(function () use ($deduped, &$processed): void {
            foreach (array_chunk(array_values($deduped), self::CHUNK_SIZE) as $chunk) {
                DB::table('master_hs_mappings')->upsert($chunk, ['hs22', 'hs17'], ['updated_at']);
                $processed += count($chunk);
            }
        });

        return [
            'processed' => $processed,
            'source' => 'database/seeders/data/master_hs_mapping.csv',
            'status' => 'synced',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function loadHs2Descriptions(): array
    {
        $filePath = database_path('seeders/data/daftar_hs2_sidatex.csv');
        if (!file_exists($filePath)) {
            throw new RuntimeException('File daftar HS2 tidak ditemukan: ' . $filePath);
        }

        $file = fopen($filePath, 'r');
        if ($file === false) {
            throw new RuntimeException('File daftar HS2 tidak dapat dibuka: ' . $filePath);
        }

        $map = [];
        try {
            fgetcsv($file, 0, ',', '"', '\\'); // Lewati header
            while (($row = fgetcsv($file, 0, ',', '"', '\\')) !== false) {
                $rawHs2 = $this->stripBom(trim((string) ($row[0] ?? '')));
                $desc = trim((string) ($row[1] ?? ''));
                if ($rawHs2 === '' || $desc === '') {
                    continue;
                }
                $hs2 = str_pad($rawHs2, 2, '0', STR_PAD_LEFT);
                if (preg_match('/^\d{2}$/', $hs2)) {
                    $map[$hs2] = $desc;
                }
            }
        } finally {
            fclose($file);
        }

        return $map;
    }

    /**
     * @return array<int, array{hs22:string, hs17:string}>
     */
    private function readHsMappingCsv(): array
    {
        $filePath = database_path('seeders/data/master_hs_mapping.csv');
        if (!file_exists($filePath)) {
            throw new RuntimeException('File master_hs_mapping.csv tidak ditemukan: ' . $filePath);
        }

        $file = fopen($filePath, 'r');
        if ($file === false) {
            throw new RuntimeException('File master_hs_mapping.csv tidak dapat dibuka: ' . $filePath);
        }

        $pairs = [];
        try {
            $header = fgetcsv($file, 0, ';', '"', '\\');
            if ($header === false || count($header) < 2) {
                throw new RuntimeException('Header master_hs_mapping.csv tidak valid.');
            }
            $col0 = strtoupper($this->stripBom(trim((string) $header[0])));
            $col1 = strtoupper($this->stripBom(trim((string) $header[1])));
            if ($col0 !== 'HS22' || $col1 !== 'HS17') {
                throw new RuntimeException("Header master_hs_mapping.csv tidak sesuai ({$col0};{$col1}), diharapkan HS22;HS17.");
            }

            while (($row = fgetcsv($file, 0, ';', '"', '\\')) !== false) {
                if (count($row) < 2) {
                    continue;
                }
                $hs22 = preg_replace('/[^0-9]/', '', trim((string) $row[0])) ?? '';
                $hs17 = preg_replace('/[^0-9]/', '', trim((string) $row[1])) ?? '';
                if ($hs22 === '' || $hs17 === '') {
                    continue;
                }

                $pairs[] = [
                    'hs22' => str_pad($hs22, 8, '0', STR_PAD_LEFT),
                    'hs17' => str_pad($hs17, 8, '0', STR_PAD_LEFT),
                ];
            }
        } finally {
            fclose($file);
        }

        return $pairs;
    }

    private function resolveSnapshotPath(string $filename, ?string $overridePath = null): ?string
    {
        if ($overridePath !== null) {
            return file_exists($overridePath) ? $overridePath : null;
        }

        $candidates = [
            database_path('seeders/data/snapshots/' . $filename),
            database_path('seeders/data/' . $filename),
            storage_path('app/' . $filename),
        ];

        foreach ($candidates as $path) {
            if (file_exists($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function readJsonArray(string $path): array
    {
        $raw = file_get_contents($path);
        if ($raw === false) {
            throw new RuntimeException("Gagal membaca berkas snapshot master: {$path}");
        }

        $decoded = json_decode($this->stripBom($raw), true);
        if (!is_array($decoded)) {
            throw new RuntimeException("Format JSON snapshot master tidak valid: {$path}");
        }

        return $decoded;
    }

    private function stripBom(string $value): string
    {
        return preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value;
    }

    private function relativeOrBase(string $path): string
    {
        $base = str_replace('\\', '/', base_path()) . '/';
        $norm = str_replace('\\', '/', $path);
        if (str_starts_with($norm, $base)) {
            return substr($norm, strlen($base));
        }

        return basename($path);
    }
}
