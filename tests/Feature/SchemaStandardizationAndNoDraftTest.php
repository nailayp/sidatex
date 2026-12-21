<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BatchStatus;
use App\Models\DataBatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class SchemaStandardizationAndNoDraftTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_batch_status_enum_and_model_only_allow_private_and_rilis(): void
    {
        $this->assertSame(['PRIVATE', 'RILIS'], BatchStatus::values());
        $this->assertSame(['PRIVATE', 'RILIS'], DataBatch::ALLOWED_STATUSES);
        $this->assertTrue(BatchStatus::isValid('PRIVATE'));
        $this->assertTrue(BatchStatus::isValid('RILIS'));
        $this->assertFalse(BatchStatus::isValid('DRAFT'));
        $this->assertFalse(BatchStatus::isValid('NON-RILIS'));
        $this->assertSame('PRIVATE', BatchStatus::normalize('DRAFT'));
        $this->assertSame('PRIVATE', BatchStatus::normalize('NON-RILIS'));
        $this->assertSame('RILIS', BatchStatus::normalize('rilis'));
    }

    public function test_standardization_migration_and_rollback_preserve_data_on_sqlite_memory(): void
    {
        // Insert valid rows across data_batches and transactions before rollback/re-migrate check
        $roleId = DB::table('roles')->insertGetId(['nama_role' => 'Super Admin']);
        $userId = DB::table('users')->insertGetId([
            'name' => 'Admin Test',
            'email' => 'admin_mig@example.com',
            'password' => bcrypt('password'),
            'role_id' => $roleId,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $batchId = DB::table('data_batches')->insertGetId([
            'nama_file' => 'test_migration.dbf',
            'jenis_data' => 'Ekspor',
            'periode_tahun' => '2026',
            'periode_bulan' => '01',
            'tipe_sumber' => 'neraca',
            'ukuran_file' => '0.10',
            'status' => 'PRIVATE',
            'uploaded_by' => $userId,
            'uploaded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Rollback only the new migration step and re-run it while verifying row integrity
        Artisan::call('migrate:rollback', ['--step' => 1]);
        $this->assertSame('PRIVATE', DB::table('data_batches')->where('batch_id', $batchId)->value('status'));
        $this->assertSame('01', DB::table('data_batches')->where('batch_id', $batchId)->value('periode_bulan'));

        Artisan::call('migrate');
        $batch = DB::table('data_batches')->where('batch_id', $batchId)->first();
        $this->assertNotNull($batch);
        $this->assertSame('PRIVATE', $batch->status);
        $this->assertSame('01', $batch->periode_bulan);
        $this->assertSame('2026', $batch->periode_tahun);
        $this->assertTrue(Schema::hasColumn('data_batches', 'status'));
    }

    public function test_manajemen_data_and_batch_detail_ui_have_no_draft_labels(): void
    {
        $roleId = DB::table('roles')->insertGetId(['nama_role' => 'Super Admin']);
        $admin = User::forceCreate([
            'name' => 'Admin UI',
            'email' => 'admin_ui_nodraft@example.com',
            'password' => bcrypt('password'),
            'role_id' => $roleId,
            'is_active' => true,
        ]);

        $batchId = DB::table('data_batches')->insertGetId([
            'nama_file' => 'sample_private.dbf',
            'jenis_data' => 'Ekspor',
            'periode_tahun' => '2026',
            'periode_bulan' => '01',
            'tipe_sumber' => 'neraca',
            'ukuran_file' => '0.10',
            'status' => 'PRIVATE',
            'uploaded_by' => $admin->id,
            'uploaded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $resManajemen = $this->actingAs($admin)->get(route('manajemen-data'));
        $resManajemen->assertStatus(200);
        $resManajemen->assertDontSee('value="DRAFT"', false);
        $resManajemen->assertDontSee('Data Private / Draft', false);
        $resManajemen->assertDontSee('badge-status-draft', false);

        $resDetail = $this->actingAs($admin)->get(route('manajemen-data.show', ['batchId' => $batchId]));
        $resDetail->assertStatus(200);
        $resDetail->assertDontSee('Status DRAFT', false);
        $resDetail->assertSee('PRIVATE');
    }

    public function test_backend_rejects_statuses_outside_private_and_rilis(): void
    {
        $roleId = DB::table('roles')->insertGetId(['nama_role' => 'Super Admin']);
        $admin = User::forceCreate([
            'name' => 'Admin Strict Status',
            'email' => 'admin_strict_status@example.com',
            'password' => bcrypt('password'),
            'role_id' => $roleId,
            'is_active' => true,
        ]);

        $batchId = DB::table('data_batches')->insertGetId([
            'nama_file' => 'sample_strict.dbf',
            'jenis_data' => 'Ekspor',
            'periode_tahun' => '2026',
            'periode_bulan' => '02',
            'tipe_sumber' => 'distribusi',
            'ukuran_file' => '0.10',
            'status' => 'PRIVATE',
            'uploaded_by' => $admin->id,
            'uploaded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Filtering API rejects DRAFT / NON-RILIS / invalid statuses with HTTP 422
        foreach (['DRAFT', 'NON-RILIS', 'PUBLIC', 'PENDING'] as $badStatus) {
            $resFilter = $this->actingAs($admin)->getJson(route('filtering-data.query', [
                'tipe_sumber' => 'distribusi',
                'status' => $badStatus,
            ]));
            $resFilter->assertStatus(422)->assertJson(['success' => false]);

            $resUpdate = $this->actingAs($admin)->postJson(route('manajemen-data.update', ['batchId' => $batchId]), [
                'nama_file' => 'sample_strict.dbf',
                'jenis_data' => 'Ekspor',
                'status' => $badStatus,
            ]);
            $resUpdate->assertStatus(422);

            $fakeDbf = \Illuminate\Http\UploadedFile::fake()->create('fake_sample.dbf', 10);
            $resUpload = $this->actingAs($admin)->postJson(route('upload.process'), [
                'excel_file_final' => $fakeDbf,
                'jenis_data_final' => 'Ekspor',
                'sumber_data_final' => 'distribusi',
                'status_final' => $badStatus,
            ]);
            $resUpload->assertStatus(422);
        }

        // Direct service call rejects invalid status
        $this->expectException(\InvalidArgumentException::class);
        app(\App\Services\BrsDataProcessingService::class)->storeBatchAndTransactions(
            '/tmp/non_existent.dbf',
            'non_existent.dbf',
            'distribusi',
            'ekspor',
            (int) $admin->id,
            'DRAFT'
        );
    }
}
