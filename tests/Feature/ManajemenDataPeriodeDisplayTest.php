<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ManajemenDataPeriodeDisplayTest extends TestCase
{
    /** @var array<int, int> */
    private array $createdBatchIds = [];

    /** @var array<int, int> */
    private array $createdUserIds = [];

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
        if (!empty($this->createdBatchIds)) {
            DB::table('trash')->whereIn('batch_id', $this->createdBatchIds)->delete();
            DB::table('data_batches')->whereIn('batch_id', $this->createdBatchIds)->delete();
            $this->createdBatchIds = [];
        }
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

        $username = 'md_per_u_' . $roleId . '_' . uniqid();
        $id = (int) DB::table('users')->insertGetId([
            'name' => 'MD Period User ' . $roleId,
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

    private function insertBatch(string $namaFile, string $tahun, string $bulan, string $status = 'RILIS', string $createdAt = '2026-12-18 09:00:00'): int
    {
        $id = (int) DB::table('data_batches')->insertGetId([
            'nama_file' => $namaFile,
            'jenis_data' => 'Ekspor',
            'periode_tahun' => $tahun,
            'periode_bulan' => $bulan,
            'tipe_sumber' => 'distribusi',
            'ukuran_file' => '0.25',
            'status' => $status,
            'uploaded_by' => 1,
            'uploaded_at' => $createdAt,
            'released_by' => $status === 'RILIS' ? 1 : null,
            'released_at' => $status === 'RILIS' ? $createdAt : null,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
        $this->createdBatchIds[] = $id;

        return $id;
    }

    public function test_manajemen_data_replaces_tanggal_unggah_with_periode_data_from_db_and_matches_detail_batch(): void
    {
        $admin = $this->createUserWithRole(1);
        // Nama file & created_at sengaja berbeda agar terbukti periode dibaca murni dari kolom DB (2025, 11)
        $batchId = $this->insertBatch('arsip_dummy_202201_unggah_dec2026.dbf', '2025', '11', 'RILIS', '2026-12-18 10:15:00');

        $res = $this->actingAs($admin)->get(route('manajemen-data'));
        $res->assertStatus(200);
        $html = $res->getContent();

        $this->assertStringContainsString('Periode Data', $html);
        $this->assertStringNotContainsString('Tanggal Unggah (WIB)', $html);
        $this->assertStringContainsString('data-sdx-server-sort="periode"', $html);
        $this->assertStringContainsString('<span class="badge-periode-data">2025-11</span>', $html);
        $this->assertStringContainsString('data-periode="2025-11"', $html);
        $this->assertDoesNotMatchRegularExpression('/\bon(click|change|submit)\s*=/i', $html);

        // Detail Batch (/manajemen-data/{batchId}) wajib menampilkan YYYY-MM persis sama (2025-11)
        $detailRes = $this->actingAs($admin)->get(route('manajemen-data.show', $batchId));
        $detailRes->assertStatus(200);
        $detailHtml = $detailRes->getContent();
        $this->assertStringContainsString('Periode Data', $detailHtml);
        $this->assertStringContainsString('<div class="bd-val">2025-11</div>', $detailHtml);
    }

    public function test_periode_sorting_and_filtering_work_chronologically_and_respect_rbac(): void
    {
        $admin = $this->createUserWithRole(1);
        $pegawai = $this->createUserWithRole(2);

        // Sisipkan bulan tidak terurut termasuk format angka unpadded '8'
        $bOld = $this->insertBatch('batch_lama.dbf', '2025', '11', 'RILIS', '2026-12-18 12:00:00');
        $bMid = $this->insertBatch('batch_tengah.dbf', '2026', '8', 'RILIS', '2026-12-17 09:00:00');
        $bNew = $this->insertBatch('batch_baru.dbf', '2026', '10', 'RILIS', '2026-12-16 08:00:00');
        $bPrivateOnly = $this->insertBatch('batch_rahasia_2098.dbf', '2098', '04', 'PRIVATE', '2026-12-18 07:00:00');

        // 1. Sorting periode ASC: 2025-11 -> 2026-08 -> 2026-10 -> 2098-04
        $ascRes = $this->actingAs($admin)->get(route('manajemen-data', [
            'sort_by' => 'periode',
            'sort_dir' => 'asc',
            'per_page' => 50,
        ]));
        $ascRes->assertStatus(200);
        $ascIds = $ascRes->viewData('dokumens')->pluck('batch_id')->values()->all();
        $posOld = array_search($bOld, $ascIds, true);
        $posMid = array_search($bMid, $ascIds, true);
        $posNew = array_search($bNew, $ascIds, true);
        $posPriv = array_search($bPrivateOnly, $ascIds, true);
        $this->assertNotFalse($posOld);
        $this->assertNotFalse($posMid);
        $this->assertNotFalse($posNew);
        $this->assertNotFalse($posPriv);
        $this->assertTrue($posOld < $posMid && $posMid < $posNew && $posNew < $posPriv);

        // 2. Sorting periode DESC: 2098-04 -> 2026-10 -> 2026-08 -> 2025-11
        $descRes = $this->actingAs($admin)->get(route('manajemen-data', [
            'sort_by' => 'periode',
            'sort_dir' => 'desc',
            'per_page' => 50,
        ]));
        $descIds = $descRes->viewData('dokumens')->pluck('batch_id')->values()->all();
        $this->assertTrue(array_search($bNew, $descIds, true) < array_search($bMid, $descIds, true));
        $this->assertTrue(array_search($bMid, $descIds, true) < array_search($bOld, $descIds, true));

        // 3. Filter dropdown periode=2025-11
        $filterRes = $this->actingAs($admin)->get(route('manajemen-data', ['periode' => '2025-11']));
        $filterIds = $filterRes->viewData('dokumens')->pluck('batch_id')->all();
        $this->assertSame([$bOld], $filterIds);

        // 4. Pencarian teks q=2026-08 mencocokkan batch '2026'/'8'
        $searchRes = $this->actingAs($admin)->get(route('manajemen-data', ['q' => '2026-08']));
        $searchIds = $searchRes->viewData('dokumens')->pluck('batch_id')->all();
        $this->assertContains($bMid, $searchIds);
        $this->assertNotContains($bOld, $searchIds);

        // 5. RBAC: Pegawai TIDAK melihat periode PRIVATE-only (2098-04) di opsi filter maupun hasil filter
        $pegawaiRes = $this->actingAs($pegawai)->get(route('manajemen-data', ['periode' => '2098-04']));
        $pegawaiRes->assertStatus(200);
        $this->assertNotContains('2098-04', $pegawaiRes->viewData('availablePeriods'));
        $this->assertCount(0, $pegawaiRes->viewData('dokumens'));
    }
}
