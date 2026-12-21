<?php

namespace Tests\Feature;

use App\Http\Controllers\ExcelPreviewController;
use App\Models\User;
use App\Services\BrsAggregationService;
use App\Services\BrsDataProcessingService;
use App\Services\DbfIngestionService;
use App\Services\DbfReaderService;
use App\Services\DbfUploadValidationService;
use App\Services\DistributionUploadService;
use App\Services\ExcelTransactionParser;
use App\Services\ExportDistributionParser;
use App\Services\ImportDistributionParser;
use App\Services\MasterLookupService;
use App\Services\NeracaUploadService;
use App\Services\Parsers\ExportDistributionDbfParser;
use App\Services\Parsers\ExportNeracaDbfParser;
use App\Services\Parsers\ImportDistributionDbfParser;
use App\Services\Parsers\ImportNeracaDbfParser;
use App\Services\StatisticsCalculationService;
use App\Services\TradeAggregationService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class MasterLookupIntegrationTest extends TestCase
{
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        foreach ($this->tempFiles as $file) {
            if (is_string($file) && file_exists($file)) {
                @unlink($file);
            }
        }
        parent::tearDown();
    }

    private function upsertPortByLocode(string $locode, array $attrs): int
    {
        $existing = DB::table('master_pelabuhan')->where('un_locode', $locode)->first();
        if ($existing) {
            DB::table('master_pelabuhan')->where('pelabuhan_id', $existing->pelabuhan_id)->update($attrs);
            return (int) $existing->pelabuhan_id;
        }

        return (int) DB::table('master_pelabuhan')->insertGetId(array_merge($attrs, ['un_locode' => $locode]));
    }

    /**
     * Membuat berkas DBF dBase III biner minimal yang kompatibel penuh dengan DbfReaderService.
     *
     * @param array<int, array{name: string, type: string, length: int, decimals?: int}> $schema
     * @param array<int, array<string, mixed>> $rows
     */
    private function createBinaryDbf(array $schema, array $rows, string $prefix = 'sidatex_ml_'): string
    {
        $path = tempnam(sys_get_temp_dir(), $prefix) . '.dbf';
        $this->tempFiles[] = $path;

        $numFields = count($schema);
        $headerBytes = 32 + ($numFields * 32) + 1;
        $recordBytes = 1; // byte flag delete (' ')
        foreach ($schema as $col) {
            $recordBytes += $col['length'];
        }

        $numRecords = count($rows);
        $header = pack(
            'CCCCVvvxxxxxxxxxxxxxxxxxxxx',
            0x03,
            26,
            1,
            15,
            $numRecords,
            $headerBytes,
            $recordBytes
        );

        $fieldDescriptors = '';
        foreach ($schema as $col) {
            $namePadded = str_pad(substr(strtoupper($col['name']), 0, 10), 11, "\x00");
            $fieldDescriptors .= $namePadded
                . $col['type']
                . pack('V', 0)
                . chr($col['length'])
                . chr($col['decimals'] ?? 0)
                . str_repeat("\x00", 14);
        }

        $body = '';
        foreach ($rows as $row) {
            $body .= ' ';
            foreach ($schema as $col) {
                $val = (string) ($row[$col['name']] ?? '');
                if ($col['type'] === 'N') {
                    $body .= str_pad(substr($val, 0, $col['length']), $col['length'], ' ', STR_PAD_LEFT);
                } else {
                    $body .= str_pad(substr($val, 0, $col['length']), $col['length'], ' ', STR_PAD_RIGHT);
                }
            }
        }

        file_put_contents($path, $header . $fieldDescriptors . "\x0D" . $body . "\x1A");

        return $path;
    }

    /**
     * Memastikan fixture master terisolasi di SQLite :memory: tersedia untuk seluruh skenario uji.
     */
    private function seedLookupFixtures(): array
    {
        DB::table('master_provinsi')->updateOrInsert(
            ['kode_provinsi' => '31'],
            ['nama_provinsi' => 'DKI JAKARTA']
        );
        $prov14Id = (int) DB::table('master_provinsi')->where('kode_provinsi', '14')->value('provinsi_id');
        $prov31Id = (int) DB::table('master_provinsi')->where('kode_provinsi', '31')->value('provinsi_id');

        DB::table('master_kabkota')->updateOrInsert(
            ['kode_kabkota' => '1471'],
            ['provinsi_id' => $prov14Id, 'nama_kabkota' => 'Kota Pekanbaru']
        );
        $kab1471Id = (int) DB::table('master_kabkota')->where('kode_kabkota', '1471')->value('kabkota_id');

        DB::table('master_wilayah_bps')->updateOrInsert(
            ['kode_wilayah' => '1471'],
            ['nama_wilayah' => 'Kota Pekanbaru', 'level' => 2, 'kode_provinsi' => '14', 'is_riau' => true]
        );
        DB::table('master_wilayah_bps')->updateOrInsert(
            ['kode_wilayah' => '1400'],
            ['nama_wilayah' => 'Provinsi Riau (Lainnya)', 'level' => 1, 'kode_provinsi' => '14', 'is_riau' => true]
        );

        DB::table('master_hs')->updateOrInsert(
            ['hs_code' => '03011195'],
            [
                'hs2' => '03',
                'hs2_desc' => 'Ikan Hidup',
                'comm_desc' => 'Ikan Hidup Hasil Budidaya',
                'oilgrp_code' => 0,
                'oilgrp_desc' => 'NON MIGAS',
                'bec_desc' => 'Barang Konsumsi',
                'sektor' => 'PERTANIAN',
                'is_placeholder' => false,
            ]
        );
        $hsValidId = (int) DB::table('master_hs')->where('hs_code', '03011195')->value('hs_id');

        DB::table('master_hs')->updateOrInsert(
            ['hs_code' => '010000'],
            [
                'hs2' => '01',
                'hs2_desc' => 'Binatang Hidup',
                'comm_desc' => null,
                'oilgrp_code' => 0,
                'oilgrp_desc' => 'NON MIGAS',
                'bec_desc' => null,
                'sektor' => 'LAINNYA',
                'is_placeholder' => true,
            ]
        );

        DB::table('master_negara')->updateOrInsert(
            ['kode_negara' => '124'],
            ['nama_negara' => 'Malaysia', 'nation' => 'MALAYSIA', 'kode_2' => 'MY']
        );
        $negMyId = (int) DB::table('master_negara')->where('kode_negara', '124')->value('negara_id');

        DB::table('master_negara')->updateOrInsert(
            ['kode_negara' => '997'],
            ['nama_negara' => 'Trap NationOnly', 'nation' => 'ZZ', 'kode_2' => null]
        );

        // Pelabuhan terverifikasi dengan IDPER, IDENO, 14278, 14243.a, 3-digit 811 Riau vs 811 Jakarta, serta duplikat 14991.
        $portPer = $this->upsertPortByLocode('IDPER', [
            'kabkota_id' => $kab1471Id,
            'kode_provinsi' => '14',
            'kode_pelabuhan' => '14911',
            'kode_bps_5' => '14911',
            'kode_bps_3' => '911',
            'nama_pelabuhan' => 'Perawang Test Port',
            'moda' => 'Laut',
        ]);

        $portEno = $this->upsertPortByLocode('IDENO', [
            'kabkota_id' => $kab1471Id,
            'kode_provinsi' => '14',
            'kode_pelabuhan' => '14912',
            'kode_bps_5' => '14912',
            'kode_bps_3' => '912',
            'nama_pelabuhan' => 'Enok Test Port',
            'moda' => 'Laut',
        ]);

        $port14278 = DB::table('master_pelabuhan')->insertGetId([
            'kabkota_id' => $kab1471Id,
            'kode_provinsi' => '14',
            'kode_pelabuhan' => '14278',
            'kode_bps_5' => '14278',
            'kode_bps_3' => '278',
            'nama_pelabuhan' => 'Pelabuhan 14278',
            'un_locode' => null,
            'moda' => 'Laut',
        ]);

        $port14243 = DB::table('master_pelabuhan')->insertGetId([
            'kabkota_id' => $kab1471Id,
            'kode_provinsi' => '14',
            'kode_pelabuhan' => '14243',
            'kode_bps_5' => '14243',
            'kode_bps_3' => '243',
            'nama_pelabuhan' => 'Pelabuhan 14243 Base',
            'un_locode' => null,
            'moda' => 'Laut',
        ]);

        $port14243a = DB::table('master_pelabuhan')->insertGetId([
            'kabkota_id' => $kab1471Id,
            'kode_provinsi' => '14',
            'kode_pelabuhan' => '14243.a',
            'kode_bps_5' => '14243.a',
            'kode_bps_3' => '243.a',
            'nama_pelabuhan' => 'Pelabuhan 14243.a Khusus',
            'un_locode' => null,
            'moda' => 'Laut',
        ]);

        $portRiau811 = DB::table('master_pelabuhan')->insertGetId([
            'kabkota_id' => $kab1471Id,
            'kode_provinsi' => '14',
            'kode_pelabuhan' => '811',
            'kode_bps_5' => null,
            'kode_bps_3' => '811',
            'nama_pelabuhan' => 'Pelabuhan 811 Riau',
            'un_locode' => null,
            'moda' => 'Laut',
        ]);

        $portJkt811 = DB::table('master_pelabuhan')->insertGetId([
            'kabkota_id' => null,
            'kode_provinsi' => '31',
            'kode_pelabuhan' => '811',
            'kode_bps_5' => null,
            'kode_bps_3' => '811',
            'nama_pelabuhan' => 'Pelabuhan 811 Jakarta',
            'un_locode' => null,
            'moda' => 'Laut',
        ]);

        // Dua pelabuhan dengan kode_bps_5 sama (14991) untuk menguji deteksi ambigu lintas seluruh service.
        DB::table('master_pelabuhan')->insert([
            [
                'kabkota_id' => null,
                'kode_provinsi' => '14',
                'kode_pelabuhan' => '14991',
                'kode_bps_5' => '14991',
                'kode_bps_3' => '991',
                'nama_pelabuhan' => 'Ambigu Port One',
                'un_locode' => null,
                'moda' => 'Laut',
            ],
            [
                'kabkota_id' => null,
                'kode_provinsi' => '14',
                'kode_pelabuhan' => '14991',
                'kode_bps_5' => '14991',
                'kode_bps_3' => '991',
                'nama_pelabuhan' => 'Ambigu Port Two',
                'un_locode' => null,
                'moda' => 'Laut',
            ],
        ]);

        return compact(
            'prov14Id',
            'prov31Id',
            'hsValidId',
            'negMyId',
            'portPer',
            'portEno',
            'port14278',
            'port14243',
            'port14243a',
            'portRiau811',
            'portJkt811'
        );
    }

    public function test_distribusi_ekspor_uses_provpod_hs8_iso2_suffix_and_blocks_missing_unlocode_or_placeholder(): void
    {
        $this->seedLookupFixtures();

        $schema = [
            ['name' => 'YEAR', 'type' => 'C', 'length' => 4],
            ['name' => 'MTH', 'type' => 'C', 'length' => 2],
            ['name' => 'KODE_HS', 'type' => 'C', 'length' => 8],
            ['name' => 'PELABUHAN', 'type' => 'C', 'length' => 10],
            ['name' => 'PEL_MUAT', 'type' => 'C', 'length' => 5],
            ['name' => 'PROVPOD', 'type' => 'C', 'length' => 2],
            ['name' => 'PROVORIG', 'type' => 'C', 'length' => 4],
            ['name' => 'NEGARA', 'type' => 'C', 'length' => 3],
            ['name' => 'NGRTUJUAN', 'type' => 'C', 'length' => 2],
            ['name' => 'OILGRP', 'type' => 'C', 'length' => 1],
            ['name' => 'NETTO', 'type' => 'N', 'length' => 15, 'decimals' => 2],
            ['name' => 'FOB', 'type' => 'N', 'length' => 15, 'decimals' => 2],
        ];

        $dbfPath = $this->createBinaryDbf($schema, [
            // Row 1 VALID: leading-zero HS8, country fallback ISO2 kode_2='MY', suffix port 14243.a
            [
                'YEAR' => '2026', 'MTH' => '01', 'KODE_HS' => '03011195',
                'PELABUHAN' => '14243.a', 'PEL_MUAT' => '', 'PROVPOD' => '14', 'PROVORIG' => '1471',
                'NEGARA' => '', 'NGRTUJUAN' => 'my', 'OILGRP' => '0', 'NETTO' => '100.00', 'FOB' => '500.00',
            ],
            // Row 2 VALID: fallback 3-digit port 14811 dengan PROVPOD=14
            [
                'YEAR' => '2026', 'MTH' => '01', 'KODE_HS' => '03011195',
                'PELABUHAN' => '14811', 'PEL_MUAT' => '', 'PROVPOD' => '14', 'PROVORIG' => '1471',
                'NEGARA' => '124', 'NGRTUJUAN' => 'MY', 'OILGRP' => '0', 'NETTO' => '50.00', 'FOB' => '250.00',
            ],
            // Row 3 INVALID: UN/LOCODE IDZZZ tidak dikenal -> wajib not_found (tanpa fallback ke 14278)
            [
                'YEAR' => '2026', 'MTH' => '01', 'KODE_HS' => '03011195',
                'PELABUHAN' => '14278', 'PEL_MUAT' => 'IDZZZ', 'PROVPOD' => '14', 'PROVORIG' => '1471',
                'NEGARA' => '124', 'NGRTUJUAN' => 'MY', 'OILGRP' => '0', 'NETTO' => '10.00', 'FOB' => '50.00',
            ],
            // Row 4 INVALID: HS2 placeholder 010000 ditolak & ISO2 'ZZ' (hanya di nation) ditolak
            [
                'YEAR' => '2026', 'MTH' => '01', 'KODE_HS' => '010000',
                'PELABUHAN' => '14991', 'PEL_MUAT' => '', 'PROVPOD' => '14', 'PROVORIG' => '1471',
                'NEGARA' => '', 'NGRTUJUAN' => 'ZZ', 'OILGRP' => '0', 'NETTO' => '10.00', 'FOB' => '50.00',
            ],
        ]);

        // Verifikasi lewat DbfUploadValidationService, BrsDataProcessingService, dan DistributionUploadService
        $validationSvc = app(DbfUploadValidationService::class);
        $preview = $validationSvc->validateAndPreview($dbfPath, 'eks_dist_2601.dbf', 'distribusi', 'ekspor', 10);

        $this->assertSame(4, $preview['total_baris']);
        $this->assertSame(2, $preview['baris_valid']);
        $this->assertSame(2, $preview['baris_invalid']);
        $this->assertSame(1, $preview['ringkasan_error']['hs']);
        $this->assertSame(1, $preview['ringkasan_error']['negara']);
        $this->assertSame(2, $preview['ringkasan_error']['pelabuhan']);

        $brsSvc = app(BrsDataProcessingService::class);
        $brsRes = $brsSvc->validateAndEnrich($dbfPath, 'eks_dist_2601.dbf', 'distribusi', 'ekspor', ['sample_limit' => 10]);
        $this->assertSame(2, $brsRes['meta']['baris_valid']);
        $this->assertSame(2, $brsRes['meta']['baris_invalid']);

        $distSvc = new DistributionUploadService(
            app(ExportDistributionParser::class),
            app(ImportDistributionParser::class),
            app(TradeAggregationService::class)
        );
        $distRes = $distSvc->validateAndPreview($dbfPath, 'eks_dist_2601.dbf', 'ekspor');
        $this->assertSame(2, $distRes['baris_valid']);
        $this->assertSame(2, $distRes['baris_invalid']);
    }

    public function test_distribusi_impor_uses_kd_prov_for_3_digit_port_fallback_and_rejects_ambiguous_ports(): void
    {
        $this->seedLookupFixtures();

        $schema = [
            ['name' => 'TIPE', 'type' => 'C', 'length' => 1],
            ['name' => 'JENIS', 'type' => 'C', 'length' => 2],
            ['name' => 'HS', 'type' => 'C', 'length' => 8],
            ['name' => 'K_NEGARA', 'type' => 'C', 'length' => 3],
            ['name' => 'NEG_ASAL', 'type' => 'C', 'length' => 2],
            ['name' => 'NM_NEGARA', 'type' => 'C', 'length' => 20],
            ['name' => 'K_PELB', 'type' => 'C', 'length' => 8],
            ['name' => 'PEL_BONG', 'type' => 'C', 'length' => 5],
            ['name' => 'NM_PELABUH', 'type' => 'C', 'length' => 25],
            ['name' => 'KD_PROV', 'type' => 'C', 'length' => 2],
            ['name' => 'B0126', 'type' => 'N', 'length' => 15, 'decimals' => 2],
            ['name' => 'N0126', 'type' => 'N', 'length' => 15, 'decimals' => 2],
        ];

        $dbfPath = $this->createBinaryDbf($schema, [
            // Valid via KD_PROV='14' fallback ke 811 Riau
            [
                'TIPE' => 'I', 'JENIS' => 'NM', 'HS' => '03011195',
                'K_NEGARA' => '124', 'NEG_ASAL' => 'MY', 'NM_NEGARA' => 'MALAYSIA',
                'K_PELB' => '14811', 'PEL_BONG' => '', 'NM_PELABUH' => 'RIAU 811',
                'KD_PROV' => '14', 'B0126' => '25.00', 'N0126' => '100.00',
            ],
            // Valid via UN/LOCODE IDPER
            [
                'TIPE' => 'I', 'JENIS' => 'NM', 'HS' => '03011195',
                'K_NEGARA' => '', 'NEG_ASAL' => 'MY', 'NM_NEGARA' => 'MALAYSIA',
                'K_PELB' => '', 'PEL_BONG' => 'IDPER', 'NM_PELABUH' => 'PERAWANG',
                'KD_PROV' => '14', 'B0126' => '30.00', 'N0126' => '200.00',
            ],
            // Ambigu port 14991 -> ditolak
            [
                'TIPE' => 'I', 'JENIS' => 'NM', 'HS' => '03011195',
                'K_NEGARA' => '124', 'NEG_ASAL' => 'MY', 'NM_NEGARA' => 'MALAYSIA',
                'K_PELB' => '14991', 'PEL_BONG' => '', 'NM_PELABUH' => 'AMBIGU',
                'KD_PROV' => '14', 'B0126' => '10.00', 'N0126' => '50.00',
            ],
        ]);

        $preview = app(DbfUploadValidationService::class)->validateAndPreview(
            $dbfPath,
            'imp_dist_0126.dbf',
            'distribusi',
            'impor',
            10
        );

        $this->assertSame(3, $preview['total_baris']);
        $this->assertSame(2, $preview['baris_valid']);
        $this->assertSame(1, $preview['baris_invalid']);
        $this->assertSame(1, $preview['ringkasan_error']['pelabuhan']);
    }

    public function test_neraca_ekspor_and_impor_do_not_use_province_fallback_but_reject_ambiguous_ports(): void
    {
        $ids = $this->seedLookupFixtures();
        $admin = User::where('role_id', 1)->firstOrFail();

        // 1. Neraca Ekspor: PROVPOD='14' dan PROVORIG2='14' ada, tetapi tidak boleh dipakai untuk fallback 3 digit.
        $eksSchema = [
            ['name' => 'YEAR', 'type' => 'C', 'length' => 4],
            ['name' => 'MTH', 'type' => 'C', 'length' => 2],
            ['name' => 'KODE_HS', 'type' => 'C', 'length' => 8],
            ['name' => 'PELABUHAN', 'type' => 'C', 'length' => 8],
            ['name' => 'PEL_MUAT', 'type' => 'C', 'length' => 5],
            ['name' => 'PROVPOD', 'type' => 'C', 'length' => 2],
            ['name' => 'PROVORIG2', 'type' => 'C', 'length' => 2],
            ['name' => 'PROVORIG', 'type' => 'C', 'length' => 4],
            ['name' => 'NEGARA', 'type' => 'C', 'length' => 3],
            ['name' => 'NGRTUJUAN', 'type' => 'C', 'length' => 2],
            ['name' => 'OILGRP', 'type' => 'C', 'length' => 1],
            ['name' => 'NETTO', 'type' => 'N', 'length' => 15, 'decimals' => 2],
            ['name' => 'FOB', 'type' => 'N', 'length' => 15, 'decimals' => 2],
        ];

        // File A: port 14811 hanya punya entri kode_bps_3='811' (no 5-digit, no UN/LOCODE).
        // Pada Neraca Ekspor wajib menghasilkan pelabuhan_id = NULL walaupun PROVPOD=14 & PROVORIG2=14.
        $neracaEksValidDbf = $this->createBinaryDbf($eksSchema, [
            [
                'YEAR' => '2026', 'MTH' => '02', 'KODE_HS' => '03011195',
                'PELABUHAN' => '14811', 'PEL_MUAT' => '', 'PROVPOD' => '14', 'PROVORIG2' => '14', 'PROVORIG' => '1471',
                'NEGARA' => '124', 'NGRTUJUAN' => 'MY', 'OILGRP' => '0', 'NETTO' => '40.00', 'FOB' => '400.00',
            ],
            [
                'YEAR' => '2026', 'MTH' => '02', 'KODE_HS' => '010000',
                'PELABUHAN' => '14243.a', 'PEL_MUAT' => '', 'PROVPOD' => '14', 'PROVORIG2' => '14', 'PROVORIG' => '1400',
                'NEGARA' => '', 'NGRTUJUAN' => 'MY', 'OILGRP' => '0', 'NETTO' => '60.00', 'FOB' => '600.00',
            ],
        ]);

        Storage::fake('local');
        $brsSvc = app(BrsDataProcessingService::class);
        $stored = $brsSvc->storeBatchAndTransactions(
            $neracaEksValidDbf,
            'eks_neraca_2602.dbf',
            'neraca',
            'ekspor',
            (int) $admin->id,
            'PRIVATE'
        );

        $rows = DB::table('neraca_transactions')->where('batch_id', $stored['batch_id'])->orderBy('transaction_id')->get();
        $this->assertCount(2, $rows);
        // Baris 1: 14811 tidak fallback ke 811 Riau karena Neraca tidak memakai PROVPOD/PROVORIG2 -> pelabuhan_id NULL
        $this->assertNull($rows[0]->pelabuhan_id);
        $this->assertSame($ids['hsValidId'], (int) $rows[0]->hs_id);
        $this->assertSame($ids['negMyId'], (int) $rows[0]->negara_id);
        // Baris 2: placeholder '010000' -> unmapped di Neraca (hs_id NULL), tetapi port 14243.a tetap exact match 5-digit!
        $this->assertNull($rows[1]->hs_id);
        $this->assertSame('unmapped', $rows[1]->mapping_status);
        $this->assertSame($ids['port14243a'], (int) $rows[1]->pelabuhan_id);

        // File B: Port ambigu 14991 di Neraca Ekspor -> wajib error (bukan NULL, bukan pilih first())
        $neracaEksAmbiguDbf = $this->createBinaryDbf($eksSchema, [
            [
                'YEAR' => '2026', 'MTH' => '03', 'KODE_HS' => '03011195',
                'PELABUHAN' => '14991', 'PEL_MUAT' => '', 'PROVPOD' => '14', 'PROVORIG2' => '14', 'PROVORIG' => '1471',
                'NEGARA' => '124', 'NGRTUJUAN' => 'MY', 'OILGRP' => '0', 'NETTO' => '10.00', 'FOB' => '100.00',
            ],
        ]);
        $ambiguPreview = app(DbfUploadValidationService::class)->validateAndPreview(
            $neracaEksAmbiguDbf,
            'eks_neraca_2603.dbf',
            'neraca',
            'ekspor',
            10
        );
        $this->assertSame(0, $ambiguPreview['baris_valid']);
        $this->assertSame(1, $ambiguPreview['baris_invalid']);
        $this->assertSame(1, $ambiguPreview['ringkasan_error']['pelabuhan']);

        // 2. Neraca Impor: PROV_KPPBC='14' tidak boleh dipakai untuk fallback 3 digit, tetapi port ambigu wajib error.
        $impSchema = [
            ['name' => 'TIPE', 'type' => 'C', 'length' => 1],
            ['name' => 'JENIS', 'type' => 'C', 'length' => 2],
            ['name' => 'HS', 'type' => 'C', 'length' => 8],
            ['name' => 'K_NEGARA', 'type' => 'C', 'length' => 3],
            ['name' => 'NEG_ASAL', 'type' => 'C', 'length' => 2],
            ['name' => 'NM_NEGARA', 'type' => 'C', 'length' => 20],
            ['name' => 'K_PELB', 'type' => 'C', 'length' => 8],
            ['name' => 'PEL_BONG', 'type' => 'C', 'length' => 5],
            ['name' => 'NM_PELABUH', 'type' => 'C', 'length' => 25],
            ['name' => 'KPPBC', 'type' => 'C', 'length' => 6],
            ['name' => 'NAMA_KPPBC', 'type' => 'C', 'length' => 20],
            ['name' => 'PROV_KPPBC', 'type' => 'C', 'length' => 2],
            ['name' => 'B0426', 'type' => 'N', 'length' => 15, 'decimals' => 2],
            ['name' => 'N0426', 'type' => 'N', 'length' => 15, 'decimals' => 2],
        ];

        $neracaImpDbf = $this->createBinaryDbf($impSchema, [
            // Row 1: 14811 dengan PROV_KPPBC=14 -> not_found -> sah di Neraca Impor (pelabuhan_id = NULL saat simpan)
            [
                'TIPE' => 'I', 'JENIS' => 'NM', 'HS' => '03011195',
                'K_NEGARA' => '124', 'NEG_ASAL' => 'MY', 'NM_NEGARA' => 'MALAYSIA',
                'K_PELB' => '14811', 'PEL_BONG' => '', 'NM_PELABUH' => 'LUAR RIAU',
                'KPPBC' => '020100', 'NAMA_KPPBC' => 'KPPBC DUMAI', 'PROV_KPPBC' => '14',
                'B0426' => '20.00', 'N0426' => '300.00',
            ],
            // Row 2: 14991 ambigu -> wajib error
            [
                'TIPE' => 'I', 'JENIS' => 'NM', 'HS' => '03011195',
                'K_NEGARA' => '124', 'NEG_ASAL' => 'MY', 'NM_NEGARA' => 'MALAYSIA',
                'K_PELB' => '14991', 'PEL_BONG' => '', 'NM_PELABUH' => 'AMBIGU',
                'KPPBC' => '020100', 'NAMA_KPPBC' => 'KPPBC DUMAI', 'PROV_KPPBC' => '14',
                'B0426' => '10.00', 'N0426' => '100.00',
            ],
        ]);

        $impPreview = app(DbfUploadValidationService::class)->validateAndPreview(
            $neracaImpDbf,
            'imp_neraca_0426.dbf',
            'neraca',
            'impor',
            10
        );
        $this->assertSame(1, $impPreview['baris_valid']);
        $this->assertSame(1, $impPreview['baris_invalid']);
        $this->assertSame(1, $impPreview['ringkasan_error']['pelabuhan']);
    }

    public function test_dbf_ingestion_and_distribution_store_use_master_lookup_consistently(): void
    {
        $ids = $this->seedLookupFixtures();
        $admin = User::where('role_id', 1)->firstOrFail();
        Storage::fake('local');

        $schema = [
            ['name' => 'YEAR', 'type' => 'C', 'length' => 4],
            ['name' => 'MTH', 'type' => 'C', 'length' => 2],
            ['name' => 'KODE_HS', 'type' => 'C', 'length' => 8],
            ['name' => 'PELABUHAN', 'type' => 'C', 'length' => 10],
            ['name' => 'PEL_MUAT', 'type' => 'C', 'length' => 5],
            ['name' => 'PROVPOD', 'type' => 'C', 'length' => 2],
            ['name' => 'PROVORIG', 'type' => 'C', 'length' => 4],
            ['name' => 'NEGARA', 'type' => 'C', 'length' => 3],
            ['name' => 'NGRTUJUAN', 'type' => 'C', 'length' => 2],
            ['name' => 'OILGRP', 'type' => 'C', 'length' => 1],
            ['name' => 'NETTO', 'type' => 'N', 'length' => 15, 'decimals' => 2],
            ['name' => 'FOB', 'type' => 'N', 'length' => 15, 'decimals' => 2],
        ];

        $dbfPath = $this->createBinaryDbf($schema, [
            [
                'YEAR' => '2026', 'MTH' => '05', 'KODE_HS' => '03011195',
                'PELABUHAN' => '14243.a', 'PEL_MUAT' => '', 'PROVPOD' => '14', 'PROVORIG' => '1471',
                'NEGARA' => '', 'NGRTUJUAN' => 'MY', 'OILGRP' => '0', 'NETTO' => '12.50', 'FOB' => '250.50',
            ],
        ]);

        // DbfIngestionService dibangun manual dengan 2 argumen (kompatibilitas mundur)
        $ingestion = new DbfIngestionService(
            new DbfUploadValidationService(
                app(ExportDistributionDbfParser::class),
                app(ImportDistributionDbfParser::class),
                app(ExportNeracaDbfParser::class),
                app(ImportNeracaDbfParser::class)
            ),
            app(TradeAggregationService::class)
        );

        $res = $ingestion->ingest($dbfPath, 'eks_dist_2605.dbf', 'distribusi', 'ekspor', (int) $admin->id, 'PRIVATE');
        $tx = DB::table('distribusi_transactions')->where('batch_id', $res['batch_id'])->first();

        $this->assertNotNull($tx);
        $this->assertSame($ids['hsValidId'], (int) $tx->hs_id);
        $this->assertSame($ids['negMyId'], (int) $tx->negara_id);
        $this->assertSame($ids['port14243a'], (int) $tx->pelabuhan_id);

        // Uji juga jalur DistributionUploadService::processAndStore() pada periode 2027-07 (bebas tabrakan fixture)
        $distStoreDbf = $this->createBinaryDbf($schema, [
            [
                'YEAR' => '2027', 'MTH' => '07', 'KODE_HS' => '03011195',
                'PELABUHAN' => '', 'PEL_MUAT' => 'IDENO', 'PROVPOD' => '14', 'PROVORIG' => '1471',
                'NEGARA' => '', 'NGRTUJUAN' => 'MY', 'OILGRP' => '0', 'NETTO' => '15.00', 'FOB' => '300.00',
            ],
        ]);
        $distSvc = new DistributionUploadService(
            app(ExportDistributionParser::class),
            app(ImportDistributionParser::class),
            app(TradeAggregationService::class)
        );
        $distStored = $distSvc->processAndStore($distStoreDbf, 'eks_dist_2707.dbf', 'ekspor', (int) $admin->id, false, 'PRIVATE');
        $distTx = DB::table('distribusi_transactions')->where('batch_id', $distStored['batch_id'])->first();
        $this->assertNotNull($distTx);
        $this->assertSame($ids['hsValidId'], (int) $distTx->hs_id);
        $this->assertSame($ids['negMyId'], (int) $distTx->negara_id);
        $this->assertSame($ids['portEno'], (int) $distTx->pelabuhan_id);
    }

    public function test_excel_transaction_parser_and_preview_controller_enforce_hs8_leading_zero_and_iso2(): void
    {
        $ids = $this->seedLookupFixtures();
        $admin = User::where('role_id', 1)->firstOrFail();

        // 1. Excel valid: HS leading zero '03011195' (string), negara ISO2 'MY', pelabuhan 'IDENO'
        $validXlsx = tempnam(sys_get_temp_dir(), 'sidatex_xlsx_ok_') . '.xlsx';
        $this->tempFiles[] = $validXlsx;

        $ss = new Spreadsheet();
        $sheet = $ss->getActiveSheet();
        $sheet->setTitle('Ekspor');
        $sheet->fromArray(
            ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVORIG', 'PELABUHAN', 'FOB (US$)', 'NETTO (KG)'],
            null,
            'A1'
        );
        $sheet->setCellValueExplicit('A2', '06', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('B2', '2026', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('C2', '03011195', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('D2', 'MY', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('E2', '1471', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('F2', '14243.a', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('G2', '1000.50', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('H2', '250.25', DataType::TYPE_STRING);
        (new Xlsx($ss))->save($validXlsx);

        $previewRes = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => new UploadedFile(
                $validXlsx,
                'ok.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            ),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $previewRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.preview_sample.0.is_mapped', true)
            ->assertJsonPath('data.preview_sample.0.negara', 'Malaysia')
            ->assertJsonPath('data.preview_sample.0.pelabuhan', 'Pelabuhan 14243.a Khusus');

        $batchId = DB::table('data_batches')->insertGetId([
            'nama_file' => 'ok.xlsx',
            'jenis_data' => 'Ekspor',
            'periode_tahun' => '2026',
            'periode_bulan' => '06',
            'tipe_sumber' => 'distribusi',
            'ukuran_file' => '0.01',
            'status' => 'PRIVATE',
            'uploaded_by' => $admin->id,
            'uploaded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $excelParser = new ExcelTransactionParser();
        $inserted = $excelParser->parseAndInsert($validXlsx, $batchId, 'Ekspor');
        $this->assertSame(1, $inserted);

        $tx = DB::table('distribusi_transactions')->where('batch_id', $batchId)->first();
        $this->assertSame($ids['hsValidId'], (int) $tx->hs_id);
        $this->assertSame($ids['negMyId'], (int) $tx->negara_id);
        $this->assertSame($ids['port14243a'], (int) $tx->pelabuhan_id);

        // 2. Excel dengan HS placeholder 6 digit '010000' -> wajib ditolak di preview maupun parser!
        $badXlsx = tempnam(sys_get_temp_dir(), 'sidatex_xlsx_bad_') . '.xlsx';
        $this->tempFiles[] = $badXlsx;

        $ssBad = new Spreadsheet();
        $sheetBad = $ssBad->getActiveSheet();
        $sheetBad->setTitle('Ekspor');
        $sheetBad->fromArray(
            ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVORIG', 'FOB (US$)', 'NETTO (KG)'],
            null,
            'A1'
        );
        $sheetBad->setCellValueExplicit('A2', '06', DataType::TYPE_STRING);
        $sheetBad->setCellValueExplicit('B2', '2026', DataType::TYPE_STRING);
        $sheetBad->setCellValueExplicit('C2', '010000', DataType::TYPE_STRING);
        $sheetBad->setCellValueExplicit('D2', '124', DataType::TYPE_STRING);
        $sheetBad->setCellValueExplicit('E2', '1471', DataType::TYPE_STRING);
        $sheetBad->setCellValueExplicit('F2', '100', DataType::TYPE_STRING);
        $sheetBad->setCellValueExplicit('G2', '10', DataType::TYPE_STRING);
        (new Xlsx($ssBad))->save($badXlsx);

        $badPreview = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => new UploadedFile(
                $badXlsx,
                'bad.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            ),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $badPreview->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertStringContainsString('Master HS8', (string) $badPreview->json('message'));

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Master HS8 resmi');
        $excelParser->parseAndInsert($badXlsx, $batchId, 'Ekspor');
    }

    public function test_neraca_upload_service_enforces_hs8_leading_zero_rejects_placeholders_and_supports_iso2(): void
    {
        $this->seedLookupFixtures();

        DB::table('master_hs')->updateOrInsert(
            ['hs_code' => '99887766'],
            [
                'hs2' => '99',
                'hs2_desc' => 'Placeholder Marked',
                'comm_desc' => 'Marked Placeholder 8 Digit',
                'oilgrp_code' => 0,
                'oilgrp_desc' => 'NON MIGAS',
                'bec_desc' => null,
                'sektor' => 'LAINNYA',
                'is_placeholder' => true,
            ]
        );

        $neracaXlsx = tempnam(sys_get_temp_dir(), 'sidatex_neraca_xlsx_') . '.xlsx';
        $this->tempFiles[] = $neracaXlsx;

        $ss = new Spreadsheet();
        $sheet = $ss->getActiveSheet();
        $sheet->setTitle('RawDataEkspor');
        $sheet->fromArray(
            ['BULAN', 'TAHUN', 'PROPINSI', 'HS', 'NEGARA', 'BERAT', 'NILAI', 'PROPASAL'],
            null,
            'A1'
        );

        // Baris 2: HS8 leading zero ('03011195'), Negara BPS ('124') -> valid penuh
        $sheet->setCellValueExplicit('A2', '01', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('B2', '2026', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('C2', '14', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('D2', '03011195', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('E2', '124', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('F2', '100.500', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('G2', '500.25', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('H2', 'Kota Pekanbaru', DataType::TYPE_STRING);

        // Baris 3: Placeholder HS2 6 digit ('010000'), Negara ISO2 fallback ('my') -> 010000 wajib ditolak, MY cocok via kode_2
        $sheet->setCellValueExplicit('A3', '01', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('B3', '2026', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('C3', '14', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('D3', '010000', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('E3', 'my', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('F3', '20.000', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('G3', '100.00', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('H3', 'Kota Pekanbaru', DataType::TYPE_STRING);

        // Baris 4: HS 8-digit berflag is_placeholder=true ('99887766') & 'ZZ' (hanya di nation) -> keduanya ditolak
        $sheet->setCellValueExplicit('A4', '01', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('B4', '2026', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('C4', '14', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('D4', '99887766', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('E4', 'ZZ', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('F4', '10.000', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('G4', '50.00', DataType::TYPE_STRING);
        $sheet->setCellValueExplicit('H4', 'Kota Pekanbaru', DataType::TYPE_STRING);

        (new Xlsx($ss))->save($neracaXlsx);

        $neracaSvc = new NeracaUploadService();
        $preview = $neracaSvc->generatePreview($neracaXlsx, 'ekspor', 10);

        $this->assertTrue($preview['success']);
        $this->assertSame(3, $preview['valid_rows_count']);
        $this->assertSame('650.25', $preview['totals']['total_nilai']);
        $this->assertSame('130.500', $preview['totals']['total_berat_kg']);

        $warnings = $preview['dimensions']['mapping_warnings'];
        $this->assertNotContains('03011195', $warnings['unregistered_hs']);
        $this->assertContains('010000', $warnings['unregistered_hs']);
        $this->assertContains('99887766', $warnings['unregistered_hs']);

        // '124' & 'my' harus cocok; hanya 'ZZ' (kolom nation saja) yang tidak terdaftar
        $this->assertSame(['ZZ'], $warnings['unregistered_countries']);
        $this->assertSame(1, $warnings['unregistered_countries_count']);
    }

    public function test_brs_data_processing_does_not_pass_null_nilai_to_bcadd_for_unmapped_hs(): void
    {
        $this->seedLookupFixtures();

        $schema = [
            ['name' => 'YEAR', 'type' => 'C', 'length' => 4],
            ['name' => 'MTH', 'type' => 'C', 'length' => 2],
            ['name' => 'KODE_HS', 'type' => 'C', 'length' => 8],
            ['name' => 'PELABUHAN', 'type' => 'C', 'length' => 8],
            ['name' => 'PEL_MUAT', 'type' => 'C', 'length' => 5],
            ['name' => 'PROVPOD', 'type' => 'C', 'length' => 2],
            ['name' => 'PROVORIG', 'type' => 'C', 'length' => 4],
            ['name' => 'NEGARA', 'type' => 'C', 'length' => 3],
            ['name' => 'NGRTUJUAN', 'type' => 'C', 'length' => 2],
            ['name' => 'OILGRP', 'type' => 'C', 'length' => 1],
            ['name' => 'NETTO', 'type' => 'C', 'length' => 15],
            ['name' => 'FOB', 'type' => 'C', 'length' => 15],
        ];

        $dbfPath = $this->createBinaryDbf($schema, [
            // Baris 1: HS unmapped ('99999991') + FOB kosong/null + NETTO kosong/null -> tidak boleh memanggil bcadd(..., null)
            [
                'YEAR' => '2026', 'MTH' => '08', 'KODE_HS' => '99999991',
                'PELABUHAN' => '', 'PEL_MUAT' => 'IDPER', 'PROVPOD' => '14', 'PROVORIG' => '1471',
                'NEGARA' => '124', 'NGRTUJUAN' => 'MY', 'OILGRP' => '0', 'NETTO' => '', 'FOB' => '',
            ],
            // Baris 2: HS unmapped ('99999992') + nilai valid -> masuk ke total_nilai_usd & unmapped summary tanpa error
            [
                'YEAR' => '2026', 'MTH' => '08', 'KODE_HS' => '99999992',
                'PELABUHAN' => '', 'PEL_MUAT' => 'IDPER', 'PROVPOD' => '14', 'PROVORIG' => '1471',
                'NEGARA' => '124', 'NGRTUJUAN' => 'MY', 'OILGRP' => '0', 'NETTO' => '10.00', 'FOB' => '123.45',
            ],
        ]);

        $res = app(BrsDataProcessingService::class)->validateAndEnrich(
            $dbfPath,
            'eks_neraca_null_unmapped_2608.dbf',
            'neraca',
            'ekspor',
            ['sample_limit' => 5]
        );

        $this->assertSame(2, $res['meta']['total_baris']);
        $this->assertSame(1, $res['meta']['baris_valid']);
        $this->assertSame(1, $res['meta']['baris_invalid']);
        $this->assertSame(1, $res['meta']['numeric_error_count']);
        $this->assertSame('123.450000', $res['kpi']['total_nilai_usd']);
        $this->assertSame(2, $res['unmapped']['count']);
        $this->assertSame('123.450000', $res['unmapped']['total_nilai_usd']);
        $this->assertSame('null', $res['sample_rows'][0]['nilai_status']);
        $this->assertNull($res['sample_rows'][0]['nilai_usd']);
    }

    public function test_excel_preview_and_storage_are_consistent_beyond_row_50_and_reject_ambiguous_ports(): void
    {
        $this->seedLookupFixtures();
        $admin = User::where('role_id', 1)->firstOrFail();
        $excelParser = new ExcelTransactionParser();

        // Kasus A: Baris 2..55 valid, tetapi baris 56 (melewati batas lama 50 baris) memakai HS placeholder '010000'
        $beyond50Xlsx = tempnam(sys_get_temp_dir(), 'sidatex_xlsx_row56_') . '.xlsx';
        $this->tempFiles[] = $beyond50Xlsx;

        $ss56 = new Spreadsheet();
        $sheet56 = $ss56->getActiveSheet();
        $sheet56->setTitle('Ekspor');
        $sheet56->fromArray(
            ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVORIG', 'PELABUHAN', 'FOB (US$)', 'NETTO (KG)'],
            null,
            'A1'
        );

        for ($r = 2; $r <= 56; $r++) {
            $hsVal = ($r === 56) ? '010000' : '03011195';
            $sheet56->setCellValueExplicit("A{$r}", '06', DataType::TYPE_STRING);
            $sheet56->setCellValueExplicit("B{$r}", '2026', DataType::TYPE_STRING);
            $sheet56->setCellValueExplicit("C{$r}", $hsVal, DataType::TYPE_STRING);
            $sheet56->setCellValueExplicit("D{$r}", '124', DataType::TYPE_STRING);
            $sheet56->setCellValueExplicit("E{$r}", '1471', DataType::TYPE_STRING);
            $sheet56->setCellValueExplicit("F{$r}", '14243.a', DataType::TYPE_STRING);
            $sheet56->setCellValueExplicit("G{$r}", '10.00', DataType::TYPE_STRING);
            $sheet56->setCellValueExplicit("H{$r}", '5.00', DataType::TYPE_STRING);
        }
        (new Xlsx($ss56))->save($beyond50Xlsx);

        $previewRow56 = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => new UploadedFile(
                $beyond50Xlsx,
                'row56_bad_hs.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            ),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $previewRow56->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertStringContainsString('Baris 56', (string) $previewRow56->json('message'));

        // Kasus B: Pelabuhan ambigu ('14991') wajib ditolak sebagai masalah validasi di preview maupun storage
        $ambigPortXlsx = tempnam(sys_get_temp_dir(), 'sidatex_xlsx_ambig_port_') . '.xlsx';
        $this->tempFiles[] = $ambigPortXlsx;

        $ssAmbig = new Spreadsheet();
        $sheetAmbig = $ssAmbig->getActiveSheet();
        $sheetAmbig->setTitle('Ekspor');
        $sheetAmbig->fromArray(
            ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVORIG', 'PELABUHAN', 'FOB (US$)', 'NETTO (KG)'],
            null,
            'A1'
        );
        $sheetAmbig->setCellValueExplicit('A2', '06', DataType::TYPE_STRING);
        $sheetAmbig->setCellValueExplicit('B2', '2026', DataType::TYPE_STRING);
        $sheetAmbig->setCellValueExplicit('C2', '03011195', DataType::TYPE_STRING);
        $sheetAmbig->setCellValueExplicit('D2', '124', DataType::TYPE_STRING);
        $sheetAmbig->setCellValueExplicit('E2', '1471', DataType::TYPE_STRING);
        $sheetAmbig->setCellValueExplicit('F2', '14991', DataType::TYPE_STRING);
        $sheetAmbig->setCellValueExplicit('G2', '100.00', DataType::TYPE_STRING);
        $sheetAmbig->setCellValueExplicit('H2', '20.00', DataType::TYPE_STRING);
        (new Xlsx($ssAmbig))->save($ambigPortXlsx);

        $previewAmbig = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => new UploadedFile(
                $ambigPortXlsx,
                'ambig_port.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            ),
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Distribusi',
        ]);
        $previewAmbig->assertStatus(422)
            ->assertJsonPath('success', false);
        $this->assertStringContainsString('ambigu', strtolower((string) $previewAmbig->json('message')));

        $batchId = DB::table('data_batches')->insertGetId([
            'nama_file' => 'ambig_port.xlsx',
            'jenis_data' => 'Ekspor',
            'periode_tahun' => '2026',
            'periode_bulan' => '06',
            'tipe_sumber' => 'distribusi',
            'ukuran_file' => '0.01',
            'status' => 'PRIVATE',
            'uploaded_by' => $admin->id,
            'uploaded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('ambigu');
        $excelParser->parseAndInsert($ambigPortXlsx, $batchId, 'Ekspor');
    }
}
