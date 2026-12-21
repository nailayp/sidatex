<?php

namespace Tests\Feature;

use App\Enums\BatchStatus;
use App\Models\Role;
use App\Models\User;
use App\Services\NeracaUploadService;
use App\Support\SafeExceptionMessage;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class Phase410LowSecurityRemediationTest extends TestCase
{
    private User $admin;
    private User $pegawai;
    private User $viewer;

    /** @var int[] */
    private array $createdUserIds = [];
    /** @var int[] */
    private array $createdBatchIds = [];
    private int $maxLogIdBefore = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->maxLogIdBefore = (int) (DB::table('activity_logs')->max('log_id') ?? 0);

        $this->admin = $this->makeUser(Role::SUPER_ADMIN);
        $this->pegawai = $this->makeUser(Role::PEGAWAI);
        $this->viewer = $this->makeUser(Role::VIEWER_EKSEKUTIF);
    }

    protected function tearDown(): void
    {
        DB::table('activity_logs')->where('log_id', '>', $this->maxLogIdBefore)->delete();

        if (!empty($this->createdBatchIds)) {
            DB::table('comments')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('trash')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('monthly_trade_summaries')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('distribusi_transactions')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('data_batches')->whereIn('batch_id', $this->createdBatchIds)->delete();
        }

        if (!empty($this->createdUserIds)) {
            DB::table('users')->whereIn('id', $this->createdUserIds)->delete();
        }

        parent::tearDown();
    }

    private function makeUser(int $roleId): User
    {
        $uname = "p410_r{$roleId}_" . str_replace('.', '', uniqid('', true));
        $id = DB::table('users')->insertGetId([
            'name' => "P410 Role {$roleId}",
            'nama' => "P410 Role {$roleId}",
            'username' => $uname,
            'email' => "{$uname}@bps.test",
            'password' => Hash::make('SecretPass123!'),
            'role_id' => $roleId,
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdUserIds[] = $id;

        return User::findOrFail($id);
    }

    private function seedBatch(string $name, string $status, int $bulan, float $nilai): int
    {
        $hsId = (int) (DB::table('master_hs')->value('hs_id') ?? 1);
        $negId = (int) (DB::table('master_negara')->value('negara_id') ?? 1);
        $provId = (int) (DB::table('master_provinsi')->value('provinsi_id') ?? 4);
        $pelId = (int) (DB::table('master_pelabuhan')->value('pelabuhan_id') ?? 1);

        $batchId = DB::table('data_batches')->insertGetId([
            'nama_file' => $name,
            'jenis_data' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'periode_tahun' => '2096',
            'periode_bulan' => sprintf('%02d', $bulan),
            'ukuran_file' => 1.0,
            'status' => $status,
            'uploaded_by' => $this->admin->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->createdBatchIds[] = $batchId;

        DB::table('distribusi_transactions')->insert([
            'batch_id' => $batchId,
            'hs_id' => $hsId,
            'negara_id' => $negId,
            'provinsi_id' => $provId,
            'pelabuhan_id' => $pelId,
            'provorig' => '1471',
            'jenis_transaksi' => 'Ekspor',
            'tipe_sumber' => 'distribusi',
            'bulan' => $bulan,
            'tahun' => 2096,
            'berat' => '10.000000',
            'nilai' => number_format($nilai, 6, '.', ''),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $batchId;
    }

    public function test_p48_l01_safe_exception_message_and_endpoints_do_not_expose_sql_or_paths(): void
    {
        $pdoErr = new \PDOException('SQLSTATE[42S02]: Base table or view not found: sidatex.secret_table');
        $queryErr = new QueryException('mysql', 'SELECT * FROM users', [], $pdoErr);
        $pathErr = new \InvalidArgumentException('Berkas gagal di D:\\laragon\\www\\sidatex\\storage\\app\\private\\secret.xlsx');

        $this->assertSame('Pesan aman', SafeExceptionMessage::sanitize($pdoErr, 'Pesan aman'));
        $this->assertSame('Pesan aman', SafeExceptionMessage::sanitize($queryErr, 'Pesan aman'));
        $this->assertSame('Pesan aman', SafeExceptionMessage::sanitize($pathErr, 'Pesan aman'));

        $safeDomainErr = new \InvalidArgumentException("Worksheet 'RawDataEkspor' tidak ditemukan.");
        $this->assertSame(
            "Worksheet 'RawDataEkspor' tidak ditemukan.",
            SafeExceptionMessage::sanitize($safeDomainErr, 'Pesan aman')
        );

        // Upload preview DBF & Neraca tidak valid tidak membocorkan path atau SQLSTATE
        $badDbf = UploadedFile::fake()->createWithContent('bad_sample.dbf', 'NOT_A_VALID_DBF');
        $resDbf = $this->actingAs($this->admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $badDbf,
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'distribusi',
        ]);
        $resDbf->assertStatus(422);
        $dbfMsg = (string) $resDbf->json('message');
        $this->assertStringNotContainsString('D:\\', $dbfMsg);
        $this->assertStringNotContainsString('storage', strtolower($dbfMsg));
        $this->assertStringNotContainsString('SQLSTATE', $dbfMsg);

        $badXlsx = UploadedFile::fake()->createWithContent('bad_neraca.xlsx', 'NOT_A_ZIP_FILE');
        $resNeraca = $this->actingAs($this->admin)->postJson(route('neraca.upload.preview'), [
            'file' => $badXlsx,
            'source_type' => 'ekspor',
        ]);
        $resNeraca->assertStatus(422);
        $neracaMsg = (string) $resNeraca->json('message');
        $this->assertStringNotContainsString('D:\\', $neracaMsg);
        $this->assertStringNotContainsString('SQLSTATE', $neracaMsg);

        // NeracaUploadService::inspectDimensionMappings tidak mengekspose exception SQL
        $mockLookup = \Mockery::mock(\App\Services\MasterLookupService::class);
        $mockLookup->shouldReceive('buildHsIndex')
            ->once()
            ->andThrow(new \PDOException('SQLSTATE[42S02]: Table sidatex.secret_master missing'));
        $service = new NeracaUploadService($mockLookup);
        $ref = new \ReflectionMethod($service, 'inspectDimensionMappings');
        $ref->setAccessible(true);
        $warnings = $ref->invoke($service, ['01012100' => true], [], [], 'ekspor');
        $this->assertSame('Pengecekan referensi master sementara tidak tersedia.', $warnings['db_error'] ?? null);
        $this->assertStringNotContainsString('SQLSTATE', (string) ($warnings['db_error'] ?? ''));
        $this->assertStringNotContainsString('secret_master', (string) ($warnings['db_error'] ?? ''));
    }

    public function test_crit01_excel_preview_passes_safe_invalid_argument_message_without_leakage(): void
    {
        $badExcel = UploadedFile::fake()->createWithContent('bad_distribusi.xlsx', 'NOT_A_VALID_ZIP_XLSX');
        $resBad = $this->actingAs($this->admin)->postJson(route('upload.preview'), [
            'excel_file_final' => $badExcel,
            'jenis_data_final' => 'Ekspor',
            'sumber_data_final' => 'distribusi',
        ]);
        $resBad->assertStatus(422);
        $badMsg = (string) $resBad->json('message');
        $this->assertStringNotContainsString('D:\\', $badMsg);
        $this->assertStringNotContainsString('SQLSTATE', $badMsg);
    }

    public function test_crit01_excel_preview_preserves_safe_business_exception_and_masks_sensitive_details(): void
    {
        $tmpXlsx = tempnam(sys_get_temp_dir(), 'crit01_xlsx_') . '.xlsx';
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $spreadsheet->getActiveSheet()->setCellValue('A1', 'TEST');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($tmpXlsx);
        $spreadsheet->disconnectWorksheets();

        try {
            $upload = new UploadedFile(
                $tmpXlsx,
                'ekspor_safe.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            );

            $this->mock(\App\Services\ExcelDistribusiWorkbookService::class, function ($mock) {
                $mock->shouldReceive('loadMasterIndices')
                    ->once()
                    ->andThrow(new \InvalidArgumentException("Sheet 'Ekspor' tidak ditemukan dalam workbook."));
            });

            $resSafe = $this->actingAs($this->admin)->postJson(route('upload.preview'), [
                'excel_file_final' => $upload,
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'distribusi',
            ]);
            $resSafe->assertStatus(422)
                ->assertJson([
                    'success' => false,
                    'message' => "Sheet 'Ekspor' tidak ditemukan dalam workbook.",
                ]);
        } finally {
            @unlink($tmpXlsx);
        }
    }

    public function test_crit01_excel_preview_masks_sensitive_invalid_argument_message(): void
    {
        $tmpXlsx = tempnam(sys_get_temp_dir(), 'crit01_leaky_') . '.xlsx';
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $spreadsheet->getActiveSheet()->setCellValue('A1', 'TEST');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($tmpXlsx);
        $spreadsheet->disconnectWorksheets();

        try {
            $upload = new UploadedFile(
                $tmpXlsx,
                'ekspor_leaky.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            );

            $this->mock(\App\Services\ExcelDistribusiWorkbookService::class, function ($mock) {
                $mock->shouldReceive('loadMasterIndices')
                    ->once()
                    ->andThrow(new \InvalidArgumentException('Gagal membaca zip di D:\\laragon\\www\\sidatex\\storage\\app\\private\\rahasia.xlsx (SQLSTATE[42S02])'));
            });

            $resLeaky = $this->actingAs($this->admin)->postJson(route('upload.preview'), [
                'excel_file_final' => $upload,
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'distribusi',
            ]);
            $resLeaky->assertStatus(422)
                ->assertJson([
                    'success' => false,
                    'message' => 'Struktur atau isi file Excel tidak valid.',
                ]);
            $this->assertStringNotContainsString('D:\\', (string) $resLeaky->json('message'));
            $this->assertStringNotContainsString('SQLSTATE', (string) $resLeaky->json('message'));
        } finally {
            @unlink($tmpXlsx);
        }
    }

    public function test_crit01_excel_preview_masks_unexpected_pdo_exception_as_500(): void
    {
        $tmpXlsx = tempnam(sys_get_temp_dir(), 'crit01_pdo_') . '.xlsx';
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $spreadsheet->getActiveSheet()->setCellValue('A1', 'TEST');
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save($tmpXlsx);
        $spreadsheet->disconnectWorksheets();

        try {
            $upload = new UploadedFile(
                $tmpXlsx,
                'ekspor_pdo.xlsx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                null,
                true
            );

            $this->mock(\App\Services\ExcelDistribusiWorkbookService::class, function ($mock) {
                $mock->shouldReceive('loadMasterIndices')
                    ->once()
                    ->andThrow(new \PDOException('SQLSTATE[42000]: Syntax error at sidatex.distribusi_transactions'));
            });

            $resPdo = $this->actingAs($this->admin)->postJson(route('upload.preview'), [
                'excel_file_final' => $upload,
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'distribusi',
            ]);
            $resPdo->assertStatus(500)
                ->assertJson([
                    'success' => false,
                    'message' => 'Terjadi kesalahan saat membaca file Excel.',
                ]);
        } finally {
            @unlink($tmpXlsx);
        }
    }

    public function test_p48_l02_consistent_batch_status_visibility_across_listing_filtering_detail_and_export(): void
    {
        $rilisId = $this->seedBatch('p410_rilis_vis.xlsx', BatchStatus::RILIS->value, 1, 100.0);
        $privateId = $this->seedBatch('p410_private_vis.xlsx', BatchStatus::PRIVATE->value, 2, 200.0);
        $draftId = $this->seedBatch('p410_draft_vis.xlsx', 'DRAFT', 3, 300.0);

        // Pegawai hanya melihat RILIS di manajemen, filtering, detail, dan export
        $pegManajemen = $this->actingAs($this->pegawai)->get(route('manajemen-data'));
        $pegManajemen->assertStatus(200)->assertSee('p410_rilis_vis.xlsx')->assertDontSee('p410_private_vis.xlsx')->assertDontSee('p410_draft_vis.xlsx');

        $pegFilter = $this->actingAs($this->pegawai)->getJson(route('filtering-data.query', ['tipe_sumber' => 'distribusi', 'tahun' => 2096]));
        $pegFilter->assertStatus(200);
        $this->assertSame(1, (int) $pegFilter->json('data.total'));

        $this->actingAs($this->pegawai)->get(route('manajemen-data.show', $rilisId))->assertStatus(200);
        $this->actingAs($this->pegawai)->get(route('manajemen-data.show', $privateId))->assertStatus(403);
        $this->actingAs($this->pegawai)->get(route('manajemen-data.show', $draftId))->assertStatus(403);
        $this->actingAs($this->pegawai)->get(route('manajemen-data.export', $privateId))->assertStatus(403);
        $this->actingAs($this->pegawai)->get(route('manajemen-data.export', $draftId))->assertStatus(403);

        // Viewer Eksekutif & Super Admin melihat RILIS + PRIVATE secara konsisten (DRAFT dikecualikan di listing, filtering, detail, dan export)
        foreach ([$this->viewer, $this->admin] as $user) {
            $manajemenRes = $this->actingAs($user)->get(route('manajemen-data'));
            $manajemenRes->assertStatus(200)
                ->assertSee('p410_rilis_vis.xlsx')
                ->assertSee('p410_private_vis.xlsx')
                ->assertDontSee('p410_draft_vis.xlsx');

            $filterRes = $this->actingAs($user)->getJson(route('filtering-data.query', ['tipe_sumber' => 'distribusi', 'tahun' => 2096]));
            $filterRes->assertStatus(200);
            $this->assertSame(2, (int) $filterRes->json('data.total'));

            $this->actingAs($user)->get(route('manajemen-data.show', $rilisId))->assertStatus(200);
            $this->actingAs($user)->get(route('manajemen-data.show', $privateId))->assertStatus(200);
            $this->actingAs($user)->get(route('manajemen-data.show', $draftId))->assertStatus(403);
            $this->actingAs($user)->get(route('manajemen-data.export', $draftId))->assertStatus(403);
        }
    }

    public function test_p48_l03_privilege_escalation_via_mass_assignment_and_status_mutation_is_blocked(): void
    {
        // Default User baru paling restriktif (Pegawai)
        $freshUser = new User();
        $this->assertSame(Role::PEGAWAI, (int) $freshUser->role_id);
        $this->assertTrue((bool) $freshUser->is_active);
        $this->assertFalse($freshUser->isSuperAdmin());

        // Pegawai/Viewer dilarang mengubah role atau status aktif lewat assignRole/setActiveStatus
        $this->expectException(AuthorizationException::class);
        $this->pegawai->assignRole(Role::SUPER_ADMIN, $this->pegawai);
    }

    public function test_p48_l03_super_admin_role_assignment_and_immutable_batch_status_on_update(): void
    {
        // Viewer dilarang menonaktifkan akun
        try {
            $this->pegawai->setActiveStatus(false, $this->viewer);
            $this->fail('Expected AuthorizationException for Viewer Eksekutif.');
        } catch (AuthorizationException $e) {
            $this->assertTrue(true);
        }

        // Super Admin dapat mengubah role secara eksplisit
        $target = $this->makeUser(Role::PEGAWAI);
        $target->assignRole(Role::VIEWER_EKSEKUTIF, $this->admin);
        $this->assertSame(Role::VIEWER_EKSEKUTIF, (int) $target->fresh()->role_id);

        // Mass assignment role_id dan is_active wajib ditolak oleh #[Fillable]
        $massAssigned = new User();
        $massAssigned->fill([
            'name' => 'Mass Assign Attempt',
            'email' => 'mass_assign@sidatex.test',
            'password' => 'SecretPass123!',
            'role_id' => Role::SUPER_ADMIN,
            'is_active' => false,
        ]);
        $this->assertSame(Role::PEGAWAI, (int) $massAssigned->role_id);
        $this->assertTrue((bool) $massAssigned->is_active);
        $this->assertFalse($massAssigned->isSuperAdmin());

        // Role tidak dikenal dan NULL tidak boleh otomatis dianggap Pegawai
        $unknownRoleUser = new User();
        $unknownRoleUser->role_id = 99;
        $this->assertFalse($unknownRoleUser->isPegawai());
        $this->assertFalse($unknownRoleUser->isSuperAdmin());
        $this->assertFalse($unknownRoleUser->isViewerEksekutif());
        $this->assertSame('Peran Tidak Dikenal', $unknownRoleUser->resolvedRoleLabel());

        $unknownAdminRole = new Role(['nama_role' => 'Super Admin']);
        $unknownAdminRole->role_id = 99;
        $unknownAdminActor = new User();
        $unknownAdminActor->role_id = (int) $unknownAdminRole->role_id;
        $unknownAdminActor->setRelation('role', $unknownAdminRole);
        $this->assertNotSame(Role::SUPER_ADMIN, (int) $unknownAdminActor->role_id);
        $this->assertFalse($unknownAdminActor->isSuperAdmin());
        try {
            $target->assignRole(Role::PEGAWAI, $unknownAdminActor);
            $this->fail('Expected AuthorizationException for an unknown role ID named Super Admin.');
        } catch (AuthorizationException) {
            $this->assertSame(Role::VIEWER_EKSEKUTIF, (int) $target->fresh()->role_id);
        }

        $nullRoleUser = new User();
        $nullRoleUser->role_id = null;
        $this->assertFalse($nullRoleUser->isPegawai());
        $this->assertSame('Peran Tidak Dikenal', $nullRoleUser->resolvedRoleLabel());

        // Actor Super Admin yang nonaktif wajib ditolak pada assignRole dan setActiveStatus
        $inactiveAdmin = $this->makeUser(Role::SUPER_ADMIN);
        $inactiveAdmin->is_active = false;
        $inactiveAdmin->save();
        try {
            $target->assignRole(Role::PEGAWAI, $inactiveAdmin);
            $this->fail('Expected AuthorizationException for inactive Super Admin on assignRole.');
        } catch (AuthorizationException) {
            $this->assertSame(Role::VIEWER_EKSEKUTIF, (int) $target->fresh()->role_id);
        }
        try {
            $target->setActiveStatus(false, $inactiveAdmin);
            $this->fail('Expected AuthorizationException for inactive Super Admin on setActiveStatus.');
        } catch (AuthorizationException) {
            $this->assertTrue((bool) $target->fresh()->is_active);
        }

        // Request ke endpoint normal dengan injeksi role_id=1 tidak mengubah role pegawai
        $this->actingAs($this->pegawai)->postJson('/comments', [
            'batch_id' => 1,
            'komentar' => 'Escalate attempt',
            'role_id' => 1,
            'is_active' => 1,
        ])->assertStatus(403);
        $this->assertSame(Role::PEGAWAI, (int) $this->pegawai->fresh()->role_id);

        // UploadController::update() menolak status DRAFT (422) & tetap mengunci status PRIVATE meski payload mengirim status=RILIS
        $privateId = $this->seedBatch('p410_lock.xlsx', BatchStatus::PRIVATE->value, 4, 400.0);
        $this->actingAs($this->admin)->postJson(route('manajemen-data.update', $privateId), [
            'nama_file' => 'p410_lock_renamed.xlsx',
            'jenis_data' => 'Ekspor',
            'status' => 'DRAFT',
        ])->assertStatus(422);

        $this->actingAs($this->admin)->postJson(route('manajemen-data.update', $privateId), [
            'nama_file' => 'p410_lock_renamed.xlsx',
            'jenis_data' => 'Ekspor',
            'status' => 'RILIS',
        ])->assertStatus(200);

        $updatedBatch = DB::table('data_batches')->where('batch_id', $privateId)->first();
        $this->assertSame('PRIVATE', $updatedBatch->status);
    }

    public function test_p48_l04_and_l05_scoped_view_composer_blade_escaping_and_local_http_session(): void
    {
        // Halaman /login tidak mengeksekusi query tabel trash
        DB::flushQueryLog();
        DB::enableQueryLog();
        $loginRes = $this->get(route('login'));
        $loginQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $loginRes->assertStatus(200);
        $trashQueriesOnLogin = array_filter(
            $loginQueries,
            fn (array $q): bool => str_contains(strtolower((string) ($q['query'] ?? '')), 'trash')
        );
        $this->assertCount(0, $trashQueriesOnLogin, 'Halaman /login tidak boleh mengeksekusi query tabel trash.');

        // Pegawai mengakses dashboard juga tidak mengeksekusi query aggregate count trash dari view composer
        DB::flushQueryLog();
        DB::enableQueryLog();
        $pegDash = $this->actingAs($this->pegawai)->get(route('dashboard'));
        $pegQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $pegDash->assertStatus(200);
        $trashCountQueriesForPegawai = array_filter(
            $pegQueries,
            fn (array $q): bool => str_starts_with(strtolower(trim((string) ($q['query'] ?? ''))), 'select count(*) as "aggregate" from "trash"')
        );
        $this->assertCount(0, $trashCountQueriesForPegawai, 'View composer tidak boleh mengeksekusi query count trash untuk Pegawai.');

        // Sebaliknya Super Admin tetap menerima count trash dari view composer layouts.app
        DB::flushQueryLog();
        DB::enableQueryLog();
        $adminDash = $this->actingAs($this->admin)->get(route('dashboard'));
        $adminQueries = DB::getQueryLog();
        DB::disableQueryLog();

        $adminDash->assertStatus(200);
        $trashCountQueriesForAdmin = array_filter(
            $adminQueries,
            fn (array $q): bool => str_starts_with(strtolower(trim((string) ($q['query'] ?? ''))), 'select count(*) as "aggregate" from "trash"')
        );
        $this->assertGreaterThanOrEqual(
            1,
            count($trashCountQueriesForAdmin),
            'Expected trash count query for admin; queries: ' . json_encode(array_column($adminQueries, 'query'))
        );

        // Escaping HTML pada Blade JS verified hadir
        $manajemenBlade = file_get_contents(resource_path('views/manajemen-data.blade.php'));
        $this->assertStringContainsString('escapeHtml(item.user_name', $manajemenBlade);
        $this->assertStringContainsString('escapeHtml(item.nama_role', $manajemenBlade);
        $this->assertStringContainsString('escapeHtml(item.komentar)', $manajemenBlade);

        // Konfigurasi session lokal tetap kompatibel HTTP (http_only true, same_site lax)
        $this->assertTrue((bool) config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
    }
}
