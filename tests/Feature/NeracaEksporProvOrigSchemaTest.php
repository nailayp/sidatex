<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\BrsDataProcessingService;
use App\Services\DbfUploadValidationService;
use App\Services\Parsers\ExportNeracaDbfParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class NeracaEksporProvOrigSchemaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $activeDriver = DB::connection()->getDriverName();
        $activeDb = DB::connection()->getDatabaseName();
        if ($activeDriver !== 'sqlite' || $activeDb !== ':memory:') {
            throw new \RuntimeException(
                "UNSAFE TEST DATABASE: Driver '{$activeDriver}' DB '{$activeDb}', expected SQLite ':memory:'!"
            );
        }
    }

    public function test_parser_accepts_v1_provpod_and_v2_provorig2_without_fabricating_missing_column(): void
    {
        $parser = app(ExportNeracaDbfParser::class);

        $v1Expected = [
            '14_Atap_ekspor_2601_PROVORIG_based.DBF' => ['bulan' => '01', 'rows' => 915],
            '14_Atap_ekspor_2602_PROVORIG_based.DBF' => ['bulan' => '02', 'rows' => 883],
            '14_Atap_ekspor_2603_PROVORIG_based.DBF' => ['bulan' => '03', 'rows' => 872],
            '14_Atap_ekspor_2604_PROVORIG_based.DBF' => ['bulan' => '04', 'rows' => 949],
            '14_Atap_ekspor_2605_PROVORIG_based.DBF' => ['bulan' => '05', 'rows' => 916],
        ];

        foreach ($v1Expected as $filename => $spec) {
            $path = base_path("referensi_bps/ekspor_neraca/2026/{$filename}");
            $this->assertFileExists($path);

            $meta = $parser->inspect($path, $filename);
            $this->assertSame('provpod_v1', $meta['schema_variant']);
            $this->assertSame(2026, (int) $meta['tahun']);
            $this->assertSame((int) $spec['bulan'], (int) $meta['bulan']);
            $this->assertSame($spec['rows'], $meta['total_baris']);

            $first = iterator_to_array($parser->parseStream($path, 1, 0, $filename))[0];
            $this->assertSame('provpod_v1', $first['schema_variant']);
            $this->assertNull($first['provorig2'], 'v1 must not fabricate PROVORIG2.');
            $this->assertSame('14', $first['provpod']);
            $this->assertSame('14', $first['provinsi_id_code']);
            $this->assertNotEmpty($first['provorig']);
            $this->assertSame($first['provorig'], $first['kabkota_code']);
            $this->assertStringStartsWith('14', $first['provorig']);
            $this->assertSame(4, strlen($first['provorig']));
        }

        foreach (['14_Atap_ekspor_2606_PROVORIG_based.DBF' => '06', '14_Atap_ekspor_2609_PROVORIG_based.DBF' => '09'] as $filename => $bulan) {
            $path = base_path("referensi_bps/ekspor_neraca/2026/{$filename}");
            $this->assertFileExists($path);

            $meta = $parser->inspect($path, $filename);
            $this->assertSame('provorig2_v2', $meta['schema_variant']);
            $this->assertSame(2026, (int) $meta['tahun']);
            $this->assertSame((int) $bulan, (int) $meta['bulan']);

            $first = iterator_to_array($parser->parseStream($path, 1, 0, $filename))[0];
            $this->assertSame('provorig2_v2', $first['schema_variant']);
            $this->assertSame('14', $first['provorig2']);
            $this->assertNull($first['provpod'], 'v2 must not fabricate PROVPOD.');
            $this->assertSame('14', $first['provinsi_id_code']);
            $this->assertSame($first['provorig'], $first['kabkota_code']);
        }
    }

    public function test_jan_to_may_2026_neraca_ekspor_validate_with_non_null_kabkota_and_dumai_1473(): void
    {
        $validator = app(DbfUploadValidationService::class);
        $brsService = app(BrsDataProcessingService::class);
        $parser = app(ExportNeracaDbfParser::class);

        $dumaiId = DB::table('master_kabkota')->where('kode_kabkota', '1472')->value('kabkota_id');
        $this->assertNotNull($dumaiId, 'Kota Dumai (1472) must exist in master_kabkota.');

        $periods = [
            '14_Atap_ekspor_2601_PROVORIG_based.DBF' => [1, 915, '1852636876.110100', '2317314890.296000'],
            '14_Atap_ekspor_2602_PROVORIG_based.DBF' => [2, 883, '1844435404.936900', '2165169977.502500'],
            '14_Atap_ekspor_2603_PROVORIG_based.DBF' => [3, 872, '1589820475.655900', '1915068129.483000'],
            '14_Atap_ekspor_2604_PROVORIG_based.DBF' => [4, 949, '1767913603.503500', '2085803482.944000'],
            '14_Atap_ekspor_2605_PROVORIG_based.DBF' => [5, 916, '1577510370.525800', '1875267436.812900'],
        ];

        foreach ($periods as $filename => [$expectedMonth, $expectedRows, $expectedFob, $expectedNetto]) {
            $path = base_path("referensi_bps/ekspor_neraca/2026/{$filename}");

            $preview = $validator->validateAndPreview($path, $filename, 'neraca', 'ekspor', 5);
            $this->assertSame(2026, (int) $preview['tahun']);
            $this->assertSame($expectedMonth, (int) $preview['bulan']);
            $this->assertSame($expectedRows, $preview['baris_valid']);
            $this->assertSame(0, $preview['baris_invalid']);
            $this->assertNotEmpty($preview['dashboard_simulation']['top_kabkota']);

            $brs = $brsService->validateAndEnrich($path, $filename, 'neraca', 'ekspor', ['sample_limit' => 5]);
            $this->assertSame($expectedRows, $brs['meta']['baris_valid']);
            $this->assertSame(0, $brs['meta']['baris_invalid']);
            $this->assertSame($expectedFob, $brs['kpi']['total_nilai_usd']);
            $this->assertSame($expectedNetto, $brs['kpi']['total_berat_kg']);
            $this->assertNotEmpty($brs['top_kabkota']);

            $rawDumai1473 = 0;
            foreach ($parser->parseStream($path, null, 0, $filename) as $parsedRow) {
                if (($parsedRow['provorig'] ?? '') === '1473') {
                    $rawDumai1473++;
                }
            }
            $this->assertGreaterThan(0, $rawDumai1473, "{$filename} should contain PROVORIG 1473 records.");

            $mappedDumai = 0;
            foreach ($brs['enriched_rows'] as $row) {
                $this->assertNotNull($row['kabkota_id'], "{$filename}: kabkota_id must not be null.");
                if ((int) $row['kabkota_id'] === (int) $dumaiId) {
                    $mappedDumai++;
                }
            }
            $this->assertSame($rawDumai1473, $mappedDumai, "{$filename}: every PROVORIG 1473 row must map to Kota Dumai.");
        }
    }

    public function test_http_upload_preview_and_process_jan_2026_neraca_ekspor_persists_valid_transactions(): void
    {
        Storage::fake('local');
        $admin = User::where('role_id', 1)->firstOrFail();

        $filename = '14_Atap_ekspor_2601_PROVORIG_based.DBF';
        $path = base_path("referensi_bps/ekspor_neraca/2026/{$filename}");
        $this->assertFileExists($path);

        DB::beginTransaction();
        try {
            $previewFile = new UploadedFile($path, $filename, 'application/octet-stream', null, true);
            $previewRes = $this->actingAs($admin)->postJson(route('upload.preview'), [
                'excel_file_final' => $previewFile,
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'Neraca',
            ]);

            $previewRes->assertStatus(200)
                ->assertJsonPath('success', true)
                ->assertJsonPath('sumber_data', 'neraca')
                ->assertJsonPath('jenis_data', 'Ekspor')
                ->assertJsonPath('tahun', 2026)
                ->assertJsonPath('bulan', 1)
                ->assertJsonPath('jumlah_baris', 915)
                ->assertJsonPath('data.baris_valid', 915)
                ->assertJsonPath('data.baris_invalid', 0);

            $processFile = new UploadedFile($path, $filename, 'application/octet-stream', null, true);
            $processRes = $this->actingAs($admin)->postJson(route('upload.process'), [
                'excel_file_final' => $processFile,
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'Neraca',
                'status_final' => 'PRIVATE',
            ]);

            $processRes->assertStatus(200)
                ->assertJsonPath('success', true);

            $batch = DB::table('data_batches')
                ->where('tipe_sumber', 'neraca')
                ->where('jenis_data', 'Ekspor')
                ->where('periode_tahun', '2026')
                ->where('periode_bulan', '01')
                ->orderByDesc('batch_id')
                ->first();

            $this->assertNotNull($batch);
            $this->assertSame('PRIVATE', $batch->status);

            $savedCount = DB::table('neraca_transactions')
                ->where('batch_id', $batch->batch_id)
                ->count();
            $nullKabCount = DB::table('neraca_transactions')
                ->where('batch_id', $batch->batch_id)
                ->whereNull('kabkota_id')
                ->count();

            $this->assertSame(915, $savedCount);
            $this->assertSame(0, $nullKabCount);
        } finally {
            DB::rollBack();
        }
    }

    public function test_rejects_neraca_ekspor_dbf_missing_both_provorig2_and_provpod(): void
    {
        $tmpPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'invalid_missing_prov_' . uniqid('', true) . '.dbf';

        try {
            $this->createSyntheticDbf(
                $tmpPath,
                [
                    ['name' => 'YEAR', 'type' => 'C', 'length' => 4],
                    ['name' => 'MTH', 'type' => 'C', 'length' => 2],
                    ['name' => 'KODE_HS', 'type' => 'C', 'length' => 8],
                    ['name' => 'PEL_MUAT', 'type' => 'C', 'length' => 5],
                    ['name' => 'PROVORIG', 'type' => 'C', 'length' => 4],
                    ['name' => 'NGRTUJUAN', 'type' => 'C', 'length' => 3],
                    ['name' => 'NETTO', 'type' => 'N', 'length' => 16, 'decimals' => 4],
                    ['name' => 'FOB', 'type' => 'N', 'length' => 16, 'decimals' => 4],
                ],
                [
                    [
                        'YEAR' => '2026',
                        'MTH' => '01',
                        'KODE_HS' => '15119020',
                        'PEL_MUAT' => 'IDDUM',
                        'PROVORIG' => '1473',
                        'NGRTUJUAN' => '528',
                        'NETTO' => '100.0000',
                        'FOB' => '250.0000',
                    ],
                ]
            );

            $parser = app(ExportNeracaDbfParser::class);
            $this->expectException(\Exception::class);
            $this->expectExceptionMessage('PROVORIG2 atau PROVPOD');
            $parser->inspect($tmpPath, 'invalid_missing_prov.dbf');
        } finally {
            @unlink($tmpPath);
        }
    }

    public function test_rejects_neraca_ekspor_rows_with_non_riau_province_or_invalid_provorig(): void
    {
        $tmpPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'invalid_region_rows_' . uniqid('', true) . '.dbf';

        try {
            $this->createSyntheticDbf(
                $tmpPath,
                [
                    ['name' => 'YEAR', 'type' => 'C', 'length' => 4],
                    ['name' => 'MTH', 'type' => 'C', 'length' => 2],
                    ['name' => 'KODE_HS', 'type' => 'C', 'length' => 8],
                    ['name' => 'PEL_MUAT', 'type' => 'C', 'length' => 5],
                    ['name' => 'PROVPOD', 'type' => 'C', 'length' => 2],
                    ['name' => 'PROVORIG', 'type' => 'C', 'length' => 4],
                    ['name' => 'NGRTUJUAN', 'type' => 'C', 'length' => 3],
                    ['name' => 'NETTO', 'type' => 'N', 'length' => 16, 'decimals' => 4],
                    ['name' => 'FOB', 'type' => 'N', 'length' => 16, 'decimals' => 4],
                ],
                [
                    [
                        'YEAR' => '2026',
                        'MTH' => '01',
                        'KODE_HS' => '15119020',
                        'PEL_MUAT' => 'IDDUM',
                        'PROVPOD' => '12', // Sumatera Utara, bukan Riau (14)
                        'PROVORIG' => '1473',
                        'NGRTUJUAN' => '528',
                        'NETTO' => '100.0000',
                        'FOB' => '250.0000',
                    ],
                    [
                        'YEAR' => '2026',
                        'MTH' => '01',
                        'KODE_HS' => '15119020',
                        'PEL_MUAT' => 'IDDUM',
                        'PROVPOD' => '14',
                        'PROVORIG' => '1271', // Medan, bukan kab/kota Riau (14xx)
                        'NGRTUJUAN' => '528',
                        'NETTO' => '100.0000',
                        'FOB' => '250.0000',
                    ],
                ]
            );

            $validator = app(DbfUploadValidationService::class);
            $valRes = $validator->validateAndPreview($tmpPath, 'invalid_region_rows.dbf', 'neraca', 'ekspor', 5);
            $this->assertSame(2, $valRes['total_baris']);
            $this->assertSame(0, $valRes['baris_valid']);
            $this->assertSame(2, $valRes['baris_invalid']);

            $brsService = app(BrsDataProcessingService::class);
            $brsRes = $brsService->validateAndEnrich($tmpPath, 'invalid_region_rows.dbf', 'neraca', 'ekspor', ['sample_limit' => 5]);
            $this->assertSame(0, $brsRes['meta']['baris_valid']);
            $this->assertSame(2, $brsRes['meta']['baris_invalid']);
        } finally {
            @unlink($tmpPath);
        }
    }

    /**
     * Minimal binary dBase III DBF writer for schema regression tests.
     *
     * @param array<int, array{name:string, type:string, length:int, decimals?:int}> $fields
     * @param array<int, array<string, string|int|float>> $rows
     */
    private function createSyntheticDbf(string $path, array $fields, array $rows): void
    {
        $numFields = count($fields);
        $headerLength = 32 + ($numFields * 32) + 1;
        $recordLength = 1; // deletion flag byte
        foreach ($fields as $f) {
            $recordLength += $f['length'];
        }

        $header = pack(
            'CCCCVvvxxxxxxxxxxxxxxxxxxxx',
            0x03, // dBase III without memo
            26,   // year - 1900 (2026 -> 126 mod 256, or simply 26)
            1,
            1,
            count($rows),
            $headerLength,
            $recordLength
        );

        foreach ($fields as $f) {
            $namePadded = str_pad(substr($f['name'], 0, 10), 11, "\x00");
            $decimals = $f['decimals'] ?? 0;
            $header .= $namePadded
                . $f['type']
                . pack('V', 0)
                . pack('CC', $f['length'], $decimals)
                . str_repeat("\x00", 14);
        }
        $header .= "\x0D";

        $body = '';
        foreach ($rows as $row) {
            $rec = ' '; // active record flag
            foreach ($fields as $f) {
                $val = (string) ($row[$f['name']] ?? '');
                if ($f['type'] === 'N') {
                    $rec .= str_pad(substr($val, -$f['length']), $f['length'], ' ', STR_PAD_LEFT);
                } else {
                    $rec .= str_pad(substr($val, 0, $f['length']), $f['length'], ' ', STR_PAD_RIGHT);
                }
            }
            $body .= $rec;
        }
        $body .= "\x1A";

        file_put_contents($path, $header . $body);
    }
}
