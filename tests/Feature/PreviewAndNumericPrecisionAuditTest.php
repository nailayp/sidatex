<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\BrsDataProcessingService;
use App\Services\DbfReaderService;
use App\Services\ExcelTransactionParser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class PreviewAndNumericPrecisionAuditTest extends TestCase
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

    public function test_http_preview_all_four_dbf_types_returns_non_zero_sample_rows_matching_source(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();
        $reader = app(DbfReaderService::class);

        $cases = [
            ['referensi_bps/ekspor_neraca/2026/14_Atap_ekspor_2601_PROVORIG_based.DBF', 'Neraca', 'Ekspor', 'FOB', 'NETTO'],
            ['referensi_bps/ekspor_neraca/2026/14_Atap_ekspor_2609_PROVORIG_based.DBF', 'Neraca', 'Ekspor', 'FOB', 'NETTO'],
            ['referensi_bps/ekspor_distribusi/2026/14_Atap_ekspor_2601_POD_based.DBF', 'Distribusi', 'Ekspor', 'FOB', 'NETTO'],
            ['referensi_bps/impor_neraca/2026/14_impor_atap_kppbc_0126.DBF', 'Neraca', 'Impor', 'N0126', 'B0126'],
            ['referensi_bps/impor_distribusi/2026/14_impor_atap_kdprov_0126.DBF', 'Distribusi', 'Impor', 'N0126', 'B0126'],
        ];

        foreach ($cases as [$relPath, $sumber, $jenis, $valCol, $volCol]) {
            $fullPath = base_path($relPath);
            $this->assertFileExists($fullPath);
            $filename = basename($fullPath);

            $rawFirstRecords = [];
            $expectedValSum = '0.000000';
            $expectedVolSum = '0.000000';
            foreach ($reader->streamRecords($fullPath, null, 0, true) as $rec) {
                $v = DbfReaderService::sanitizeDecimalString($rec[$valCol] ?? null, 6);
                $w = DbfReaderService::sanitizeDecimalString($rec[$volCol] ?? null, 6);
                $expectedValSum = bcadd($expectedValSum, $v, 6);
                $expectedVolSum = bcadd($expectedVolSum, $w, 6);
                if (count($rawFirstRecords) < 10) {
                    $rawFirstRecords[] = ['nilai' => $v, 'berat' => $w];
                }
            }

            $file = new UploadedFile($fullPath, $filename, 'application/octet-stream', null, true);
            $res = $this->actingAs($admin)->postJson(route('upload.preview'), [
                'excel_file_final' => $file,
                'sumber_data_final' => $sumber,
                'jenis_data_final' => $jenis,
            ]);

            $res->assertStatus(200)->assertJsonPath('success', true);
            $data = $res->json('data');

            $this->assertSame($expectedValSum, $data['total_nilai_usd_exact'], "{$filename}: KPI nilai exact mismatch.");
            $this->assertSame($expectedVolSum, $data['total_berat_kg_exact'], "{$filename}: KPI berat exact mismatch.");
            $this->assertNotEmpty($data['preview_sample'], "{$filename}: preview_sample empty.");

            foreach (array_slice($data['preview_sample'], 0, 10) as $idx => $sample) {
                $this->assertSame('ok', $sample['nilai_status']);
                $this->assertSame('ok', $sample['berat_status']);
                $this->assertNotSame('Komoditas Perdagangan', $sample['komoditas'], "{$filename}: generic commodity label fallback used.");
                $this->assertSame($rawFirstRecords[$idx]['nilai'], $sample['nilai_usd'], "{$filename} row {$idx} nilai_usd mismatch.");
                $this->assertSame($rawFirstRecords[$idx]['berat'], $sample['berat_kg'], "{$filename} row {$idx} berat_kg mismatch.");
                $this->assertGreaterThan(0, (float) $sample['nilai_usd'], "{$filename} row {$idx} unexpectedly zero.");
                $this->assertGreaterThan(0, (float) $sample['berat_kg'], "{$filename} row {$idx} unexpectedly zero.");
            }
        }
    }

    public function test_upload_data_preview_renderer_displays_real_values_and_distinguishes_zero_null_and_invalid(): void
    {
        $blade = file_get_contents(resource_path('views/upload-data.blade.php'));
        $this->assertIsString($blade);
        $this->assertStringContainsString('row.nilai_usd', $blade);
        $this->assertStringContainsString('row.berat_kg', $blade);
        $this->assertStringContainsString('row.komoditas', $blade);
        $this->assertStringContainsString('Format Tidak Valid', $blade);

        $neracaBlade = file_get_contents(resource_path('views/pages/neraca-upload.blade.php'));
        $this->assertIsString($neracaBlade);
        $this->assertStringContainsString("r.berat === null", $neracaBlade);
        $this->assertStringContainsString("r.nilai === null", $neracaBlade);

        // Execute renderPreviewPanel JS logic via Node using real Neraca Ekspor Jan 2026 preview + synthetic zero/null/invalid rows
        $admin = User::where('role_id', 1)->firstOrFail();
        $janPath = base_path('referensi_bps/ekspor_neraca/2026/14_Atap_ekspor_2601_PROVORIG_based.DBF');
        $file = new UploadedFile($janPath, '14_Atap_ekspor_2601_PROVORIG_based.DBF', 'application/octet-stream', null, true);
        $previewJson = $this->actingAs($admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $file,
            'sumber_data_final' => 'Neraca',
            'jenis_data_final' => 'Ekspor',
        ])->assertStatus(200)->json();

        preg_match('/<script(?:\s+[^>]*)?>(.*)<\/script>/s', $blade, $m);
        $this->assertNotEmpty($m[1] ?? '', 'Inline script block not found in upload-data.blade.php');
        $script = preg_replace('/\{\{.*?\}\}/', '/mock-route', $m[1]);

        $tmpJs = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'verify_upload_preview_' . uniqid('', true) . '.cjs';
        $payloadJson = json_encode($previewJson, JSON_THROW_ON_ERROR);

        $harness = <<<JS
const elements = {};
function makeEl(id) {
    return {
        id,
        style: {},
        className: '',
        textContent: '',
        _innerHTML: '',
        get innerHTML() { return this._innerHTML; },
        set innerHTML(v) { this._innerHTML = v; if (v === '') this.children = []; },
        value: 'mock',
        disabled: false,
        children: [],
        classList: { add: () => {}, remove: () => {} },
        addEventListener: () => {},
        scrollIntoView: () => {},
        appendChild(child) { this.children.push(child); },
    };
}
const document = {
    getElementById(id) {
        if (!elements[id]) elements[id] = makeEl(id);
        return elements[id];
    },
    querySelector: () => makeEl('qs'),
    createElement: (tag) => makeEl(tag),
};
{$script}
const realPayload = {$payloadJson};
renderPreviewPanel(realPayload);
const realRowsHtml = elements['tbodyPreviewSample'].children.map(c => c.innerHTML);
const realKpiNilai = elements['kpiTotalNilai'].textContent;
const realKpiExact = elements['kpiTotalNilaiExact'].textContent;

// Test synthetic zero vs null vs invalid rows
renderPreviewPanel({
    success: true,
    sumber_data: 'neraca',
    jenis_data: 'Ekspor',
    tahun: 2026,
    bulan: 1,
    data: {
        total_baris: 3,
        baris_valid: 1,
        baris_invalid: 2,
        total_nilai_usd: 0,
        total_nilai_usd_exact: '0.000000',
        total_berat_kg: 0,
        total_berat_kg_exact: '0.000000',
        total_nilai_juta_usd: 0,
        total_berat_ribu_ton: 0,
        preview_sample: [
            { hs: '15119020', komoditas: 'Sawit Nol Asli', negara: 'BELANDA', pelabuhan: 'DUMAI', mapping_status: 'mapped', nilai_usd: '0.000000', berat_kg: '0.000000', nilai_status: 'ok', berat_status: 'ok', status: 'VALID' },
            { hs: '15119020', komoditas: 'Sawit Null', negara: 'BELANDA', pelabuhan: 'DUMAI', mapping_status: 'mapped', nilai_usd: null, berat_kg: null, nilai_status: 'null', berat_status: 'null', status: 'ERROR', pesan: 'null' },
            { hs: '15119020', komoditas: 'Sawit Corrupt', negara: 'BELANDA', pelabuhan: 'DUMAI', mapping_status: 'mapped', nilai_usd: null, berat_kg: null, nilai_status: 'invalid', berat_status: 'invalid', nilai_raw: 'ABC', berat_raw: '***', status: 'ERROR', pesan: 'invalid' },
        ]
    }
});
const synthRowsHtml = elements['tbodyPreviewSample'].children.map(c => c.innerHTML);
console.log(JSON.stringify({
    realKpiNilai,
    realKpiExact,
    realFirstRow: realRowsHtml[0] || '',
    realCount: realRowsHtml.length,
    synthZeroRow: synthRowsHtml[0] || '',
    synthNullRow: synthRowsHtml[1] || '',
    synthInvalidRow: synthRowsHtml[2] || '',
    synthBarisValid: elements['kpiBarisValid'].textContent,
}));
JS;

        file_put_contents($tmpJs, $harness);
        try {
            $output = shell_exec('node ' . escapeshellarg($tmpJs) . ' 2>&1');
            $this->assertNotNull($output);
            $decoded = json_decode(trim($output), true);
            $this->assertIsArray($decoded, "Node execution failed: {$output}");

            $this->assertSame(10, $decoded['realCount']);
            $this->assertStringNotContainsString('$0,00', $decoded['realFirstRow']);
            $this->assertStringNotContainsString('>0,00<', $decoded['realFirstRow']);
            $this->assertStringContainsString('1.852.636.876,1101', $decoded['realKpiExact']);

            // Genuine zero displays $0,00 and 0,00
            $this->assertStringContainsString('$0,00', $decoded['synthZeroRow']);
            $this->assertStringContainsString('>0,00<', $decoded['synthZeroRow']);

            // Null displays em-dash (—), NEVER 0,00
            $this->assertStringContainsString('&mdash;', $decoded['synthNullRow']);
            $this->assertStringNotContainsString('0,00', $decoded['synthNullRow']);

            // Invalid displays Format Tidak Valid, NEVER 0,00
            $this->assertStringContainsString('Format Tidak Valid', $decoded['synthInvalidRow']);
            $this->assertStringNotContainsString('0,00', $decoded['synthInvalidRow']);

            $this->assertSame('1 Valid', $decoded['synthBarisValid']);
        } finally {
            @unlink($tmpJs);
        }
    }

    public function test_parser_and_brs_service_distinguish_genuine_zero_null_unparseable_and_scientific_notation(): void
    {
        $tmpDbf = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'numeric_distinction_' . uniqid('', true) . '.dbf';
        $hsCode = (string) DB::table('master_hs')
            ->where('is_placeholder', false)
            ->whereRaw('LENGTH(TRIM(hs_code)) = 8')
            ->value('hs_code');
        $negaraKode = (string) DB::table('master_negara')->whereNotNull('kode_negara')->value('kode_negara');

        try {
            $this->createSyntheticDbf(
                $tmpDbf,
                [
                    ['name' => 'YEAR', 'type' => 'C', 'length' => 4],
                    ['name' => 'MTH', 'type' => 'C', 'length' => 2],
                    ['name' => 'KODE_HS', 'type' => 'C', 'length' => 8],
                    ['name' => 'PEL_MUAT', 'type' => 'C', 'length' => 5],
                    ['name' => 'PROVPOD', 'type' => 'C', 'length' => 2],
                    ['name' => 'PROVORIG', 'type' => 'C', 'length' => 4],
                    ['name' => 'NGRTUJUAN', 'type' => 'C', 'length' => 3],
                    ['name' => 'NEGARA', 'type' => 'C', 'length' => 3],
                    ['name' => 'NETTO', 'type' => 'C', 'length' => 16],
                    ['name' => 'FOB', 'type' => 'C', 'length' => 16],
                ],
                [
                    // Row 1: Genuine zero -> valid
                    ['YEAR' => '2026', 'MTH' => '01', 'KODE_HS' => $hsCode, 'PEL_MUAT' => 'IDDUM', 'PROVPOD' => '14', 'PROVORIG' => '1473', 'NGRTUJUAN' => $negaraKode, 'NEGARA' => $negaraKode, 'NETTO' => '0.00', 'FOB' => '0'],
                    // Row 2: Null/blank -> invalid, nilai_usd=null (NEVER coerced to 0)
                    ['YEAR' => '2026', 'MTH' => '01', 'KODE_HS' => $hsCode, 'PEL_MUAT' => 'IDDUM', 'PROVPOD' => '14', 'PROVORIG' => '1473', 'NGRTUJUAN' => $negaraKode, 'NEGARA' => $negaraKode, 'NETTO' => '', 'FOB' => ''],
                    // Row 3: Unparseable string -> invalid, nilai_usd=null in sample
                    ['YEAR' => '2026', 'MTH' => '01', 'KODE_HS' => $hsCode, 'PEL_MUAT' => 'IDDUM', 'PROVPOD' => '14', 'PROVORIG' => '1473', 'NGRTUJUAN' => $negaraKode, 'NEGARA' => $negaraKode, 'NETTO' => '***', 'FOB' => 'ABC'],
                    // Row 4: Scientific notation -> parsed without losing value
                    ['YEAR' => '2026', 'MTH' => '01', 'KODE_HS' => $hsCode, 'PEL_MUAT' => 'IDDUM', 'PROVPOD' => '14', 'PROVORIG' => '1473', 'NGRTUJUAN' => $negaraKode, 'NEGARA' => $negaraKode, 'NETTO' => '2.5E+3', 'FOB' => '1.25E+4'],
                ]
            );

            $brs = app(BrsDataProcessingService::class);
            $res = $brs->validateAndEnrich($tmpDbf, 'numeric_distinction.dbf', 'neraca', 'ekspor', ['sample_limit' => 10]);

            $this->assertSame(4, $res['meta']['total_baris']);
            $this->assertSame(2, $res['meta']['baris_valid']);
            $this->assertSame(2, $res['meta']['baris_invalid']);
            $this->assertSame(2, $res['meta']['numeric_error_count']);
            $this->assertSame('12500.000000', $res['kpi']['total_nilai_usd']);
            $this->assertSame('2500.000000', $res['kpi']['total_berat_kg']);

            $samples = $res['sample_rows'];
            $this->assertSame('ok', $samples[0]['nilai_status']);
            $this->assertSame('0.000000', $samples[0]['nilai_usd']);
            $this->assertSame('0.000000', $samples[0]['berat_kg']);

            $this->assertSame('null', $samples[1]['nilai_status']);
            $this->assertNull($samples[1]['nilai_usd']);
            $this->assertNull($samples[1]['berat_kg']);

            $this->assertSame('invalid', $samples[2]['nilai_status']);
            $this->assertNull($samples[2]['nilai_usd']);
            $this->assertSame('ABC', $samples[2]['nilai_raw']);

            $this->assertSame('ok', $samples[3]['nilai_status']);
            $this->assertSame('12500.000000', $samples[3]['nilai_usd']);
            $this->assertSame('2500.000000', $samples[3]['berat_kg']);

            // Attempting to persist a file with null/corrupt numeric rows must be blocked
            Storage::fake('local');
            $this->expectException(\Exception::class);
            $this->expectExceptionMessage('kosong/tidak valid');
            $brs->storeBatchAndTransactions($tmpDbf, 'numeric_distinction.dbf', 'neraca', 'ekspor', 1, 'PRIVATE');
        } finally {
            @unlink($tmpDbf);
        }
    }

    public function test_excel_preview_and_cif_impor_parser_preserve_non_zero_values_and_reject_null(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();
        $tmpXlsx = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'impor_cif_preview_' . uniqid('', true) . '.xlsx';
        $hsCode = (string) DB::table('master_hs')
            ->where('is_placeholder', false)
            ->whereRaw('LENGTH(TRIM(hs_code)) = 8')
            ->value('hs_code');
        $negaraKode = (string) DB::table('master_negara')->whereNotNull('kode_negara')->value('kode_negara');

        try {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle('Impor');
            $sheet->fromArray(
                [
                    ['BULAN', 'TAHUN', 'KODE HS', 'KODE_NGR', 'PROVORIG', 'CIF (US$)', 'NETTO (KG)'],
                    ['01', '2026', $hsCode, $negaraKode, '1471', '125430.75', '54321.125'],
                    ['01', '2026', $hsCode, $negaraKode, '1471', '0', '10.50'],
                ],
                null,
                'A1'
            );
            (new Xlsx($spreadsheet))->save($tmpXlsx);

            $uploaded = new UploadedFile($tmpXlsx, 'impor_cif.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
            $res = $this->actingAs($admin)->postJson(route('upload.preview'), [
                'excel_file_final' => $uploaded,
                'jenis_data_final' => 'Impor',
                'sumber_data_final' => 'Distribusi',
            ]);

            $res->assertStatus(200)
                ->assertJsonPath('success', true)
                ->assertJsonPath('format', 'EXCEL')
                ->assertJsonPath('data.total_nilai_usd_exact', '125430.750000')
                ->assertJsonPath('data.total_berat_kg_exact', '54331.625000')
                ->assertJsonPath('data.preview_sample.0.nilai_usd', '125430.750000')
                ->assertJsonPath('data.preview_sample.0.berat_kg', '54321.125000')
                ->assertJsonPath('data.preview_sample.1.nilai_usd', '0.000000')
                ->assertJsonPath('data.preview_sample.1.berat_kg', '10.500000');

            // Verify ExcelTransactionParser reads CIF (US$) correctly instead of inserting 0
            DB::beginTransaction();
            try {
                $batchId = DB::table('data_batches')->insertGetId([
                    'nama_file' => 'impor_cif.xlsx',
                    'jenis_data' => 'Impor',
                    'periode_tahun' => '2026',
                    'periode_bulan' => '01',
                    'tipe_sumber' => 'distribusi',
                    'ukuran_file' => '0.01',
                    'status' => 'PRIVATE',
                    'uploaded_by' => $admin->id,
                    'uploaded_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                $inserted = app(ExcelTransactionParser::class)->parseAndInsert($tmpXlsx, $batchId, 'Impor');
                $this->assertSame(2, $inserted);

                $sumNilai = DB::table('distribusi_transactions')->where('batch_id', $batchId)->sum('nilai');
                $sumBerat = DB::table('distribusi_transactions')->where('batch_id', $batchId)->sum('berat');
                $this->assertEqualsWithDelta(125430.75, (float) $sumNilai, 0.000001);
                $this->assertEqualsWithDelta(54331.625, (float) $sumBerat, 0.000001);
            } finally {
                DB::rollBack();
            }
        } finally {
            @unlink($tmpXlsx);
        }
    }

    /**
     * Minimal binary dBase III DBF writer for edge-case regression tests.
     *
     * @param array<int, array{name:string, type:string, length:int, decimals?:int}> $fields
     * @param array<int, array<string, string|int|float>> $rows
     */
    private function createSyntheticDbf(string $path, array $fields, array $rows): void
    {
        $numFields = count($fields);
        $headerLength = 32 + ($numFields * 32) + 1;
        $recordLength = 1;
        foreach ($fields as $f) {
            $recordLength += $f['length'];
        }

        $header = pack(
            'CCCCVvvxxxxxxxxxxxxxxxxxxxx',
            0x03,
            26,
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
            $rec = ' ';
            foreach ($fields as $f) {
                $val = (string) ($row[$f['name']] ?? '');
                $rec .= str_pad(substr($val, 0, $f['length']), $f['length'], ' ', STR_PAD_RIGHT);
            }
            $body .= $rec;
        }
        $body .= "\x1A";

        file_put_contents($path, $header . $body);
    }
}
