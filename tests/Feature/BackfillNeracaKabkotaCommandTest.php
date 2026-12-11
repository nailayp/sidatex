<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackfillNeracaKabkotaCommandTest extends TestCase
{
    use DatabaseTransactions;

    private const AUDIT_COUNTS = [
        66 => 895,
        46 => 960,
        47 => 925,
        48 => 950,
        67 => 965,
    ];

    private const CONFIRMATION_PHRASE = 'BACKFILL NERACA 2026 JUN-OKT';

    /**
     * @var array<int, string>
     */
    private array $allRiauCodes = [
        '1401', '1402', '1403', '1404', '1405', '1406',
        '1407', '1408', '1409', '1410', '1471', '1473',
    ];

    private int $auditUserId;

    private int $testNegaraId;

    private string $testNegaraKode;

    private string $testNegaraIso;

    private ?int $testPelabuhanId;

    private string $testPelabuhanBps;

    private string $testPelabuhanLocode;

    protected function setUp(): void
    {
        parent::setUp();

        $activeDriver = DB::connection()->getDriverName();
        $activeDb = DB::connection()->getDatabaseName();
        if (app()->environment('testing') && ($activeDriver !== 'sqlite' || $activeDb !== ':memory:')) {
            throw new \RuntimeException(
                "UNSAFE TEST DATABASE: Driver '{$activeDriver}' DB '{$activeDb}', expected SQLite ':memory:'!"
            );
        }

        Storage::fake('local');
        Storage::disk('local')->makeDirectory('uploads/raw_neraca');

        // Samakan kode Kota Dumai pada SQLite pengujian dengan database operasional (1473)
        if (DB::table('master_kabkota')->where('kode_kabkota', '1473')->doesntExist()) {
            DB::table('master_kabkota')
                ->where('kode_kabkota', '1472')
                ->update(['kode_kabkota' => '1473']);
        }

        $this->auditUserId = (int) User::query()->where('role_id', 1)->value('id');
        $this->assertGreaterThan(0, $this->auditUserId);

        $negara = DB::table('master_negara')->orderBy('negara_id')->first();
        $this->assertNotNull($negara, 'Master Negara harus tersedia pada lingkungan testing.');
        $this->testNegaraId = (int) $negara->negara_id;
        $this->testNegaraKode = trim((string) $negara->kode_negara);
        $this->testNegaraIso = strtoupper(trim((string) ($negara->nation ?? '')));

        $pelabuhan = DB::table('master_pelabuhan')->orderBy('pelabuhan_id')->first();
        $this->testPelabuhanId = $pelabuhan ? (int) $pelabuhan->pelabuhan_id : null;
        $this->testPelabuhanBps = $pelabuhan ? trim((string) $pelabuhan->kode_pelabuhan) : '99999';
        $this->testPelabuhanLocode = $pelabuhan ? strtoupper(trim((string) ($pelabuhan->un_locode ?? ''))) : 'XXXXX';
    }

    public function test_default_invocation_without_flags_runs_dry_run_without_mutating_database(): void
    {
        $this->seedAllFiveTargetBatches();
        $logBefore = DB::table('activity_logs')->count();

        $this->artisan('sidatex:backfill-neraca-kabkota')
            ->expectsOutputToContain('Mode Aktif  : DRY-RUN')
            ->expectsOutputToContain('Tidak ada data yang diubah')
            ->assertExitCode(0);

        $this->assertSame(4695, $this->countTargetNulls());
        $this->assertSame($logBefore, DB::table('activity_logs')->count());
    }

    public function test_dry_run_flag_reports_summary_without_mutating_database(): void
    {
        $this->seedAllFiveTargetBatches();
        $logBefore = DB::table('activity_logs')->count();

        $this->artisan('sidatex:backfill-neraca-kabkota --dry-run --expect-audit-counts')
            ->expectsOutputToContain('Akan Diperbarui')
            ->expectsOutputToContain('VALID')
            ->assertExitCode(0);

        $this->assertSame(4695, $this->countTargetNulls());
        $this->assertSame($logBefore, DB::table('activity_logs')->count());
    }

    public function test_execute_rejected_when_environment_is_not_local(): void
    {
        $this->seedAllFiveTargetBatches();
        $logBefore = DB::table('activity_logs')->count();

        $originalEnv = (string) $this->app['env'];
        try {
            foreach (['production', 'staging'] as $nonLocalEnv) {
                $this->app['env'] = $nonLocalEnv;
                $this->artisan("sidatex:backfill-neraca-kabkota --execute --expect-audit-counts --user-id={$this->auditUserId}")
                    ->expectsOutputToContain('DITOLAK (Environment/Database Guard)')
                    ->assertExitCode(1);
            }

            // Bahkan jika env=local dipalsukan pada koneksi sqlite/:memory:, tetap wajib ditolak (wajib mysql/sidatex)
            $this->app['env'] = 'local';
            $this->artisan("sidatex:backfill-neraca-kabkota --execute --expect-audit-counts --user-id={$this->auditUserId}")
                ->expectsOutputToContain('DITOLAK (Environment/Database Guard)')
                ->assertExitCode(1);
        } finally {
            $this->app['env'] = $originalEnv;
        }

        $this->assertSame(4695, $this->countTargetNulls());
        $this->assertSame($logBefore, DB::table('activity_logs')->count());
    }

    public function test_wrong_database_connection_is_rejected_without_touching_data(): void
    {
        Config::set('database.connections.unsafe_other_db', [
            'driver' => 'mysql',
            'host' => '127.0.0.1',
            'database' => 'sidatex_other',
        ]);
        DB::setDefaultConnection('unsafe_other_db');

        try {
            $this->artisan('sidatex:backfill-neraca-kabkota --dry-run')
                ->expectsOutputToContain('DITOLAK (Safety Guard Testing)')
                ->assertExitCode(1);
        } finally {
            DB::setDefaultConnection('sqlite');
        }
    }

    public function test_execute_rejected_when_user_id_is_missing(): void
    {
        $this->seedAllFiveTargetBatches();
        $logBefore = DB::table('activity_logs')->count();

        $this->artisan('sidatex:backfill-neraca-kabkota --execute --expect-audit-counts')
            ->expectsOutputToContain('wajib menyertakan opsi --user-id')
            ->assertExitCode(1);

        $this->assertSame(4695, $this->countTargetNulls());
        $this->assertSame($logBefore, DB::table('activity_logs')->count());
    }

    public function test_execute_rejected_when_user_id_is_invalid_or_nonexistent(): void
    {
        $this->seedAllFiveTargetBatches();
        $logBefore = DB::table('activity_logs')->count();

        $this->artisan('sidatex:backfill-neraca-kabkota --execute --expect-audit-counts --user-id=abc')
            ->expectsOutputToContain('tidak valid')
            ->assertExitCode(1);

        $this->artisan('sidatex:backfill-neraca-kabkota --execute --expect-audit-counts --user-id=999999')
            ->expectsOutputToContain('User ID 999999 tidak ditemukan pada tabel users')
            ->assertExitCode(1);

        $this->assertSame(4695, $this->countTargetNulls());
        $this->assertSame($logBefore, DB::table('activity_logs')->count());
    }

    public function test_execute_rejected_without_expect_audit_counts_flag(): void
    {
        $this->seedAllFiveTargetBatches();
        $logBefore = DB::table('activity_logs')->count();

        $this->artisan("sidatex:backfill-neraca-kabkota --execute --user-id={$this->auditUserId}")
            ->expectsOutputToContain('wajib menyertakan opsi --expect-audit-counts')
            ->assertExitCode(1);

        $this->assertSame(4695, $this->countTargetNulls());
        $this->assertSame($logBefore, DB::table('activity_logs')->count());
    }

    public function test_execute_declined_or_conflicting_flags_never_mutates_database(): void
    {
        $this->seedAllFiveTargetBatches();
        $logBefore = DB::table('activity_logs')->count();

        $this->artisan("sidatex:backfill-neraca-kabkota --dry-run --execute --expect-audit-counts --user-id={$this->auditUserId}")
            ->assertExitCode(1);

        $this->artisan($this->executeCommand())
            ->expectsConfirmation($this->confirmPrompt(4695, 0), 'no')
            ->expectsOutputToContain('Eksekusi dibatalkan')
            ->assertExitCode(0);

        $this->assertSame(4695, $this->countTargetNulls());
        $this->assertSame($logBefore, DB::table('activity_logs')->count());
    }

    public function test_wrong_or_incomplete_confirmation_phrase_cancels_execution(): void
    {
        $this->seedAllFiveTargetBatches();
        $logBefore = DB::table('activity_logs')->count();

        foreach (['BACKFILL NERACA', 'backfill neraca 2026 jun-okt', ''] as $wrongPhrase) {
            $this->artisan($this->executeCommand())
                ->expectsConfirmation($this->confirmPrompt(4695, 0), 'yes')
                ->expectsQuestion($this->phrasePrompt(), $wrongPhrase)
                ->expectsOutputToContain('Frasa konfirmasi tidak sesuai')
                ->assertExitCode(1);
        }

        $this->assertSame(4695, $this->countTargetNulls());
        $this->assertSame($logBefore, DB::table('activity_logs')->count());
    }

    public function test_execute_maps_all_riau_codes_1401_to_1410_1471_1473_preserving_positional_duplicates(): void
    {
        $this->seedAllFiveTargetBatches();
        $kabkotaByCode = DB::table('master_kabkota')->pluck('kabkota_id', 'kode_kabkota')->toArray();

        $this->artisan($this->executeCommand())
            ->expectsConfirmation($this->confirmPrompt(4695, 0), 'yes')
            ->expectsQuestion($this->phrasePrompt(), self::CONFIRMATION_PHRASE)
            ->expectsOutputToContain('Backfill selesai')
            ->assertExitCode(0);

        $this->assertSame(0, $this->countTargetNulls());

        // Verifikasi seluruh 12 kode Riau (plus 2 baris HS/nilai/berat identik beda posisi: 1404 & 1473) pada Batch #66
        $batch66Rows = DB::table('neraca_transactions')
            ->where('batch_id', 66)
            ->orderBy('transaction_id')
            ->get()
            ->values();

        $this->assertCount(895, $batch66Rows);
        $expectedCodes66 = array_merge($this->allRiauCodes, ['1404', '1473']);
        foreach ($expectedCodes66 as $idx => $expectedCode) {
            $this->assertSame(
                (int) $kabkotaByCode[$expectedCode],
                (int) $batch66Rows[$idx]->kabkota_id,
                "Posisi #{$idx} seharusnya terpetakan ke {$expectedCode}."
            );
        }
    }

    public function test_execute_with_exact_4695_audit_rows_maps_all_rows_and_writes_cli_activity_log(): void
    {
        $this->seedAllFiveTargetBatches();
        $logBefore = DB::table('activity_logs')->count();

        $this->assertSame(4695, $this->countTargetNulls());

        $this->artisan($this->executeCommand())
            ->expectsConfirmation($this->confirmPrompt(4695, 0), 'yes')
            ->expectsQuestion($this->phrasePrompt(), self::CONFIRMATION_PHRASE)
            ->expectsOutputToContain('Total diperbarui: 4695, total dilewati: 0')
            ->assertExitCode(0);

        $this->assertSame(0, $this->countTargetNulls());
        $this->assertSame($logBefore + 5, DB::table('activity_logs')->count());

        $logs = DB::table('activity_logs')
            ->where('aktivitas', 'Backfill Kabkota Neraca')
            ->orderBy('log_id')
            ->get();
        $this->assertCount(5, $logs);
        foreach ($logs as $log) {
            $this->assertSame($this->auditUserId, (int) $log->user_id);
            $this->assertNull($log->ip_address, 'Eksekusi CLI tidak boleh mengarang alamat IP.');
        }
    }

    public function test_fourth_batch_failure_after_first_three_batches_rolls_back_all_five_batches_and_logs(): void
    {
        $this->seedAllFiveTargetBatches();
        $logBefore = DB::table('activity_logs')->count();

        $hookActive = true;
        $batch48Corrupted = false;
        DB::listen(function (QueryExecuted $query) use (&$hookActive, &$batch48Corrupted): void {
            if (!$hookActive || $batch48Corrupted) {
                return;
            }

            if (str_contains($query->sql, 'insert into "activity_logs"')
                && collect($query->bindings)->contains(fn ($b) => is_string($b) && str_contains($b, 'Batch #47'))
            ) {
                $batch48Corrupted = true;
                DB::table('neraca_transactions')
                    ->where('batch_id', 48)
                    ->update(['nilai' => '999999.999999']);
            }
        });

        try {
            $this->artisan($this->executeCommand())
                ->expectsConfirmation($this->confirmPrompt(4695, 0), 'yes')
                ->expectsQuestion($this->phrasePrompt(), self::CONFIRMATION_PHRASE)
                ->expectsOutputToContain('Seluruh transaksi 5 batch di-rollback')
                ->assertExitCode(1);
        } finally {
            $hookActive = false;
        }

        $this->assertTrue($batch48Corrupted, 'Simulasi gangguan pada batch ke-4 harus terpicu.');
        $this->assertSame(4695, $this->countTargetNulls());
        $this->assertSame($logBefore, DB::table('activity_logs')->count());
    }

    public function test_batch_metadata_change_after_preflight_cancels_entire_transaction(): void
    {
        $this->seedAllFiveTargetBatches();
        $logBefore = DB::table('activity_logs')->count();

        $hookActive = true;
        $metadataTampered = false;
        DB::listen(function (QueryExecuted $query) use (&$hookActive, &$metadataTampered): void {
            if (!$hookActive || $metadataTampered) {
                return;
            }

            if (str_contains($query->sql, 'from "neraca_transactions"')
                && $query->bindings === [67]
            ) {
                $metadataTampered = true;
                DB::table('data_batches')
                    ->where('batch_id', 66)
                    ->update(['jenis_data' => 'Impor']);
            }
        });

        try {
            $this->artisan($this->executeCommand())
                ->expectsConfirmation($this->confirmPrompt(4695, 0), 'yes')
                ->expectsQuestion($this->phrasePrompt(), self::CONFIRMATION_PHRASE)
                ->expectsOutputToContain('bukan transaksi Ekspor')
                ->assertExitCode(1);
        } finally {
            $hookActive = false;
        }

        $this->assertTrue($metadataTampered);
        $this->assertSame(4695, $this->countTargetNulls());
        $this->assertSame($logBefore, DB::table('activity_logs')->count());
    }

    public function test_dbf_sha256_fingerprint_change_after_preflight_cancels_entire_transaction(): void
    {
        $this->seedAllFiveTargetBatches();
        $logBefore = DB::table('activity_logs')->count();

        $hookActive = true;
        $dbfTampered = false;
        DB::listen(function (QueryExecuted $query) use (&$hookActive, &$dbfTampered): void {
            if (!$hookActive || $dbfTampered) {
                return;
            }

            if (str_contains($query->sql, 'from "neraca_transactions"')
                && $query->bindings === [67]
            ) {
                $dbfTampered = true;
                $path66 = Storage::disk('local')->path('uploads/raw_neraca/14_Atap_ekspor_2606_PROVORIG_based.DBF');
                $raw = file_get_contents($path66);
                $replaced = preg_replace('/NonMigas/', 'NonMigs1', (string) $raw, 1);
                file_put_contents($path66, $replaced);
            }
        });

        try {
            $this->artisan($this->executeCommand())
                ->expectsConfirmation($this->confirmPrompt(4695, 0), 'yes')
                ->expectsQuestion($this->phrasePrompt(), self::CONFIRMATION_PHRASE)
                ->expectsOutputToContain('Fingerprint SHA-256 berkas DBF batch #66 berubah')
                ->assertExitCode(1);
        } finally {
            $hookActive = false;
        }

        $this->assertTrue($dbfTampered);
        $this->assertSame(4695, $this->countTargetNulls());
        $this->assertSame($logBefore, DB::table('activity_logs')->count());
    }

    public function test_code_1400_is_rejected_and_rolls_back_without_partial_update(): void
    {
        $this->seedAllFiveTargetBatches([
            66 => [
                ['provorig' => '1404', 'hs' => '15111000', 'nilai' => '1000.000000', 'berat' => '2000.000000'],
                ['provorig' => '1400', 'hs' => '15119099', 'nilai' => '1500.000000', 'berat' => '2500.000000'],
            ],
        ]);
        $logBefore = DB::table('activity_logs')->count();

        $this->artisan('sidatex:backfill-neraca-kabkota --dry-run')
            ->expectsOutputToContain("kode PROVORIG '1400' ditolak")
            ->assertExitCode(1);

        $this->artisan($this->executeCommand())
            ->expectsOutputToContain("kode PROVORIG '1400' ditolak")
            ->assertExitCode(1);

        $this->assertSame(4695, $this->countTargetNulls());
        $this->assertSame($logBefore, DB::table('activity_logs')->count());
    }

    public function test_neraca_impor_and_year_2025_are_never_touched(): void
    {
        $this->seedAllFiveTargetBatches();

        $imporBatchId = $this->insertBatch(901, 'neraca', 'Impor', '2026', '08', 'impor_2026_08.dbf', '0.01');
        $this->insertTransaction($imporBatchId, '15111000', '3000.000000', '4000.000000', 'Impor', '2026', '08', null);

        $ekspor2025BatchId = $this->insertBatch(902, 'neraca', 'Ekspor', '2025', '01', 'ekspor_2025_01.dbf', '0.01');
        $this->insertTransaction($ekspor2025BatchId, '15111000', '18.000000', '46.600000', 'Ekspor', '2025', '01', null);

        $this->artisan($this->executeCommand())
            ->expectsConfirmation($this->confirmPrompt(4695, 0), 'yes')
            ->expectsQuestion($this->phrasePrompt(), self::CONFIRMATION_PHRASE)
            ->assertExitCode(0);

        $this->assertNull(DB::table('neraca_transactions')->where('batch_id', $imporBatchId)->value('kabkota_id'));
        $this->assertNull(DB::table('neraca_transactions')->where('batch_id', $ekspor2025BatchId)->value('kabkota_id'));

        DB::table('data_batches')->where('batch_id', 47)->update(['jenis_data' => 'Impor']);
        $this->artisan('sidatex:backfill-neraca-kabkota --dry-run')
            ->expectsOutputToContain('bukan transaksi Ekspor')
            ->assertExitCode(1);

        DB::table('data_batches')->where('batch_id', 47)->update(['jenis_data' => 'Ekspor', 'periode_tahun' => '2025']);
        $this->artisan('sidatex:backfill-neraca-kabkota --dry-run')
            ->expectsOutputToContain('tidak sesuai target (2026-08)')
            ->assertExitCode(1);
    }

    public function test_already_mapped_matching_transactions_are_skipped_and_reexecution_is_idempotent(): void
    {
        $kabkotaByCode = DB::table('master_kabkota')->pluck('kabkota_id', 'kode_kabkota')->toArray();
        $kuansingId = (int) $kabkotaByCode['1401'];
        $logBefore = DB::table('activity_logs')->count();

        $this->seedAllFiveTargetBatches([
            66 => [
                ['provorig' => '1401', 'hs' => '15111000', 'nilai' => '100.000000', 'berat' => '200.000000', 'existing_kabkota_id' => $kuansingId],
                ['provorig' => '1404', 'hs' => '15119099', 'nilai' => '300.000000', 'berat' => '400.000000'],
            ],
        ]);

        // Eksekusi pertama: 4.694 diperbarui, 1 dilewati (cocok)
        $this->artisan($this->executeCommand())
            ->expectsConfirmation($this->confirmPrompt(4694, 1), 'yes')
            ->expectsQuestion($this->phrasePrompt(), self::CONFIRMATION_PHRASE)
            ->expectsOutputToContain('894 diperbarui, 1 dilewati')
            ->assertExitCode(0);

        $rows = DB::table('neraca_transactions')->where('batch_id', 66)->orderBy('transaction_id')->get()->values();
        $this->assertSame($kuansingId, (int) $rows[0]->kabkota_id);
        $this->assertSame((int) $kabkotaByCode['1404'], (int) $rows[1]->kabkota_id);

        $logAfterFirst = DB::table('activity_logs')->count();
        $this->assertSame($logBefore + 5, $logAfterFirst);

        // Eksekusi ulang: harus idempotent penuh (0 diperbarui, 4695 dilewati, dan TIDAK menggandakan activity_logs)
        $this->artisan($this->executeCommand())
            ->expectsConfirmation($this->confirmPrompt(0, 4695), 'yes')
            ->expectsQuestion($this->phrasePrompt(), self::CONFIRMATION_PHRASE)
            ->expectsOutputToContain('Total diperbarui: 0, total dilewati: 4695')
            ->assertExitCode(0);

        $this->assertSame($logAfterFirst, DB::table('activity_logs')->count());
    }

    public function test_mismatched_existing_kabkota_id_is_rejected_and_rolls_back(): void
    {
        $kabkotaByCode = DB::table('master_kabkota')->pluck('kabkota_id', 'kode_kabkota')->toArray();
        $pekanbaruId = (int) $kabkotaByCode['1471'];
        $logBefore = DB::table('activity_logs')->count();

        $this->seedAllFiveTargetBatches([
            66 => [
                ['provorig' => '1404', 'hs' => '15111000', 'nilai' => '100.000000', 'berat' => '200.000000'],
                ['provorig' => '1401', 'hs' => '15119099', 'nilai' => '300.000000', 'berat' => '400.000000', 'existing_kabkota_id' => $pekanbaruId],
            ],
        ]);

        $this->artisan('sidatex:backfill-neraca-kabkota --dry-run')
            ->expectsOutputToContain('Konflik kabkota_id')
            ->assertExitCode(1);

        $this->artisan($this->executeCommand())
            ->expectsOutputToContain('Konflik kabkota_id')
            ->assertExitCode(1);

        $rows = DB::table('neraca_transactions')->where('batch_id', 66)->orderBy('transaction_id')->get()->values();
        $this->assertNull($rows[0]->kabkota_id);
        $this->assertSame($pekanbaruId, (int) $rows[1]->kabkota_id);
        $this->assertSame($logBefore, DB::table('activity_logs')->count());
    }

    public function test_swapped_file_size_or_negara_mismatch_causes_rejection(): void
    {
        $this->seedAllFiveTargetBatches();
        $logBefore = DB::table('activity_logs')->count();

        DB::table('data_batches')->where('batch_id', 48)->update(['ukuran_file' => '9.99']);
        $this->artisan('sidatex:backfill-neraca-kabkota --dry-run')
            ->expectsOutputToContain('Ukuran berkas DBF')
            ->assertExitCode(1);

        $path48 = Storage::disk('local')->path('uploads/raw_neraca/14_Atap_ekspor_2609_PROVORIG_based.DBF');
        $actualSizeMb = number_format(round(filesize($path48) / (1024 * 1024), 2), 2, '.', '');
        DB::table('data_batches')->where('batch_id', 48)->update(['ukuran_file' => $actualSizeMb]);

        $otherNegaraId = DB::table('master_negara')->where('negara_id', '!=', $this->testNegaraId)->value('negara_id');
        if ($otherNegaraId !== null) {
            DB::table('neraca_transactions')->where('batch_id', 48)->update(['negara_id' => (int) $otherNegaraId]);
            $this->artisan($this->executeCommand())
                ->expectsOutputToContain('Ketidaksesuaian negara')
                ->assertExitCode(1);
        }

        $this->assertSame($logBefore, DB::table('activity_logs')->count());
    }

    public function test_record_count_mismatch_cancels_batch_without_update(): void
    {
        $this->seedAllFiveTargetBatches();
        $logBefore = DB::table('activity_logs')->count();

        DB::table('neraca_transactions')->where('batch_id', 46)->delete();

        $this->artisan($this->executeCommand())
            ->expectsOutputToContain('Ketidaksesuaian jumlah record')
            ->assertExitCode(1);

        $this->assertSame(895, DB::table('neraca_transactions')->where('batch_id', 66)->whereNull('kabkota_id')->count());
        $this->assertSame($logBefore, DB::table('activity_logs')->count());
    }

    public function test_hs_nilai_and_berat_mismatch_cause_rollback(): void
    {
        $cases = [
            'hs_mismatch' => ['dbf_hs' => '15119099', 'db_hs' => '15111000', 'dbf_val' => '250.123456', 'db_val' => '250.123456', 'dbf_wgt' => '500.000001', 'db_wgt' => '500.000001'],
            'nilai_mismatch' => ['dbf_hs' => '15119099', 'db_hs' => '15119099', 'dbf_val' => '250.123456', 'db_val' => '250.123457', 'dbf_wgt' => '500.000001', 'db_wgt' => '500.000001'],
            'berat_mismatch' => ['dbf_hs' => '15119099', 'db_hs' => '15119099', 'dbf_val' => '250.123456', 'db_val' => '250.123456', 'dbf_wgt' => '500.000001', 'db_wgt' => '500.000002'],
        ];

        foreach ($cases as $label => $c) {
            DB::table('neraca_transactions')->whereIn('batch_id', [66, 46, 47, 48, 67])->delete();
            DB::table('data_batches')->whereIn('batch_id', [66, 46, 47, 48, 67])->delete();

            $this->seedAllFiveTargetBatches([
                66 => [
                    ['provorig' => '1404', 'hs' => '15111000', 'nilai' => '100.000000', 'berat' => '200.000000'],
                    [
                        'provorig' => '1473',
                        'hs' => $c['dbf_hs'],
                        'db_hs' => $c['db_hs'],
                        'nilai' => $c['dbf_val'],
                        'db_nilai' => $c['db_val'],
                        'berat' => $c['dbf_wgt'],
                        'db_berat' => $c['db_wgt'],
                    ],
                ],
            ]);

            $this->artisan($this->executeCommand())
                ->assertExitCode(1);

            $this->assertSame(
                4695,
                $this->countTargetNulls(),
                "Kasus {$label} tidak boleh memperbarui baris apa pun."
            );
        }
    }

    public function test_unknown_region_code_causes_rollback(): void
    {
        $this->seedAllFiveTargetBatches([
            66 => [
                ['provorig' => '1404', 'hs' => '15111000', 'nilai' => '100.000000', 'berat' => '200.000000'],
                ['provorig' => '1499', 'hs' => '15119099', 'nilai' => '300.000000', 'berat' => '400.000000'],
            ],
        ]);
        $logBefore = DB::table('activity_logs')->count();

        $this->artisan($this->executeCommand())
            ->expectsOutputToContain("kode wilayah PROVORIG '1499' tidak ditemukan")
            ->assertExitCode(1);

        $this->assertSame(4695, $this->countTargetNulls());
        $this->assertSame($logBefore, DB::table('activity_logs')->count());
    }

    private function executeCommand(): string
    {
        return "sidatex:backfill-neraca-kabkota --execute --expect-audit-counts --user-id={$this->auditUserId}";
    }

    private function confirmPrompt(int $toUpdate, int $skipped): string
    {
        return "Konfirmasi EKSEKUSI (1/2): lanjutkan pembaruan {$toUpdate} baris (dilewati: {$skipped}) pada :memory: oleh User ID {$this->auditUserId}?";
    }

    private function phrasePrompt(): string
    {
        return 'Konfirmasi EKSEKUSI (2/2): ketik persis frasa "' . self::CONFIRMATION_PHRASE . '" untuk melanjutkan';
    }

    private function countTargetNulls(): int
    {
        return DB::table('neraca_transactions')
            ->whereIn('batch_id', [66, 46, 47, 48, 67])
            ->whereNull('kabkota_id')
            ->count();
    }

    /**
     * Menyiapkan 5 batch target (66, 46, 47, 48, 67) sesuai jumlah audit (4.695 baris) di Storage::fake('local').
     *
     * @param array<int, array<int, array<string, mixed>>> $overrides
     */
    private function seedAllFiveTargetBatches(array $overrides = []): void
    {
        $specs = [
            66 => '06',
            46 => '07',
            47 => '08',
            48 => '09',
            67 => '10',
        ];

        $defaultBatch66Prefix = [];
        foreach ($this->allRiauCodes as $i => $code) {
            $defaultBatch66Prefix[] = [
                'provorig' => $code,
                'hs' => '15111000',
                'nilai' => sprintf('10%02d.123456', $i + 1),
                'berat' => sprintf('20%02d.654321', $i + 1),
            ];
        }
        $defaultBatch66Prefix[] = [
            'provorig' => '1404',
            'hs' => '15119099',
            'nilai' => '5555.555555',
            'berat' => '7777.777777',
        ];
        $defaultBatch66Prefix[] = [
            'provorig' => '1473',
            'hs' => '15119099',
            'nilai' => '5555.555555',
            'berat' => '7777.777777',
        ];

        $provinsiId = (int) (DB::table('master_provinsi')->where('kode_provinsi', '14')->value('provinsi_id') ?? 4);
        $now = now();

        foreach ($specs as $batchId => $bulan) {
            $filename = "14_Atap_ekspor_26{$bulan}_PROVORIG_based.DBF";
            $targetCount = self::AUDIT_COUNTS[$batchId];
            $rows = $overrides[$batchId] ?? ($batchId === 66 ? $defaultBatch66Prefix : []);

            for ($i = count($rows); $i < $targetCount; $i++) {
                $rows[] = [
                    'provorig' => $this->allRiauCodes[$i % count($this->allRiauCodes)],
                    'hs' => '15111000',
                    'nilai' => sprintf('%d.123456', ($batchId * 1000) + $i + 1),
                    'berat' => sprintf('%d.654321', ($batchId * 1000) + $i + 1),
                ];
            }

            $dbfRecords = [];
            $txPayloads = [];
            foreach ($rows as $row) {
                $hs = (string) ($row['hs'] ?? '15111000');
                $dbfRecords[] = [
                    'YEAR' => '2026',
                    'MTH' => $bulan,
                    'KODE_HS' => $hs,
                    'HS2' => substr($hs, 0, 2),
                    'PEL_MUAT' => $this->testPelabuhanLocode,
                    'PROVORIG2' => '14',
                    'PROVORIG' => (string) $row['provorig'],
                    'NGRTUJUAN' => $this->testNegaraIso,
                    'NEGARA' => $this->testNegaraKode,
                    'PELABUHAN' => $this->testPelabuhanBps,
                    'NETTO' => (string) $row['berat'],
                    'FOB' => (string) $row['nilai'],
                    'KETERANGAN' => 'NonMigas',
                ];

                $txPayloads[] = [
                    'batch_id' => $batchId,
                    'hs_id' => null,
                    'hs_code_raw' => (string) ($row['db_hs'] ?? $hs),
                    'hs_desc_raw' => 'Komoditas Uji Backfill',
                    'mapping_status' => 'unmapped',
                    'negara_id' => $this->testNegaraId,
                    'provinsi_id' => $provinsiId,
                    'kabkota_id' => $row['existing_kabkota_id'] ?? null,
                    'pelabuhan_id' => $this->testPelabuhanId,
                    'kode_kppbc' => null,
                    'nama_kppbc' => null,
                    'jenis_transaksi' => 'Ekspor',
                    'tipe_sumber' => 'neraca',
                    'bulan' => sprintf('%02d', (int) $bulan),
                    'tahun' => '2026',
                    'berat' => (string) ($row['db_berat'] ?? $row['berat']),
                    'nilai' => (string) ($row['db_nilai'] ?? $row['nilai']),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            $dbfPath = Storage::disk('local')->path("uploads/raw_neraca/{$filename}");
            $this->createSyntheticNeracaEksporDbf($dbfPath, $dbfRecords);
            $sizeMb = number_format(round(filesize($dbfPath) / (1024 * 1024), 2), 2, '.', '');

            $this->insertBatch($batchId, 'neraca', 'Ekspor', '2026', $bulan, $filename, $sizeMb);

            foreach (array_chunk($txPayloads, 40) as $chunk) {
                DB::table('neraca_transactions')->insert($chunk);
            }
        }
    }

    private function insertBatch(
        int $batchId,
        string $tipeSumber,
        string $jenisData,
        string $tahun,
        string $bulan,
        string $namaFile,
        string $ukuranFileMb
    ): int {
        $now = now();

        DB::table('data_batches')->insert([
            'batch_id' => $batchId,
            'nama_file' => $namaFile,
            'jenis_data' => $jenisData,
            'periode_tahun' => $tahun,
            'periode_bulan' => $bulan,
            'tipe_sumber' => $tipeSumber,
            'ukuran_file' => $ukuranFileMb,
            'status' => 'RILIS',
            'uploaded_by' => $this->auditUserId,
            'uploaded_at' => $now,
            'released_by' => $this->auditUserId,
            'released_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $batchId;
    }

    private function insertTransaction(
        int $batchId,
        string $hsCodeRaw,
        string $nilai,
        string $berat,
        string $jenisTransaksi,
        string $tahun,
        string $bulan,
        ?int $kabkotaId
    ): void {
        $provinsiId = (int) (DB::table('master_provinsi')->where('kode_provinsi', '14')->value('provinsi_id') ?? 4);
        $now = now();

        DB::table('neraca_transactions')->insert([
            'batch_id' => $batchId,
            'hs_id' => null,
            'hs_code_raw' => $hsCodeRaw,
            'hs_desc_raw' => 'Komoditas Uji Backfill',
            'mapping_status' => 'unmapped',
            'negara_id' => $this->testNegaraId,
            'provinsi_id' => $provinsiId,
            'kabkota_id' => $kabkotaId,
            'pelabuhan_id' => $this->testPelabuhanId,
            'kode_kppbc' => $jenisTransaksi === 'Impor' ? '021200' : null,
            'nama_kppbc' => $jenisTransaksi === 'Impor' ? 'KPPBC PEKANBARU' : null,
            'jenis_transaksi' => $jenisTransaksi,
            'tipe_sumber' => 'neraca',
            'bulan' => sprintf('%02d', (int) $bulan),
            'tahun' => sprintf('%04d', (int) $tahun),
            'berat' => $berat,
            'nilai' => $nilai,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    /**
     * Membuat berkas DBF dBase III sintetis untuk pengujian Ekspor Neraca (format v2 PROVORIG2).
     *
     * @param array<int, array<string, string>> $rows
     */
    private function createSyntheticNeracaEksporDbf(string $path, array $rows): void
    {
        $fields = [
            ['name' => 'YEAR', 'type' => 'C', 'length' => 4, 'decimals' => 0],
            ['name' => 'MTH', 'type' => 'C', 'length' => 2, 'decimals' => 0],
            ['name' => 'KODE_HS', 'type' => 'C', 'length' => 10, 'decimals' => 0],
            ['name' => 'HS2', 'type' => 'C', 'length' => 2, 'decimals' => 0],
            ['name' => 'PEL_MUAT', 'type' => 'C', 'length' => 10, 'decimals' => 0],
            ['name' => 'PROVORIG2', 'type' => 'C', 'length' => 2, 'decimals' => 0],
            ['name' => 'PROVORIG', 'type' => 'C', 'length' => 4, 'decimals' => 0],
            ['name' => 'NGRTUJUAN', 'type' => 'C', 'length' => 10, 'decimals' => 0],
            ['name' => 'NEGARA', 'type' => 'C', 'length' => 4, 'decimals' => 0],
            ['name' => 'PELABUHAN', 'type' => 'C', 'length' => 6, 'decimals' => 0],
            ['name' => 'NETTO', 'type' => 'N', 'length' => 20, 'decimals' => 6],
            ['name' => 'FOB', 'type' => 'N', 'length' => 20, 'decimals' => 6],
            ['name' => 'KETERANGAN', 'type' => 'C', 'length' => 12, 'decimals' => 0],
        ];

        $headerLength = 32 + (count($fields) * 32) + 1;
        $recordLength = 1 + array_sum(array_column($fields, 'length'));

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
            $header .= str_pad(substr($f['name'], 0, 10), 11, "\x00")
                . $f['type']
                . pack('V', 0)
                . pack('CC', $f['length'], $f['decimals'])
                . str_repeat("\x00", 14);
        }
        $header .= "\x0D";

        $body = '';
        foreach ($rows as $row) {
            $rec = ' ';
            foreach ($fields as $f) {
                $val = (string) ($row[$f['name']] ?? '');
                $rec .= $f['type'] === 'N'
                    ? str_pad(substr($val, -$f['length']), $f['length'], ' ', STR_PAD_LEFT)
                    : str_pad(substr($val, 0, $f['length']), $f['length'], ' ', STR_PAD_RIGHT);
            }
            $body .= $rec;
        }
        $body .= "\x1A";

        file_put_contents($path, $header . $body);
    }
}
