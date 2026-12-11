<?php

namespace App\Console\Commands;

use App\Models\DataBatch;
use App\Services\Parsers\ExportNeracaDbfParser;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class BackfillNeracaKabkotaCommand extends Command
{
    /**
     * Batch target resmi hasil audit Neraca Ekspor Juni–Oktober 2026.
     *
     * @var array<int, array{tahun:string, bulan:string, audit_rows:int}>
     */
    private const TARGET_BATCHES = [
        66 => ['tahun' => '2026', 'bulan' => '06', 'audit_rows' => 895],
        46 => ['tahun' => '2026', 'bulan' => '07', 'audit_rows' => 960],
        47 => ['tahun' => '2026', 'bulan' => '08', 'audit_rows' => 925],
        48 => ['tahun' => '2026', 'bulan' => '09', 'audit_rows' => 950],
        67 => ['tahun' => '2026', 'bulan' => '10', 'audit_rows' => 965],
    ];

    private const CONFIRMATION_PHRASE = 'BACKFILL NERACA 2026 JUN-OKT';

    protected $signature = 'sidatex:backfill-neraca-kabkota
        {--dry-run : Jalankan simulasi read-only tanpa mengubah database (mode default)}
        {--execute : Jalankan pembaruan kabkota_id setelah konfirmasi ganda (wajib --user-id dan --expect-audit-counts)}
        {--expect-audit-counts : Wajibkan jumlah baris setiap batch sesuai baseline audit (4.695 baris)}
        {--user-id= : ID pengguna aktif pada tabel users yang mengeksekusi perintah (wajib pada --execute)}';

    protected $description = 'Backfill deterministik kabkota_id pada 5 batch Neraca Ekspor Juni–Oktober 2026 dari arsip DBF (default: --dry-run).';

    public function handle(ExportNeracaDbfParser $parser): int
    {
        if ($this->option('dry-run') && $this->option('execute')) {
            $this->error('Opsi --dry-run dan --execute tidak dapat digunakan secara bersamaan.');
            return self::FAILURE;
        }

        $isExecute = (bool) $this->option('execute');
        $expectAuditCounts = (bool) $this->option('expect-audit-counts');
        $env = (string) app()->environment();
        $driver = DB::connection()->getDriverName();
        $dbName = DB::connection()->getDatabaseName();

        $this->info('=== BACKFILL DETERMINISTIK KABKOTA_ID NERACA EKSPOR (JUNI–OKTOBER 2026) ===');
        $this->line('Mode Aktif  : ' . ($isExecute ? 'EXECUTE (Satu transaksi atomik + konfirmasi ganda)' : 'DRY-RUN (Read-only, tanpa mutasi database)'));
        $this->line("Environment : {$env}");
        $this->line("Koneksi DB  : {$driver} / {$dbName}");
        $this->newLine();

        try {
            $this->enforceEnvironmentAndDatabaseGuard($isExecute, $env, $driver, $dbName);

            $auditUser = null;
            if ($isExecute) {
                if (!$expectAuditCounts) {
                    throw new RuntimeException('DITOLAK: Mode --execute wajib menyertakan opsi --expect-audit-counts.');
                }
                $auditUser = $this->resolveRequiredAuditUser();
            }

            $masters = $this->loadMasterLookupTables();
        } catch (Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        $plans = [];
        $hasFailure = false;
        $totalDbf = 0;
        $totalDb = 0;
        $totalToUpdate = 0;
        $totalSkipped = 0;
        $totalUnmapped = 0;

        foreach (self::TARGET_BATCHES as $batchId => $expected) {
            $plan = $this->inspectBatchPlan($batchId, $expected, $masters, $parser, $expectAuditCounts);
            $plans[] = $plan;

            $totalDbf += $plan['total_dbf'];
            $totalDb += $plan['total_db'];
            $totalToUpdate += $plan['to_update'];
            $totalSkipped += $plan['skipped'];
            $totalUnmapped += $plan['unmapped'];

            if (!$plan['valid']) {
                $hasFailure = true;
            }
        }

        $this->renderSummaryTable($plans, $totalDbf, $totalDb, $totalToUpdate, $totalSkipped, $totalUnmapped);

        if ($hasFailure) {
            $this->newLine();
            $this->error('Validasi gagal pada satu atau lebih batch target. Proses dibatalkan tanpa mengubah data.');
            foreach ($plans as $plan) {
                if (!$plan['valid']) {
                    $this->error(" - Batch #{$plan['batch_id']} ({$plan['periode']}): {$plan['error']}");
                }
            }
            return self::FAILURE;
        }

        if (!$isExecute) {
            $this->newLine();
            $this->info('Simulasi DRY-RUN selesai. Tidak ada data yang diubah.');
            return self::SUCCESS;
        }

        $actorLabel = trim((string) ($auditUser->nama ?? $auditUser->name ?? $auditUser->username ?? "User #{$auditUser->id}"));
        $this->newLine();
        $this->info('--- RINGKASAN KONFIRMASI EKSEKUSI ---');
        $this->line("Environment     : {$env}");
        $this->line("Database Target : {$driver} / {$dbName}");
        $this->line('Batch Target    : #66 (2026-06), #46 (2026-07), #47 (2026-08), #48 (2026-09), #67 (2026-10)');
        $this->line("Akan Diperbarui : {$totalToUpdate} baris");
        $this->line("Akan Dilewati   : {$totalSkipped} baris");
        $this->line("User Pelaksana  : ID {$auditUser->id} ({$actorLabel})");

        if (!$this->confirm(
            "Konfirmasi EKSEKUSI (1/2): lanjutkan pembaruan {$totalToUpdate} baris (dilewati: {$totalSkipped}) pada {$dbName} oleh User ID {$auditUser->id}?",
            false
        )) {
            $this->warn('Eksekusi dibatalkan oleh pengguna pada langkah konfirmasi pertama. Tidak ada perubahan yang dilakukan.');
            return self::SUCCESS;
        }

        $typedPhrase = (string) $this->ask(
            'Konfirmasi EKSEKUSI (2/2): ketik persis frasa "' . self::CONFIRMATION_PHRASE . '" untuk melanjutkan'
        );
        if ($typedPhrase !== self::CONFIRMATION_PHRASE) {
            $this->error('Frasa konfirmasi tidak sesuai ("' . self::CONFIRMATION_PHRASE . '"). Eksekusi dibatalkan tanpa perubahan.');
            return self::FAILURE;
        }

        try {
            $batchResults = $this->executeAllBatches($plans, $parser, (int) $auditUser->id, $expectAuditCounts);
        } catch (Throwable $e) {
            $this->error("Seluruh transaksi 5 batch di-rollback karena kegagalan validasi/eksekusi: {$e->getMessage()}");
            return self::FAILURE;
        }

        $executedUpdated = 0;
        $executedSkipped = 0;
        foreach ($batchResults as $res) {
            $executedUpdated += $res['updated'];
            $executedSkipped += $res['skipped'];
            $this->info("Batch #{$res['batch_id']} ({$res['periode']}) commit sukses: {$res['updated']} diperbarui, {$res['skipped']} dilewati.");
        }

        $this->newLine();
        $this->info("Backfill selesai. Total diperbarui: {$executedUpdated}, total dilewati: {$executedSkipped}.");

        return self::SUCCESS;
    }

    /**
     * Memastikan mode --execute hanya berjalan pada APP_ENV=local, driver mysql, dan database sidatex
     * (dengan pengecualian khusus pengujian otomatis PHPUnit yang terisolasi pada SQLite :memory:).
     */
    private function enforceEnvironmentAndDatabaseGuard(bool $isExecute, string $env, string $driver, string $dbName): void
    {
        $isPhpUnitInMemory = defined('PHPUNIT_COMPOSER_INSTALL')
            && $env === 'testing'
            && $driver === 'sqlite'
            && $dbName === ':memory:';

        if ($isPhpUnitInMemory) {
            return;
        }

        if ($env === 'testing') {
            throw new RuntimeException(
                "DITOLAK (Safety Guard Testing): Environment 'testing' dengan koneksi '{$driver}/{$dbName}' tidak diizinkan."
            );
        }

        if ($env !== 'local' || $driver !== 'mysql' || $dbName !== 'sidatex') {
            $modeLabel = $isExecute ? '--execute' : '--dry-run';
            throw new RuntimeException(
                "DITOLAK (Environment/Database Guard): Mode {$modeLabel} hanya diizinkan pada APP_ENV=local dengan koneksi mysql/sidatex (aktif: env='{$env}', db='{$driver}/{$dbName}')."
            );
        }
    }

    /**
     * Mewajibkan --user-id eksplisit yang ada di tabel users pada mode --execute tanpa fallback otomatis.
     */
    private function resolveRequiredAuditUser(): object
    {
        $requestedUserId = $this->option('user-id');
        if ($requestedUserId === null || trim((string) $requestedUserId) === '') {
            throw new RuntimeException('DITOLAK: Mode --execute wajib menyertakan opsi --user-id=<id> yang valid (pemilihan otomatis dinonaktifkan).');
        }

        $raw = trim((string) $requestedUserId);
        if (!ctype_digit($raw) || (int) $raw <= 0) {
            throw new RuntimeException("DITOLAK: Nilai --user-id ('{$raw}') tidak valid; harus berupa bilangan bulat positif ID pengguna.");
        }

        $user = DB::table('users')
            ->select('id', 'name', 'nama', 'username', 'role_id', 'is_active')
            ->where('id', (int) $raw)
            ->first();

        if (!$user) {
            throw new RuntimeException("DITOLAK: User ID {$raw} tidak ditemukan pada tabel users.");
        }

        return $user;
    }

    /**
     * Memuat lookup master kabupaten/kota, negara, dan pelabuhan untuk verifikasi deterministik.
     *
     * @return array{
     *     kabkota: array<string, int>,
     *     negara_kode: array<string, int>,
     *     negara_iso: array<string, int>,
     *     pelabuhans: Collection<int, object>
     * }
     */
    private function loadMasterLookupTables(): array
    {
        $kabRows = DB::table('master_kabkota')
            ->select('kabkota_id', 'kode_kabkota')
            ->get();

        if ($kabRows->isEmpty()) {
            throw new RuntimeException('Tabel master_kabkota kosong. Proses dibatalkan.');
        }

        $kabkotaMap = [];
        foreach ($kabRows->groupBy('kode_kabkota') as $kode => $group) {
            $code = trim((string) $kode);
            if ($code === '' || $group->count() !== 1) {
                throw new RuntimeException("Kode kabupaten/kota '{$code}' pada master_kabkota tidak unik atau kosong.");
            }
            $kabkotaMap[$code] = (int) $group->first()->kabkota_id;
        }

        return [
            'kabkota' => $kabkotaMap,
            'negara_kode' => DB::table('master_negara')->pluck('negara_id', 'kode_negara')->map(fn ($id) => (int) $id)->toArray(),
            'negara_iso' => DB::table('master_negara')->whereNotNull('nation')->pluck('negara_id', 'nation')->map(fn ($id) => (int) $id)->toArray(),
            'pelabuhans' => DB::table('master_pelabuhan')->select('pelabuhan_id', 'kode_pelabuhan', 'un_locode')->get(),
        ];
    }

    /**
     * Memvalidasi satu batch target secara read-only dan merekam fingerprint SHA-256 DBF untuk preflight.
     *
     * @param array{tahun:string, bulan:string, audit_rows:int} $expected
     * @param array{kabkota:array<string, int>, negara_kode:array<string, int>, negara_iso:array<string, int>, pelabuhans:Collection<int, object>} $masters
     * @return array<string, mixed>
     */
    private function inspectBatchPlan(
        int $batchId,
        array $expected,
        array $masters,
        ExportNeracaDbfParser $parser,
        bool $expectAuditCounts
    ): array {
        $periode = "{$expected['tahun']}-{$expected['bulan']}";
        $baseResult = [
            'batch_id' => $batchId,
            'tahun' => $expected['tahun'],
            'bulan' => $expected['bulan'],
            'periode' => $periode,
            'audit_rows' => $expected['audit_rows'],
            'total_dbf' => 0,
            'total_db' => 0,
            'to_update' => 0,
            'skipped' => 0,
            'unmapped' => 0,
            'valid' => false,
            'error' => null,
            'file_path' => null,
            'nama_file' => null,
            'file_sha256' => null,
        ];

        try {
            $prepared = $this->validateBatchBeforeExecution($batchId, $expected, $masters, $parser, $expectAuditCounts, false, null, null);
            $baseResult['total_dbf'] = $prepared['total_dbf'];
            $baseResult['total_db'] = $prepared['total_db'];
            $baseResult['to_update'] = $prepared['to_update'];
            $baseResult['skipped'] = $prepared['skipped'];
            $baseResult['unmapped'] = $prepared['unmapped'];
            $baseResult['file_path'] = $prepared['file_path'];
            $baseResult['nama_file'] = $prepared['nama_file'];
            $baseResult['file_sha256'] = $prepared['file_sha256'];
            $baseResult['valid'] = true;
        } catch (Throwable $e) {
            $baseResult['error'] = $e->getMessage();
        }

        return $baseResult;
    }

    /**
     * Mengeksekusi kelima batch target secara atomik dalam SATU transaksi database.
     * Jika salah satu batch gagal pada langkah validasi ulang atau pembaruan, seluruh 5 batch dan activity_logs di-rollback.
     *
     * @param array<int, array<string, mixed>> $plans
     * @return array<int, array{batch_id:int, periode:string, updated:int, skipped:int}>
     */
    private function executeAllBatches(
        array $plans,
        ExportNeracaDbfParser $parser,
        int $auditUserId,
        bool $expectAuditCounts
    ): array {
        return DB::transaction(function () use ($plans, $parser, $auditUserId, $expectAuditCounts) {
            $env = (string) app()->environment();
            $driver = DB::connection()->getDriverName();
            $dbName = DB::connection()->getDatabaseName();
            $this->enforceEnvironmentAndDatabaseGuard(true, $env, $driver, $dbName);

            if (DB::table('users')->where('id', $auditUserId)->doesntExist()) {
                throw new RuntimeException("User ID audit {$auditUserId} tidak ditemukan di tabel users.");
            }

            $masters = $this->loadMasterLookupTables();
            $now = now();
            $results = [];

            foreach ($plans as $plan) {
                $batchId = (int) $plan['batch_id'];
                if (!isset(self::TARGET_BATCHES[$batchId])) {
                    throw new RuntimeException("Batch #{$batchId} berada di luar daftar TARGET_BATCHES.");
                }
                $expected = self::TARGET_BATCHES[$batchId];

                $validated = $this->validateBatchBeforeExecution(
                    $batchId,
                    $expected,
                    $masters,
                    $parser,
                    $expectAuditCounts,
                    $driver === 'mysql',
                    (string) $plan['nama_file'],
                    (string) $plan['file_sha256']
                );

                $updated = 0;
                foreach ($validated['updates'] as $item) {
                    $affected = DB::table('neraca_transactions')
                        ->where('transaction_id', $item['transaction_id'])
                        ->where('batch_id', $batchId)
                        ->where('tipe_sumber', 'neraca')
                        ->where('jenis_transaksi', 'Ekspor')
                        ->where('tahun', $expected['tahun'])
                        ->whereIn('bulan', [$expected['bulan'], (string) ((int) $expected['bulan'])])
                        ->whereNull('kabkota_id')
                        ->update([
                            'kabkota_id' => $item['kabkota_id'],
                            'updated_at' => $now,
                        ]);

                    if ($affected !== 1) {
                        throw new RuntimeException("Update bersyarat gagal pada Batch #{$batchId}, transaction_id={$item['transaction_id']} (affected={$affected}).");
                    }

                    $updated++;
                }

                $remainingNull = DB::table('neraca_transactions')
                    ->where('batch_id', $batchId)
                    ->whereNull('kabkota_id')
                    ->count();
                if ($remainingNull !== 0) {
                    throw new RuntimeException("Masih tersisa {$remainingNull} baris dengan kabkota_id NULL setelah pembaruan batch #{$batchId}.");
                }

                if ($updated > 0) {
                    DB::table('activity_logs')->insert([
                        'user_id' => $auditUserId,
                        'aktivitas' => 'Backfill Kabkota Neraca',
                        'modul' => 'Data Maintenance',
                        'deskripsi' => "Eksekusi CLI backfill kabkota_id pada {$updated} transaksi Ekspor Neraca periode {$expected['bulan']}/{$expected['tahun']} (Batch #{$batchId}, dilewati: {$validated['skipped']}, arsip: {$validated['nama_file']}).",
                        'ip_address' => null,
                        'created_at' => $now,
                    ]);
                }

                $results[] = [
                    'batch_id' => $batchId,
                    'periode' => "{$expected['tahun']}-{$expected['bulan']}",
                    'updated' => $updated,
                    'skipped' => $validated['skipped'],
                ];
            }

            return $results;
        });
    }

    /**
     * Memvalidasi ulang seluruh metadata batch, fingerprint SHA-256 DBF, ukuran berkas, dan baris DBF vs DB.
     *
     * @param array{tahun:string, bulan:string, audit_rows:int} $expected
     * @param array{kabkota:array<string, int>, negara_kode:array<string, int>, negara_iso:array<string, int>, pelabuhans:Collection<int, object>} $masters
     * @return array{
     *     total_dbf:int,
     *     total_db:int,
     *     to_update:int,
     *     skipped:int,
     *     unmapped:int,
     *     file_path:string,
     *     nama_file:string,
     *     file_sha256:string,
     *     updates:array<int, array{transaction_id:int, kabkota_id:int}>
     * }
     */
    private function validateBatchBeforeExecution(
        int $batchId,
        array $expected,
        array $masters,
        ExportNeracaDbfParser $parser,
        bool $expectAuditCounts,
        bool $lockRows,
        ?string $expectedFilename,
        ?string $expectedSha256
    ): array {
        $periode = "{$expected['tahun']}-{$expected['bulan']}";

        $batchQuery = DataBatch::query()->where('batch_id', $batchId);
        if ($lockRows) {
            $batchQuery->lockForUpdate();
        }
        $batch = $batchQuery->first();
        if (!$batch) {
            throw new RuntimeException("Batch #{$batchId} tidak ditemukan di data_batches.");
        }

        $isTrashed = DB::table('trash')
            ->where('batch_id', $batchId)
            ->whereNull('restored_at')
            ->exists();
        if ($isTrashed) {
            throw new RuntimeException("Batch #{$batchId} sedang berada di trash.");
        }

        if (!in_array((string) $batch->status, ['PRIVATE', 'RILIS'], true)) {
            throw new RuntimeException("Status batch #{$batchId} tidak valid ('{$batch->status}').");
        }

        if ((string) $batch->tipe_sumber !== 'neraca') {
            throw new RuntimeException("Batch #{$batchId} bukan tipe_sumber 'neraca' ('{$batch->tipe_sumber}').");
        }

        if (strtolower((string) $batch->jenis_data) !== 'ekspor') {
            throw new RuntimeException("Batch #{$batchId} bukan transaksi Ekspor ('{$batch->jenis_data}').");
        }

        $batchTahun = sprintf('%04d', (int) $batch->periode_tahun);
        $batchBulan = sprintf('%02d', (int) $batch->periode_bulan);
        if ($batchTahun !== $expected['tahun'] || $batchBulan !== $expected['bulan']) {
            throw new RuntimeException("Periode batch #{$batchId} ({$batchTahun}-{$batchBulan}) tidak sesuai target ({$periode}).");
        }

        if ($expectedFilename !== null && (string) $batch->nama_file !== $expectedFilename) {
            throw new RuntimeException("Metadata nama_file batch #{$batchId} berubah setelah preflight ('{$batch->nama_file}' vs '{$expectedFilename}').");
        }

        $filePath = Storage::disk('local')->path("uploads/raw_neraca/{$batch->nama_file}");
        if (!is_file($filePath) || !is_readable($filePath) || filesize($filePath) === 0) {
            throw new RuntimeException("Berkas arsip DBF tidak ditemukan atau kosong: {$filePath}");
        }

        if ($batch->ukuran_file !== null && trim((string) $batch->ukuran_file) !== '' && is_numeric($batch->ukuran_file)) {
            $actualSizeMb = number_format(round(filesize($filePath) / (1024 * 1024), 2), 2, '.', '');
            $recordedSizeMb = number_format(round((float) $batch->ukuran_file, 2), 2, '.', '');
            if ($actualSizeMb !== $recordedSizeMb) {
                throw new RuntimeException(
                    "Ukuran berkas DBF ({$actualSizeMb} MB) tidak cocok dengan metadata batch #{$batchId} ({$recordedSizeMb} MB)."
                );
            }
        }

        $fileSha256 = hash_file('sha256', $filePath);
        if ($fileSha256 === false) {
            throw new RuntimeException("Gagal menghitung fingerprint SHA-256 berkas DBF batch #{$batchId}.");
        }

        if ($expectedSha256 !== null && !hash_equals($expectedSha256, $fileSha256)) {
            throw new RuntimeException(
                "Fingerprint SHA-256 berkas DBF batch #{$batchId} berubah sejak pemeriksaan preflight."
            );
        }

        $meta = $parser->inspect($filePath, (string) $batch->nama_file);
        if (($meta['modul'] ?? '') !== 'neraca' || ($meta['jenis_transaksi'] ?? '') !== 'ekspor') {
            throw new RuntimeException("Berkas DBF {$batch->nama_file} bukan modul Ekspor Neraca.");
        }

        $dbfTahun = sprintf('%04d', (int) ($meta['tahun'] ?? 0));
        $dbfBulan = sprintf('%02d', (int) ($meta['bulan'] ?? 0));
        if ($dbfTahun !== $expected['tahun'] || $dbfBulan !== $expected['bulan']) {
            throw new RuntimeException("Periode header DBF ({$dbfTahun}-{$dbfBulan}) tidak sesuai target ({$periode}).");
        }

        $dbfRows = array_values(iterator_to_array($parser->parseStream($filePath, null, 0, (string) $batch->nama_file)));
        $txQuery = DB::table('neraca_transactions')
            ->where('batch_id', $batchId)
            ->orderBy('transaction_id');
        if ($lockRows) {
            $txQuery->lockForUpdate();
        }
        $dbRows = $txQuery->get();

        $dbfCount = count($dbfRows);
        $dbCount = $dbRows->count();
        if ($dbfCount === 0 || $dbfCount !== $dbCount || $dbfCount !== (int) ($meta['total_baris'] ?? 0)) {
            throw new RuntimeException("Ketidaksesuaian jumlah record: DBF={$dbfCount}, Header={$meta['total_baris']}, DB={$dbCount}.");
        }

        $validation = $this->validateMatchedRows(
            $dbfRows,
            $dbRows,
            $expected['tahun'],
            $expected['bulan'],
            $masters
        );

        if ($validation['error'] !== null) {
            throw new RuntimeException($validation['error']);
        }

        $validatedRowCount = $validation['to_update'] + $validation['skipped'];
        if ($expectAuditCounts && $validatedRowCount !== $expected['audit_rows']) {
            throw new RuntimeException("Jumlah total baris valid ({$validatedRowCount}) tidak sesuai baseline audit ({$expected['audit_rows']}).");
        }

        return [
            'total_dbf' => $dbfCount,
            'total_db' => $dbCount,
            'to_update' => $validation['to_update'],
            'skipped' => $validation['skipped'],
            'unmapped' => $validation['unmapped'],
            'file_path' => $filePath,
            'nama_file' => (string) $batch->nama_file,
            'file_sha256' => $fileSha256,
            'updates' => $validation['updates'],
        ];
    }

    /**
     * Membandingkan seluruh baris DBF dan DB secara posisional (berdasarkan transaction_id ASC),
     * mencakup periode, jenis, HS, nilai/berat 6 desimal, negara, pelabuhan, PROVORIG, dan validasi konflik kabkota_id eksisting.
     *
     * @param array<int, array<string, mixed>> $dbfRows
     * @param Collection<int, object> $dbRows
     * @param array{kabkota:array<string, int>, negara_kode:array<string, int>, negara_iso:array<string, int>, pelabuhans:Collection<int, object>} $masters
     * @return array{to_update:int, skipped:int, unmapped:int, updates:array<int, array{transaction_id:int, kabkota_id:int}>, error:?string}
     */
    private function validateMatchedRows(
        array $dbfRows,
        Collection $dbRows,
        string $expectedTahun,
        string $expectedBulan,
        array $masters
    ): array {
        $masterKabkota = $masters['kabkota'];
        $toUpdate = 0;
        $skipped = 0;
        $unmapped = 0;
        $updates = [];
        $firstError = null;

        $dbfSumNilai = '0.000000';
        $dbfSumBerat = '0.000000';
        $dbSumNilai = '0.000000';
        $dbSumBerat = '0.000000';

        foreach ($dbfRows as $idx => $dbf) {
            $db = $dbRows[$idx];
            $lineNo = $idx + 1;

            $dbTahun = sprintf('%04d', (int) $db->tahun);
            $dbBulan = sprintf('%02d', (int) $db->bulan);
            if ((string) $db->tipe_sumber !== 'neraca'
                || strtolower((string) $db->jenis_transaksi) !== 'ekspor'
                || $dbTahun !== $expectedTahun
                || $dbBulan !== $expectedBulan) {
                $firstError ??= "Baris DB #{$lineNo} (transaction_id={$db->transaction_id}) memiliki scope tidak valid ({$db->tipe_sumber}/{$db->jenis_transaksi}/{$dbTahun}-{$dbBulan}).";
                continue;
            }

            $dbfRowTahun = sprintf('%04d', (int) ($dbf['tahun'] ?? 0));
            $dbfRowBulan = sprintf('%02d', (int) ($dbf['bulan'] ?? 0));
            if ($dbfRowTahun !== $expectedTahun || $dbfRowBulan !== $expectedBulan) {
                $firstError ??= "Baris DBF #{$lineNo} memiliki periode ({$dbfRowTahun}-{$dbfRowBulan}) tidak sesuai target ({$expectedTahun}-{$expectedBulan}).";
                continue;
            }

            $dbfHsCode = str_pad(trim((string) ($dbf['hs_code'] ?? '')), 8, '0', STR_PAD_LEFT);
            $dbfHsRaw = trim((string) ($dbf['hs_code_raw'] ?? ''));
            $dbHsRaw = trim((string) ($db->hs_code_raw ?? ''));
            if ($dbHsRaw === '' || ($dbHsRaw !== $dbfHsRaw && $dbHsRaw !== $dbfHsCode)) {
                $firstError ??= "Ketidaksesuaian HS pada baris #{$lineNo} (transaction_id={$db->transaction_id}): DBF='{$dbfHsRaw}/{$dbfHsCode}' vs DB='{$dbHsRaw}'.";
                continue;
            }

            if (($dbf['nilai_status'] ?? '') !== 'ok' || ($dbf['berat_status'] ?? '') !== 'ok') {
                $firstError ??= "Nilai atau berat DBF tidak valid pada baris #{$lineNo} (transaction_id={$db->transaction_id}).";
                continue;
            }

            $dbfNilai = bcadd((string) $dbf['nilai_usd'], '0', 6);
            $dbNilai = bcadd((string) $db->nilai, '0', 6);
            if (bccomp($dbfNilai, $dbNilai, 6) !== 0) {
                $firstError ??= "Ketidaksesuaian nilai FOB pada baris #{$lineNo} (transaction_id={$db->transaction_id}): DBF={$dbfNilai} vs DB={$dbNilai}.";
                continue;
            }

            $dbfBerat = bcadd((string) $dbf['berat_kg'], '0', 6);
            $dbBerat = bcadd((string) $db->berat, '0', 6);
            if (bccomp($dbfBerat, $dbBerat, 6) !== 0) {
                $firstError ??= "Ketidaksesuaian berat netto pada baris #{$lineNo} (transaction_id={$db->transaction_id}): DBF={$dbfBerat} vs DB={$dbBerat}.";
                continue;
            }

            $expectedNegaraId = $this->resolveNegaraId($dbf, $masters);
            if ($expectedNegaraId === null || $expectedNegaraId !== (int) $db->negara_id) {
                $firstError ??= "Ketidaksesuaian negara pada baris #{$lineNo} (transaction_id={$db->transaction_id}): DBF negara_id=" . ($expectedNegaraId ?? 'NULL') . " vs DB={$db->negara_id}.";
                continue;
            }

            $expectedPelabuhanId = $this->resolvePelabuhanId($dbf, $masters);
            $dbPelabuhanId = $db->pelabuhan_id !== null ? (int) $db->pelabuhan_id : null;
            if ($expectedPelabuhanId !== $dbPelabuhanId) {
                $firstError ??= "Ketidaksesuaian pelabuhan pada baris #{$lineNo} (transaction_id={$db->transaction_id}): DBF pelabuhan_id=" . ($expectedPelabuhanId ?? 'NULL') . " vs DB=" . ($dbPelabuhanId ?? 'NULL') . ".";
                continue;
            }

            $dbfSumNilai = bcadd($dbfSumNilai, $dbfNilai, 6);
            $dbfSumBerat = bcadd($dbfSumBerat, $dbfBerat, 6);
            $dbSumNilai = bcadd($dbSumNilai, $dbNilai, 6);
            $dbSumBerat = bcadd($dbSumBerat, $dbBerat, 6);

            $provOrig = trim((string) ($dbf['provorig'] ?? ($dbf['kabkota_code'] ?? '')));
            if ($provOrig === '1400') {
                $unmapped++;
                $firstError ??= "Baris #{$lineNo} (transaction_id={$db->transaction_id}): kode PROVORIG '1400' ditolak oleh proses backfill.";
                continue;
            }

            if ($provOrig === '' || !str_starts_with($provOrig, '14') || !isset($masterKabkota[$provOrig])) {
                $unmapped++;
                $firstError ??= "Baris #{$lineNo} (transaction_id={$db->transaction_id}): kode wilayah PROVORIG '{$provOrig}' tidak ditemukan pada master_kabkota.";
                continue;
            }

            $targetKabkotaId = $masterKabkota[$provOrig];
            if ($db->kabkota_id !== null) {
                if ((int) $db->kabkota_id !== $targetKabkotaId) {
                    $unmapped++;
                    $firstError ??= "Konflik kabkota_id pada baris #{$lineNo} (transaction_id={$db->transaction_id}): DB={$db->kabkota_id} tidak cocok dengan DBF PROVORIG '{$provOrig}' (kabkota_id={$targetKabkotaId}).";
                    continue;
                }

                $skipped++;
                continue;
            }

            $toUpdate++;
            $updates[] = [
                'transaction_id' => (int) $db->transaction_id,
                'kabkota_id' => $targetKabkotaId,
            ];
        }

        if ($firstError === null && (bccomp($dbfSumNilai, $dbSumNilai, 6) !== 0 || bccomp($dbfSumBerat, $dbSumBerat, 6) !== 0)) {
            $firstError = "Ketidaksesuaian total agregat nilai/berat batch: DBF=({$dbfSumNilai}, {$dbfSumBerat}) vs DB=({$dbSumNilai}, {$dbSumBerat}).";
        }

        return [
            'to_update' => $toUpdate,
            'skipped' => $skipped,
            'unmapped' => $unmapped,
            'updates' => $updates,
            'error' => $firstError,
        ];
    }

    /**
     * Mencocokkan negara DBF sesuai aturan BrsDataProcessingService.
     *
     * @param array<string, mixed> $dbf
     * @param array{negara_kode:array<string, int>, negara_iso:array<string, int>} $masters
     */
    private function resolveNegaraId(array $dbf, array $masters): ?int
    {
        $negKode = trim((string) ($dbf['negara_kode'] ?? ''));
        $negIso = strtoupper(trim((string) ($dbf['negara_iso'] ?? '')));

        if ($negKode !== '' && isset($masters['negara_kode'][$negKode])) {
            return $masters['negara_kode'][$negKode];
        }
        if ($negIso !== '' && isset($masters['negara_iso'][$negIso])) {
            return $masters['negara_iso'][$negIso];
        }

        return null;
    }

    /**
     * Mencocokkan pelabuhan DBF sesuai aturan BrsDataProcessingService (nullable untuk luar Riau pada Neraca).
     *
     * @param array<string, mixed> $dbf
     * @param array{pelabuhans:Collection<int, object>} $masters
     */
    private function resolvePelabuhanId(array $dbf, array $masters): ?int
    {
        $bpsCode = trim((string) ($dbf['pelabuhan_bps'] ?? ''));
        $locode = strtoupper(trim((string) ($dbf['pelabuhan_locode'] ?? '')));

        $matchedPorts = $masters['pelabuhans']->filter(function ($p) use ($bpsCode, $locode) {
            return ($bpsCode !== '' && $p->kode_pelabuhan === $bpsCode)
                || ($locode !== '' && strtoupper((string) $p->un_locode) === $locode)
                || ($bpsCode !== '' && strlen($bpsCode) === 5 && substr($bpsCode, 2) === $p->kode_pelabuhan);
        });

        if ($matchedPorts->count() === 1) {
            return (int) $matchedPorts->first()->pelabuhan_id;
        }

        return null;
    }

    /**
     * Menampilkan ringkasan simulasi atau pra-eksekusi untuk seluruh batch target.
     *
     * @param array<int, array<string, mixed>> $plans
     */
    private function renderSummaryTable(
        array $plans,
        int $totalDbf,
        int $totalDb,
        int $totalToUpdate,
        int $totalSkipped,
        int $totalUnmapped
    ): void {
        $rows = [];
        $auditTotal = 0;

        foreach ($plans as $plan) {
            $auditTotal += (int) $plan['audit_rows'];
            $rows[] = [
                '#' . $plan['batch_id'],
                $plan['periode'],
                $plan['total_dbf'],
                $plan['total_db'],
                $plan['to_update'],
                $plan['skipped'],
                $plan['unmapped'],
                $plan['audit_rows'],
                $plan['valid'] ? 'VALID' : 'GAGAL',
            ];
        }

        $rows[] = [
            'TOTAL',
            '2026-06..10',
            $totalDbf,
            $totalDb,
            $totalToUpdate,
            $totalSkipped,
            $totalUnmapped,
            $auditTotal,
            collect($plans)->every(fn ($p) => $p['valid']) ? 'VALID' : 'GAGAL',
        ];

        $this->table(
            ['Batch ID', 'Periode', 'Total DBF', 'Total DB', 'Akan Diperbarui', 'Dilewati', 'Tidak Terpetakan', 'Baseline Audit', 'Status'],
            $rows
        );
    }
}
