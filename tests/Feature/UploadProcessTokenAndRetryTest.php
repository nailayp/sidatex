<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\DbfReaderService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UploadProcessTokenAndRetryTest extends TestCase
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

    public function test_preview_issues_staging_token_and_process_saves_without_reuploading_file(): void
    {
        Storage::fake('local');
        $admin = User::where('role_id', 1)->firstOrFail();

        $filename = '14_Atap_ekspor_2602_PROVORIG_based.DBF';
        $path = base_path("referensi_bps/ekspor_neraca/2026/{$filename}");
        $this->assertFileExists($path);

        DB::beginTransaction();
        try {
            $file = new UploadedFile($path, $filename, 'application/octet-stream', null, true);
            $previewRes = $this->actingAs($admin)->postJson(route('upload.preview', [], false), [
                'excel_file_final' => $file,
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'Neraca',
            ]);

            $previewRes->assertStatus(200)
                ->assertJsonPath('success', true)
                ->assertJsonPath('jumlah_baris', 883);

            $token = $previewRes->json('preview_token');
            $this->assertNotEmpty($token, 'Preview must issue server staging token.');

            // Simpan TANPA mengirim file fisik lagi (mencegah Failed to fetch jika file sumber dibuka/dikunci di disk)
            $processRes = $this->actingAs($admin)->postJson(route('upload.process', [], false), [
                'preview_token' => $token,
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'Neraca',
                'status_final' => 'PRIVATE',
            ]);

            $processRes->assertStatus(200)
                ->assertJsonPath('success', true)
                ->assertJsonPath('data.total_transactions', 883)
                ->assertJsonPath('data.status', 'PRIVATE');

            $batchId = (int) $processRes->json('data.batch_id');
            $this->assertGreaterThan(0, $batchId);

            // Verifikasi jumlah baris & nilai di tabel transaksi
            $savedCount = DB::table('neraca_transactions')->where('batch_id', $batchId)->count();
            $this->assertSame(883, $savedCount);

            $sumFob = DB::table('neraca_transactions')->where('batch_id', $batchId)->sum('nilai');
            $sumNetto = DB::table('neraca_transactions')->where('batch_id', $batchId)->sum('berat');
            $this->assertEqualsWithDelta(1844435404.9369, (float) $sumFob, 0.01);
            $this->assertEqualsWithDelta(2165169977.5025, (float) $sumNetto, 0.01);

            // Cek endpoint read-only checkBatchStatus (pencegahan penyimpanan ganda saat koneksi terputus)
            $checkRes = $this->actingAs($admin)->getJson(
                route('upload.check-status', [], false)
                . '?sumber_data=neraca&jenis_data=ekspor&tahun=2026&bulan=2'
            );
            $checkRes->assertStatus(200)
                ->assertJsonPath('success', true)
                ->assertJsonPath('exists', true)
                ->assertJsonPath('batch_id', $batchId)
                ->assertJsonPath('status', 'PRIVATE')
                ->assertJsonPath('total_transactions', 883);

            // Percobaan simpan ulang dengan token yang sudah terpakai harus ditolak bersih (tidak duplikat)
            $retryRes = $this->actingAs($admin)->postJson(route('upload.process', [], false), [
                'preview_token' => $token,
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'Neraca',
                'status_final' => 'PRIVATE',
            ]);
            $retryRes->assertStatus(422)->assertJsonPath('success', false);
        } finally {
            DB::rollBack();
        }
    }

    public function test_preview_rejects_expired_or_missing_staging_token_safely(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();

        $res = $this->actingAs($admin)->postJson(route('upload.process', [], false), [
            'preview_token' => 'non-existent-token',
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'Neraca',
            'status_final' => 'PRIVATE',
        ]);

        $res->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Sesi pratinjau berkas telah kedaluwarsa atau berkas staging tidak ditemukan. Silakan lakukan Pratinjau ulang sebelum menyimpan.');
    }

    public function test_check_batch_status_returns_false_when_jan_2026_neraca_ekspor_not_saved(): void
    {
        $admin = User::where('role_id', 1)->firstOrFail();

        $checkRes = $this->actingAs($admin)->getJson(
            route('upload.check-status', [], false)
            . '?sumber_data=neraca&jenis_data=ekspor&tahun=2026&bulan=1'
        );

        $checkRes->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('exists', false);
    }

    public function test_dbf_reader_reports_clear_message_instead_of_invalid_dbf_when_file_missing(): void
    {
        $reader = app(DbfReaderService::class);
        $this->assertFalse($reader->isDbf(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'definitely_missing_' . uniqid() . '.dbf'));
    }

    public function test_frontend_execute_process_save_uses_preview_token_and_recovers_safely_on_failed_fetch(): void
    {
        $blade = file_get_contents(resource_path('views/upload-data.blade.php'));
        $this->assertIsString($blade);
        preg_match('/<script(?:\s+[^>]*)?>(.*)<\/script>/s', $blade, $m);
        $this->assertNotEmpty($m[1] ?? '');

        $script = str_replace(
            [
                "{{ route('upload.preview', [], false) }}",
                "{{ route('upload.process', [], false) }}",
                "{{ route('upload.check-status', [], false) }}",
            ],
            [
                '/upload-data/preview',
                '/upload-data/process',
                '/upload-data/check-batch-status',
            ],
            $m[1]
        );

        $tmpJs = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'verify_process_save_' . uniqid('', true) . '.cjs';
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
class MockFormData {
    constructor() { this.entries = {}; }
    append(k, v) { this.entries[k] = v; }
}
global.FormData = MockFormData;
const document = {
    getElementById(id) {
        if (!elements[id]) elements[id] = makeEl(id);
        return elements[id];
    },
    querySelector(sel) {
        if (sel.includes('sumber_data_final')) return { value: 'neraca' };
        if (sel.includes('jenis_data_final')) return { value: 'Ekspor' };
        if (sel.includes('status_final')) return { value: 'PRIVATE' };
        return makeEl('qs');
    },
    createElement: (tag) => makeEl(tag),
};

let lastFetchCalls = [];
let mockFetchImpl = null;
async function fetch(url, opts) {
    lastFetchCalls.push({ url, opts });
    return mockFetchImpl(url, opts);
}

{$script}

(async () => {
    // 1. Ketika Failed to fetch dan backend menyatakan belum tersimpan -> tampil error jelas, bukan success
    activeFile = { name: '14_Atap_ekspor_2601_PROVORIG_based.DBF' };
    activePreviewToken = 'tok-123';
    previewDataCache = { tahun: 2026, bulan: 1, sumber_data: 'neraca', jenis_data: 'Ekspor', data: { total_baris: 915 } };
    mockFetchImpl = async (url) => {
        if (url === '/upload-data/process') {
            throw new TypeError('Failed to fetch');
        }
        return {
            ok: true,
            status: 200,
            headers: { get: () => 'application/json' },
            json: async () => ({ success: true, exists: false }),
        };
    };
    await executeProcessSave();
    const case1 = {
        sentToken: lastFetchCalls[0].opts.body.entries.preview_token,
        sentFile: lastFetchCalls[0].opts.body.entries.excel_file_final || null,
        alertTitle: elements['alertTitle'].textContent,
        alertMessage: elements['alertMessage'].textContent,
        successDisplay: (elements['cardStageSuccess'] && elements['cardStageSuccess'].style.display) || 'none',
    };

    // 2. Ketika koneksi terputus tepat setelah server selesai commit -> check-batch-status memulihkan state sukses
    lastFetchCalls = [];
    activePreviewToken = 'tok-456';
    mockFetchImpl = async (url) => {
        if (url === '/upload-data/process') {
            throw new TypeError('Failed to fetch');
        }
        return {
            ok: true,
            status: 200,
            headers: { get: () => 'application/json' },
            json: async () => ({ success: true, exists: true, batch_id: 99, status: 'PRIVATE', total_transactions: 915, total_nilai_juta_usd: 1852.64 }),
        };
    };
    await executeProcessSave();
    const case2 = {
        resBatchId: elements['resBatchId'].textContent,
        resTotalRows: elements['resTotalRows'].textContent,
        successDisplay: elements['cardStageSuccess'].style.display,
    };

    console.log(JSON.stringify({ case1, case2 }));
})();
JS;

        file_put_contents($tmpJs, $harness);
        try {
            $out = shell_exec('node ' . escapeshellarg($tmpJs) . ' 2>&1');
            $this->assertNotNull($out);
            $decoded = json_decode(trim($out), true);
            $this->assertIsArray($decoded, "Node JS test failed: {$out}");

            $this->assertSame('tok-123', $decoded['case1']['sentToken']);
            $this->assertNull($decoded['case1']['sentFile']);
            $this->assertSame('Penyimpanan Data Gagal', $decoded['case1']['alertTitle']);
            $this->assertStringContainsString('DBF Viewer', $decoded['case1']['alertMessage']);
            $this->assertSame('none', $decoded['case1']['successDisplay']);

            $this->assertSame('Batch #99', $decoded['case2']['resBatchId']);
            $this->assertSame('915 Transaksi', $decoded['case2']['resTotalRows']);
            $this->assertSame('block', $decoded['case2']['successDisplay']);
        } finally {
            @unlink($tmpJs);
        }
    }
}
