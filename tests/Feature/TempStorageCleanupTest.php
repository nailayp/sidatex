<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\TempStorageCleanupService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

class TempStorageCleanupTest extends TestCase
{
    use RefreshDatabase;

    private string $sandboxProjectRoot;
    private string $sandboxAppRoot;
    private TempStorageCleanupService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('sqlite', DB::connection()->getDriverName(), 'Pengujian wajib berjalan pada SQLite terisolasi.');

        $unique = 'sidatex_cleanup_test_' . uniqid('', true);
        $this->sandboxProjectRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . $unique;
        $this->sandboxAppRoot = $this->sandboxProjectRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'app';

        $dirs = [
            $this->sandboxAppRoot . DIRECTORY_SEPARATOR . 'tmp',
            $this->sandboxAppRoot . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'temp_staging',
            $this->sandboxAppRoot . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'temp_neraca_preview',
            $this->sandboxAppRoot . DIRECTORY_SEPARATOR . 'private' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'raw_distribusi',
            $this->sandboxAppRoot . DIRECTORY_SEPARATOR . 'exports',
            $this->sandboxProjectRoot . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups',
            $this->sandboxProjectRoot . DIRECTORY_SEPARATOR . 'referensi_bps',
        ];

        foreach ($dirs as $dir) {
            mkdir($dir, 0775, true);
        }

        $this->service = new TempStorageCleanupService($this->sandboxAppRoot, $this->sandboxProjectRoot);
    }

    protected function tearDown(): void
    {
        $this->removeDirectoryTree($this->sandboxProjectRoot);
        parent::tearDown();
    }

    public function test_dry_run_is_default_and_does_not_delete_expired_files(): void
    {
        $now = time();
        $expiredTmp = $this->createFile('tmp' . DIRECTORY_SEPARATOR . 'old_export.xlsx', 'excel-bytes', $now - (26 * 3600));
        $freshTmp = $this->createFile('tmp' . DIRECTORY_SEPARATOR . 'fresh_export.xlsx', 'fresh-bytes', $now - 300);

        $result = $this->service->cleanup([
            'targets' => ['tmp'],
            'now' => $now,
        ]);

        $this->assertTrue($result['dry_run']);
        $this->assertSame('DRY_RUN', $result['mode']);
        $this->assertSame(2, $result['totals']['scanned']);
        $this->assertSame(1, $result['totals']['eligible']);
        $this->assertSame(0, $result['totals']['deleted']);
        $this->assertSame(1, $result['totals']['skipped']);
        $this->assertFileExists($expiredTmp);
        $this->assertFileExists($freshTmp);
    }

    public function test_deletion_requires_explicit_confirm_flag_and_preserves_unexpired_and_protected_uploads(): void
    {
        $now = time();
        $expiredTmp = $this->createFile('tmp' . DIRECTORY_SEPARATOR . 'expired.xlsx', 'old', $now - (25 * 3600));
        $freshTmp = $this->createFile('tmp' . DIRECTORY_SEPARATOR . 'fresh.xlsx', 'new', $now - (2 * 3600));
        $protectedUpload = $this->createFile('private' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'raw_distribusi' . DIRECTORY_SEPARATOR . 'real_batch.dbf', 'raw-dbf', $now - (100 * 3600));
        $legacyExport = $this->createFile('exports' . DIRECTORY_SEPARATOR . 'legacy.pptx', 'ppt', $now - (100 * 3600));

        // dry_run=false tanpa confirm_delete=true tetap harus menolak penghapusan
        $stillDryRun = $this->service->cleanup([
            'targets' => ['tmp'],
            'dry_run' => false,
            'now' => $now,
        ]);
        $this->assertTrue($stillDryRun['dry_run']);
        $this->assertSame(0, $stillDryRun['totals']['deleted']);
        $this->assertFileExists($expiredTmp);

        // Baru menghapus jika dry_run=false DAN confirm_delete=true
        $deleted = $this->service->cleanup([
            'targets' => ['tmp'],
            'dry_run' => false,
            'confirm_delete' => true,
            'now' => $now,
            'record_activity_log' => false,
        ]);

        $this->assertFalse($deleted['dry_run']);
        $this->assertSame('DELETE', $deleted['mode']);
        $this->assertSame(1, $deleted['totals']['deleted']);
        $this->assertSame(1, $deleted['totals']['skipped']);
        $this->assertFileDoesNotExist($expiredTmp);
        $this->assertFileExists($freshTmp);
        $this->assertFileExists($protectedUpload);
        $this->assertFileExists($legacyExport);
    }

    public function test_active_session_references_protect_staging_and_neraca_preview_files(): void
    {
        $now = time();
        config(['session.driver' => 'database', 'session.lifetime' => 120]);

        $activeStaging = $this->createFile('private' . DIRECTORY_SEPARATOR . 'temp_staging' . DIRECTORY_SEPARATOR . 'preview_active.dbf', 'active-dbf', $now - (5 * 3600));
        $orphanStaging = $this->createFile('private' . DIRECTORY_SEPARATOR . 'temp_staging' . DIRECTORY_SEPARATOR . 'preview_orphan.dbf', 'orphan-dbf', $now - (5 * 3600));
        $activeNeraca = $this->createFile('private' . DIRECTORY_SEPARATOR . 'temp_neraca_preview' . DIRECTORY_SEPARATOR . 'preview_active_neraca.xlsx', 'active-xlsx', $now - (5 * 3600));
        $orphanNeraca = $this->createFile('private' . DIRECTORY_SEPARATOR . 'temp_neraca_preview' . DIRECTORY_SEPARATOR . 'preview_orphan_neraca.xlsx', 'orphan-xlsx', $now - (5 * 3600));

        $payload = base64_encode(serialize([
            'upload_preview_tokens' => [
                'tok-1' => ['relative_path' => 'temp_staging/preview_active.dbf'],
            ],
            'neraca_preview_file' => $activeNeraca,
        ]));

        DB::table('sessions')->insert([
            'id' => 'sess_active_preview_1',
            'user_id' => 1,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => $payload,
            'last_activity' => $now - 60,
        ]);

        $result = $this->service->cleanup([
            'targets' => ['temp_staging', 'temp_neraca_preview'],
            'dry_run' => false,
            'confirm_delete' => true,
            'now' => $now,
            'record_activity_log' => false,
        ]);

        $this->assertSame(2, $result['totals']['deleted']);
        $this->assertSame(2, $result['totals']['skipped']);
        $this->assertSame(1, $result['targets']['temp_staging']['skip_reasons']['active_session_reference'] ?? 0);
        $this->assertSame(1, $result['targets']['temp_neraca_preview']['skip_reasons']['active_session_reference'] ?? 0);
        $this->assertFileExists($activeStaging);
        $this->assertFileExists($activeNeraca);
        $this->assertFileDoesNotExist($orphanStaging);
        $this->assertFileDoesNotExist($orphanNeraca);
    }

    public function test_unreadable_active_session_payload_fails_closed_for_preview_directories(): void
    {
        $now = time();
        config(['session.driver' => 'database', 'session.lifetime' => 120]);

        $oldStaging = $this->createFile('private' . DIRECTORY_SEPARATOR . 'temp_staging' . DIRECTORY_SEPARATOR . 'preview_old.dbf', 'dbf', $now - (10 * 3600));
        $oldNeraca = $this->createFile('private' . DIRECTORY_SEPARATOR . 'temp_neraca_preview' . DIRECTORY_SEPARATOR . 'preview_old.xlsx', 'xlsx', $now - (10 * 3600));

        // Payload aktif namun tidak dapat didekode (simulasi enkripsi/kunci berbeda)
        DB::table('sessions')->insert([
            'id' => 'sess_unreadable_1',
            'user_id' => 1,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => base64_encode(Crypt::encryptString('not-a-serialized-array')),
            'last_activity' => $now - 120,
        ]);

        $result = $this->service->cleanup([
            'targets' => ['temp_staging', 'temp_neraca_preview'],
            'dry_run' => false,
            'confirm_delete' => true,
            'now' => $now,
            'record_activity_log' => false,
        ]);

        $this->assertSame(0, $result['totals']['deleted']);
        $this->assertSame(1, $result['targets']['temp_staging']['skip_reasons']['active_session_unverified'] ?? 0);
        $this->assertSame(1, $result['targets']['temp_neraca_preview']['skip_reasons']['active_session_unverified'] ?? 0);
        $this->assertFileExists($oldStaging);
        $this->assertFileExists($oldNeraca);
    }

    public function test_locked_file_is_skipped_without_blocking_other_files(): void
    {
        $now = time();
        $lockedFile = $this->createFile('tmp' . DIRECTORY_SEPARATOR . 'locked.xlsx', 'locked-content', $now - (30 * 3600));
        $unlockedFile = $this->createFile('tmp' . DIRECTORY_SEPARATOR . 'unlocked.xlsx', 'unlocked-content', $now - (30 * 3600));

        $handle = fopen($lockedFile, 'r+b');
        $this->assertIsResource($handle);
        $this->assertTrue(flock($handle, LOCK_EX | LOCK_NB));

        try {
            $result = $this->service->cleanup([
                'targets' => ['tmp'],
                'dry_run' => false,
                'confirm_delete' => true,
                'now' => $now,
                'record_activity_log' => false,
            ]);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }

        $this->assertSame(1, $result['totals']['deleted']);
        $this->assertSame(1, $result['totals']['skipped']);
        $this->assertSame(1, $result['targets']['tmp']['skip_reasons']['file_locked'] ?? 0);
        $this->assertFileExists($lockedFile);
        $this->assertFileDoesNotExist($unlockedFile);
    }

    public function test_symlinks_unknown_extensions_and_deletion_failures_are_handled_safely(): void
    {
        $now = time();
        $symlinkCandidate = $this->createFile('tmp' . DIRECTORY_SEPARATOR . 'alias.xlsx', 'sym', $now - (48 * 3600));
        $unknownExtFile = $this->createFile('tmp' . DIRECTORY_SEPARATOR . 'notes.txt', 'txt', $now - (48 * 3600));
        $failFile = $this->createFile('tmp' . DIRECTORY_SEPARATOR . 'cannot_delete.xlsx', 'fail', $now - (48 * 3600));
        $okFile = $this->createFile('tmp' . DIRECTORY_SEPARATOR . 'clean_me.xlsx', 'ok', $now - (48 * 3600));

        $result = $this->service->cleanup([
            'targets' => ['tmp'],
            'dry_run' => false,
            'confirm_delete' => true,
            'now' => $now,
            'record_activity_log' => false,
            'is_link_checker' => static fn (string $path): bool => str_ends_with($path, 'alias.xlsx'),
            'deleter' => static function (string $path): bool {
                if (str_ends_with($path, 'cannot_delete.xlsx')) {
                    throw new RuntimeException('Simulasi kegagalan I/O per file.');
                }
                return @unlink($path);
            },
        ]);

        $this->assertSame(4, $result['totals']['scanned']);
        $this->assertSame(1, $result['totals']['deleted']);
        $this->assertSame(2, $result['totals']['skipped']);
        $this->assertSame(1, $result['totals']['failed']);
        $this->assertSame(1, $result['targets']['tmp']['skip_reasons']['symlink'] ?? 0);
        $this->assertSame(1, $result['targets']['tmp']['skip_reasons']['unknown_extension'] ?? 0);

        $this->assertFileExists($symlinkCandidate);
        $this->assertFileExists($unknownExtFile);
        $this->assertFileExists($failFile);
        $this->assertFileDoesNotExist($okFile);
    }

    public function test_paths_outside_allowlist_and_protected_directories_are_rejected(): void
    {
        $forbiddenTargets = [
            'private/uploads',
            'uploads',
            'exports',
            'backups',
            'referensi_bps',
            '../backups',
            'C:/Windows/Temp',
        ];

        foreach ($forbiddenTargets as $target) {
            try {
                $this->service->cleanup(['targets' => [$target]]);
                $this->fail("Target terlarang '{$target}' seharusnya ditolak.");
            } catch (InvalidArgumentException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }

    public function test_artisan_command_defaults_to_dry_run_and_requires_explicit_delete_flag(): void
    {
        $now = time();
        $expired = $this->createFile('tmp' . DIRECTORY_SEPARATOR . 'cmd_old.xlsx', 'cmd', $now - (30 * 3600));

        // Bind instance terisolasi agar command Artisan tidak menyentuh storage/app operasional
        $this->app->instance(TempStorageCleanupService::class, $this->service);

        // Default tanpa flag = DRY-RUN
        $this->artisan('sidatex:cleanup-temp-storage', ['--target' => ['tmp']])
            ->expectsOutputToContain('DRY-RUN (tidak ada berkas dihapus)')
            ->assertExitCode(0);
        $this->assertFileExists($expired);

        // Gabungan --dry-run dan --delete ditolak
        $this->artisan('sidatex:cleanup-temp-storage', ['--dry-run' => true, '--delete' => true])
            ->assertExitCode(1);
        $this->assertFileExists($expired);

        // Target di luar allowlist ditolak
        $this->artisan('sidatex:cleanup-temp-storage', ['--target' => ['private/uploads']])
            ->assertExitCode(1);
        $this->assertFileExists($expired);

        // Eksekusi penghapusan eksplisit dengan --delete
        $this->artisan('sidatex:cleanup-temp-storage', [
            '--target' => ['tmp'],
            '--delete' => true,
        ])
            ->expectsOutputToContain('DELETE (eksekusi aktif)')
            ->assertExitCode(0);

        $this->assertFileDoesNotExist($expired);
    }

    public function test_json_session_payload_protects_upload_preview_tokens_and_neraca_preview_file(): void
    {
        $now = time();
        config(['session.driver' => 'database', 'session.lifetime' => 120, 'session.encrypt' => false]);

        $activeStaging = $this->createFile('private' . DIRECTORY_SEPARATOR . 'temp_staging' . DIRECTORY_SEPARATOR . 'preview_json_active.dbf', 'active-dbf', $now - (5 * 3600));
        $orphanStaging = $this->createFile('private' . DIRECTORY_SEPARATOR . 'temp_staging' . DIRECTORY_SEPARATOR . 'preview_json_orphan.dbf', 'orphan-dbf', $now - (5 * 3600));
        $activeNeraca = $this->createFile('private' . DIRECTORY_SEPARATOR . 'temp_neraca_preview' . DIRECTORY_SEPARATOR . 'preview_json_active.xlsx', 'active-xlsx', $now - (5 * 3600));
        $orphanNeraca = $this->createFile('private' . DIRECTORY_SEPARATOR . 'temp_neraca_preview' . DIRECTORY_SEPARATOR . 'preview_json_orphan.xlsx', 'orphan-xlsx', $now - (5 * 3600));

        // Format aktual Laravel 13 JSON session (base64(json_encode($attributes)))
        $jsonPayload = base64_encode(json_encode([
            '_token' => 'csrf-token-sample',
            'upload_preview_tokens' => [
                'tok-json-1' => ['relative_path' => 'temp_staging/preview_json_active.dbf'],
            ],
            'neraca_preview_file' => $activeNeraca,
        ], JSON_THROW_ON_ERROR));

        DB::table('sessions')->insert([
            'id' => 'sess_json_preview_1',
            'user_id' => 1,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => $jsonPayload,
            'last_activity' => $now - 60,
        ]);

        $result = $this->service->cleanup([
            'targets' => ['temp_staging', 'temp_neraca_preview'],
            'dry_run' => false,
            'confirm_delete' => true,
            'now' => $now,
            'record_activity_log' => false,
        ]);

        $this->assertSame(0, $result['unreadable_active_sessions']);
        $this->assertSame(2, $result['active_session_references_count']);
        $this->assertSame(2, $result['totals']['deleted']);
        $this->assertSame(2, $result['totals']['skipped']);
        $this->assertSame(1, $result['targets']['temp_staging']['skip_reasons']['active_session_reference'] ?? 0);
        $this->assertSame(1, $result['targets']['temp_neraca_preview']['skip_reasons']['active_session_reference'] ?? 0);
        $this->assertFileExists($activeStaging);
        $this->assertFileExists($activeNeraca);
        $this->assertFileDoesNotExist($orphanStaging);
        $this->assertFileDoesNotExist($orphanNeraca);
    }

    public function test_json_session_without_preview_tokens_decodes_cleanly_and_allows_orphan_cleanup(): void
    {
        $now = time();
        config(['session.driver' => 'database', 'session.lifetime' => 120, 'session.encrypt' => false]);

        $orphanStaging = $this->createFile('private' . DIRECTORY_SEPARATOR . 'temp_staging' . DIRECTORY_SEPARATOR . 'preview_orphan_only.dbf', 'orphan', $now - (5 * 3600));
        $orphanNeraca = $this->createFile('private' . DIRECTORY_SEPARATOR . 'temp_neraca_preview' . DIRECTORY_SEPARATOR . 'preview_orphan_only.xlsx', 'orphan', $now - (5 * 3600));

        $jsonWithoutPreview = base64_encode(json_encode([
            '_token' => 'csrf-only',
            'url' => ['intended' => 'http://localhost/dashboard'],
            '_flash' => ['old' => [], 'new' => []],
        ], JSON_THROW_ON_ERROR));

        DB::table('sessions')->insert([
            'id' => 'sess_json_clean_1',
            'user_id' => 1,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => $jsonWithoutPreview,
            'last_activity' => $now - 60,
        ]);

        $result = $this->service->cleanup([
            'targets' => ['temp_staging', 'temp_neraca_preview'],
            'dry_run' => false,
            'confirm_delete' => true,
            'now' => $now,
            'record_activity_log' => false,
        ]);

        $this->assertSame(0, $result['unreadable_active_sessions']);
        $this->assertSame(0, $result['active_session_references_count']);
        $this->assertSame(2, $result['totals']['deleted']);
        $this->assertFileDoesNotExist($orphanStaging);
        $this->assertFileDoesNotExist($orphanNeraca);
    }

    public function test_malformed_or_non_associative_json_session_fails_closed(): void
    {
        $now = time();
        config(['session.driver' => 'database', 'session.lifetime' => 120, 'session.encrypt' => false]);

        $stagingFile = $this->createFile('private' . DIRECTORY_SEPARATOR . 'temp_staging' . DIRECTORY_SEPARATOR . 'preview_guard_1.dbf', 'dbf', $now - (6 * 3600));
        $neracaFile = $this->createFile('private' . DIRECTORY_SEPARATOR . 'temp_neraca_preview' . DIRECTORY_SEPARATOR . 'preview_guard_1.xlsx', 'xlsx', $now - (6 * 3600));

        DB::table('sessions')->insert([
            [
                'id' => 'sess_broken_json',
                'user_id' => 1,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'PHPUnit',
                'payload' => base64_encode('{"_token": "broken'),
                'last_activity' => $now - 30,
            ],
            [
                'id' => 'sess_list_json',
                'user_id' => 1,
                'ip_address' => '127.0.0.1',
                'user_agent' => 'PHPUnit',
                'payload' => base64_encode('["unexpected-list"]'),
                'last_activity' => $now - 30,
            ],
        ]);

        $result = $this->service->cleanup([
            'targets' => ['temp_staging', 'temp_neraca_preview'],
            'dry_run' => false,
            'confirm_delete' => true,
            'now' => $now,
            'record_activity_log' => false,
        ]);

        $this->assertSame(2, $result['unreadable_active_sessions']);
        $this->assertSame(0, $result['totals']['deleted']);
        $this->assertSame(1, $result['targets']['temp_staging']['skip_reasons']['active_session_unverified'] ?? 0);
        $this->assertSame(1, $result['targets']['temp_neraca_preview']['skip_reasons']['active_session_unverified'] ?? 0);
        $this->assertFileExists($stagingFile);
        $this->assertFileExists($neracaFile);
    }

    public function test_encrypted_laravel_session_payload_is_decoded_and_invalid_ciphertext_fails_closed(): void
    {
        $now = time();
        config(['session.driver' => 'database', 'session.lifetime' => 120, 'session.encrypt' => true]);

        $protectedStaging = $this->createFile('private' . DIRECTORY_SEPARATOR . 'temp_staging' . DIRECTORY_SEPARATOR . 'preview_enc_active.dbf', 'active', $now - (5 * 3600));
        $orphanStaging = $this->createFile('private' . DIRECTORY_SEPARATOR . 'temp_staging' . DIRECTORY_SEPARATOR . 'preview_enc_orphan.dbf', 'orphan', $now - (5 * 3600));

        // EncryptedStore menggunakan Crypt::encrypt($jsonPayload) lalu base64 di DatabaseSessionHandler
        $encryptedPayload = base64_encode(Crypt::encrypt(json_encode([
            '_token' => 'enc-token',
            'upload_preview_tokens' => [
                'tok-enc' => ['relative_path' => 'temp_staging/preview_enc_active.dbf'],
            ],
        ], JSON_THROW_ON_ERROR)));

        DB::table('sessions')->insert([
            'id' => 'sess_encrypted_valid',
            'user_id' => 1,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => $encryptedPayload,
            'last_activity' => $now - 60,
        ]);

        $validResult = $this->service->cleanup([
            'targets' => ['temp_staging'],
            'dry_run' => false,
            'confirm_delete' => true,
            'now' => $now,
            'record_activity_log' => false,
        ]);

        $this->assertSame(0, $validResult['unreadable_active_sessions']);
        $this->assertSame(1, $validResult['totals']['deleted']);
        $this->assertSame(1, $validResult['totals']['skipped']);
        $this->assertFileExists($protectedStaging);
        $this->assertFileDoesNotExist($orphanStaging);

        // Tambahkan payload ciphertext rusak -> harus fail-closed dan tidak menghapus file aktif maupun baru
        $anotherOrphan = $this->createFile('private' . DIRECTORY_SEPARATOR . 'temp_staging' . DIRECTORY_SEPARATOR . 'preview_enc_orphan2.dbf', 'orphan2', $now - (5 * 3600));
        DB::table('sessions')->insert([
            'id' => 'sess_encrypted_tampered',
            'user_id' => 1,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => base64_encode('eyJpdiI6ImJhZCIsInZhbHVlIjoiYmFkIiwibWFjIjoiYmFkIn0='),
            'last_activity' => $now - 30,
        ]);

        $tamperedResult = $this->service->cleanup([
            'targets' => ['temp_staging'],
            'dry_run' => false,
            'confirm_delete' => true,
            'now' => $now,
            'record_activity_log' => false,
        ]);

        $this->assertSame(1, $tamperedResult['unreadable_active_sessions']);
        $this->assertSame(0, $tamperedResult['totals']['deleted']);
        $this->assertFileExists($protectedStaging);
        $this->assertFileExists($anotherOrphan);
    }

    public function test_expired_session_does_not_permanently_protect_orphaned_preview_files(): void
    {
        $now = time();
        config(['session.driver' => 'database', 'session.lifetime' => 120, 'session.encrypt' => false]);

        $expiredSessionStaging = $this->createFile('private' . DIRECTORY_SEPARATOR . 'temp_staging' . DIRECTORY_SEPARATOR . 'preview_expired_sess.dbf', 'dbf', $now - (4 * 3600));
        $expiredSessionNeraca = $this->createFile('private' . DIRECTORY_SEPARATOR . 'temp_neraca_preview' . DIRECTORY_SEPARATOR . 'preview_expired_sess.xlsx', 'xlsx', $now - (4 * 3600));

        // Sesi sudah melewati lifetime (last_activity > 120 menit lalu)
        DB::table('sessions')->insert([
            'id' => 'sess_expired_old',
            'user_id' => 1,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
            'payload' => base64_encode(json_encode([
                'upload_preview_tokens' => [
                    'tok-old' => ['relative_path' => 'temp_staging/preview_expired_sess.dbf'],
                ],
                'neraca_preview_file' => $expiredSessionNeraca,
            ], JSON_THROW_ON_ERROR)),
            'last_activity' => $now - (3 * 3600),
        ]);

        $result = $this->service->cleanup([
            'targets' => ['temp_staging', 'temp_neraca_preview'],
            'dry_run' => false,
            'confirm_delete' => true,
            'now' => $now,
            'record_activity_log' => false,
        ]);

        $this->assertSame(0, $result['unreadable_active_sessions']);
        $this->assertSame(0, $result['active_session_references_count']);
        $this->assertSame(2, $result['totals']['deleted']);
        $this->assertFileDoesNotExist($expiredSessionStaging);
        $this->assertFileDoesNotExist($expiredSessionNeraca);
    }

    private function createFile(string $relativeToApp, string $contents, int $mtime): string
    {
        $fullPath = $this->sandboxAppRoot . DIRECTORY_SEPARATOR . $relativeToApp;
        $dir = dirname($fullPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($fullPath, $contents);
        touch($fullPath, $mtime);

        return $fullPath;
    }

    private function removeDirectoryTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $items = scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_link($path) || is_file($path)) {
                @unlink($path);
            } elseif (is_dir($path)) {
                $this->removeDirectoryTree($path);
            }
        }
        @rmdir($dir);
    }
}
