<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\NeracaUploadService;
use App\Services\UploadTemplateService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UploadTemplateAndGuideTest extends TestCase
{
    /** @var array<int, int> */
    private array $createdUserIds = [];

    /** @var array<int, string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $activeDriver = DB::connection()->getDriverName();
        $activeDb = DB::connection()->getDatabaseName();
        if ($activeDriver !== 'sqlite' || $activeDb !== ':memory:') {
            $this->fail("UNSAFE TEST DATABASE: {$activeDriver} / {$activeDb}");
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $path) {
            if (is_string($path) && file_exists($path)) {
                @unlink($path);
            }
        }
        $this->tempFiles = [];

        if (!empty($this->createdUserIds)) {
            DB::table('users')->whereIn('id', $this->createdUserIds)->delete();
            $this->createdUserIds = [];
        }

        parent::tearDown();
    }

    private function createUserWithRole(int $roleId): User
    {
        $existing = User::where('role_id', $roleId)->first();
        if ($existing) {
            return $existing;
        }

        $username = 'tpl_user_' . $roleId . '_' . uniqid();
        $id = (int) DB::table('users')->insertGetId([
            'name' => 'Template Test User ' . $roleId,
            'username' => $username,
            'email' => "{$username}@sidatex.test",
            'password' => Hash::make('SecretPass123!'),
            'role_id' => $roleId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdUserIds[] = $id;

        return User::findOrFail($id);
    }

    public function test_upload_page_renders_excel_templates_and_all_4_dbf_guides_without_inline_handlers(): void
    {
        $admin = $this->createUserWithRole(1);
        $res = $this->actingAs($admin)->get(route('upload-data'));
        $res->assertStatus(200);

        $html = $res->getContent();
        $this->assertStringContainsString('Template Upload &amp; Petunjuk Struktur Kolom', $html);
        $this->assertStringContainsString('Template Excel Distribusi Ekspor', $html);
        $this->assertStringContainsString('Template Excel Distribusi Impor', $html);
        $this->assertStringContainsString('Template Excel Neraca BRS Ekspor', $html);
        $this->assertStringContainsString('Template Excel Neraca BRS Impor', $html);

        // Semua 4 skema DBF aktual tampil
        $this->assertStringContainsString('Ekspor Distribusi (POD-based)', $html);
        $this->assertStringContainsString('Impor Distribusi (KD_PROV)', $html);
        $this->assertStringContainsString('Ekspor Neraca (PROVORIG-based)', $html);
        $this->assertStringContainsString('Impor Neraca (KPPBC)', $html);
        $this->assertStringContainsString('PROVORIG2 / PROVPOD', $html);
        $this->assertStringContainsString('NAMA_KPPBC', $html);

        // Pastikan tidak ada inline event handler baru (selaras CSP Phase 4.13)
        $this->assertDoesNotMatchRegularExpression('/\bon(click|change|submit)\s*=/i', $html);
    }

    public function test_template_download_is_restricted_to_super_admin(): void
    {
        $this->get(route('upload.template', ['type' => 'distribusi-ekspor']))->assertRedirect(route('login'));

        $pegawai = $this->createUserWithRole(2);
        $this->actingAs($pegawai)->get(route('upload.template', ['type' => 'distribusi-ekspor']))->assertStatus(403);

        $viewer = $this->createUserWithRole(3);
        $this->actingAs($viewer)->get(route('upload.template', ['type' => 'distribusi-impor']))->assertStatus(403);

        $admin = $this->createUserWithRole(1);
        $this->actingAs($admin)->get(route('upload.template', ['type' => 'invalid-template']))->assertStatus(404);
    }

    public function test_downloaded_distribusi_templates_pass_actual_upload_preview_with_zero_errors(): void
    {
        $admin = $this->createUserWithRole(1);

        foreach ([
            ['type' => 'distribusi-ekspor', 'jenis' => 'Ekspor', 'expectedSheet' => 'Ekspor'],
            ['type' => 'distribusi-impor', 'jenis' => 'Impor', 'expectedSheet' => 'Impor'],
        ] as $case) {
            $dl = $this->actingAs($admin)->get(route('upload.template', ['type' => $case['type']]));
            $dl->assertStatus(200);
            $content = $dl->baseResponse->getFile()->getPathname();
            $tmpCopy = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sdx_dl_verify_' . uniqid('', true) . '.xlsx';
            copy($content, $tmpCopy);
            $this->tempFiles[] = $tmpCopy;

            $uploaded = new UploadedFile(
                $tmpCopy,
                UploadTemplateService::TEMPLATE_FILENAMES[$case['type']],
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            );

            $preview = $this->actingAs($admin)->postJson(route('upload.preview'), [
                'excel_file_final' => $uploaded,
                'sumber_data_final' => 'distribusi',
                'jenis_data_final' => $case['jenis'],
            ]);

            $preview->assertStatus(200)
                ->assertJsonPath('success', true)
                ->assertJsonPath('nama_sheet', $case['expectedSheet'])
                ->assertJsonPath('data.total_baris', 2)
                ->assertJsonPath('data.baris_valid', 2)
                ->assertJsonPath('data.baris_invalid', 0)
                ->assertJsonPath('data.status_validasi', 'VALID');
        }
    }

    public function test_downloaded_neraca_templates_pass_neraca_upload_service_preview(): void
    {
        $admin = $this->createUserWithRole(1);
        $neracaService = app(NeracaUploadService::class);

        foreach ([
            ['type' => 'neraca-ekspor', 'source' => 'ekspor', 'sheet' => 'RawDataEkspor'],
            ['type' => 'neraca-impor', 'source' => 'impor', 'sheet' => 'RawDataImpor'],
        ] as $case) {
            $dl = $this->actingAs($admin)->get(route('upload.template', ['type' => $case['type']]));
            $dl->assertStatus(200);
            $srcPath = $dl->baseResponse->getFile()->getPathname();
            $tmpCopy = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sdx_ner_verify_' . uniqid('', true) . '.xlsx';
            copy($srcPath, $tmpCopy);
            $this->tempFiles[] = $tmpCopy;

            $res = $neracaService->generatePreview($tmpCopy, $case['source'], 10);
            $this->assertTrue($res['success']);
            $this->assertSame($case['sheet'], $res['worksheet']);
            $this->assertSame(1, $res['total_rows_read']);
            $this->assertSame(1, $res['valid_rows_count']);
            $this->assertSame(0, $res['invalid_rows_count']);
            $this->assertEmpty($res['validation_errors']);
        }
    }

    public function test_dbf_column_guides_match_actual_reference_dbf_headers(): void
    {
        $guides = app(UploadTemplateService::class)->getDbfColumnGuides();
        $this->assertCount(4, $guides);

        $dbfReader = app(\App\Services\DbfReaderService::class);

        $map = [
            'distribusi_ekspor' => base_path('referensi_bps/ekspor_distribusi/2026/14_Atap_ekspor_2601_POD_based.DBF'),
            'distribusi_impor' => base_path('referensi_bps/impor_distribusi/2026/14_impor_atap_kdprov_0126.DBF'),
            'neraca_ekspor' => base_path('referensi_bps/ekspor_neraca/2026/14_Atap_ekspor_2607_PROVORIG_based.DBF'),
            'neraca_impor' => base_path('referensi_bps/impor_neraca/2026/14_impor_atap_kppbc_0126.DBF'),
        ];

        foreach ($map as $key => $dbfPath) {
            if (!file_exists($dbfPath)) {
                continue;
            }
            $actualFields = array_keys($dbfReader->getHeader($dbfPath)['fields']);
            $this->assertCount($guides[$key]['column_count'], $actualFields, "Jumlah kolom {$key} harus sesuai berkas DBF aktual.");

            $guideNames = array_column($guides[$key]['columns'], 'name');
            foreach ($actualFields as $f) {
                $isDynamicVol = preg_match('/^B\d{4}$/', $f) === 1;
                $isDynamicVal = preg_match('/^N\d{4}$/', $f) === 1;
                $matched = in_array($f, $guideNames, true)
                    || ($isDynamicVol && in_array('B[MMYY]', $guideNames, true))
                    || ($isDynamicVal && in_array('N[MMYY]', $guideNames, true))
                    || (in_array($f, ['PROVORIG2', 'PROVPOD'], true) && in_array('PROVORIG2 / PROVPOD', $guideNames, true));

                $this->assertTrue($matched, "Kolom DBF aktual '{$f}' pada '{$key}' harus terdokumentasi di petunjuk.");
            }
        }
    }
}
