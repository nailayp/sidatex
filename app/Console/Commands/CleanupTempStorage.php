<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\TempStorageCleanupService;
use Illuminate\Console\Command;
use InvalidArgumentException;

class CleanupTempStorage extends Command
{
    protected $signature = 'sidatex:cleanup-temp-storage
        {--dry-run : Simulasi audit tanpa menghapus berkas (perilaku default)}
        {--delete : Flag eksplisit untuk mengeksekusi penghapusan berkas sementara}
        {--target=* : Target spesifik (tmp, temp_staging, temp_neraca_preview)}
        {--tmp-hours=24 : Batas umur minimum berkas di tmp (jam)}
        {--staging-hours=2 : Batas umur minimum berkas di temp_staging (jam)}
        {--neraca-hours=2 : Batas umur minimum berkas di temp_neraca_preview (jam)}';

    protected $description = 'Audit dry-run atau pembersihan terkontrol file temporer SIDATEX (tmp, temp_staging, temp_neraca_preview)';

    public function handle(TempStorageCleanupService $cleanupService): int
    {
        $hasDryRunFlag = (bool) $this->option('dry-run');
        $hasDeleteFlag = (bool) $this->option('delete');

        if ($hasDryRunFlag && $hasDeleteFlag) {
            $this->error('Opsi --dry-run dan --delete tidak boleh digabungkan. Pilih salah satu secara eksplisit.');
            return self::FAILURE;
        }

        // Default selalu dry-run; penghapusan hanya aktif jika --delete eksplisit diberikan.
        $effectiveDryRun = !$hasDeleteFlag;
        $requestedTargets = $this->option('target');
        $targets = is_array($requestedTargets) && $requestedTargets !== []
            ? $requestedTargets
            : array_keys(TempStorageCleanupService::ALLOWED_TARGETS);

        $ttlHours = [
            'tmp' => $this->parseHoursOption('tmp-hours'),
            'temp_staging' => $this->parseHoursOption('staging-hours'),
            'temp_neraca_preview' => $this->parseHoursOption('neraca-hours'),
        ];

        foreach ($ttlHours as $value) {
            if ($value === null) {
                return self::FAILURE;
            }
        }

        try {
            $summary = $cleanupService->cleanup([
                'targets' => $targets,
                'dry_run' => $effectiveDryRun,
                'confirm_delete' => $hasDeleteFlag,
                'ttl_hours' => $ttlHours,
            ]);
        } catch (InvalidArgumentException|\Throwable $e) {
            $this->error('Pembersihan dibatalkan: ' . $e->getMessage());
            return self::FAILURE;
        }

        $this->info('=== TEMP STORAGE CLEANUP SIDATEX ===');
        $this->line('Mode                : ' . ($summary['dry_run'] ? 'DRY-RUN (tidak ada berkas dihapus)' : 'DELETE (eksekusi aktif)'));
        $this->line('Referensi Sesi Aktif: ' . $summary['active_session_references_count']);
        $this->line('Sesi Tak Terbaca    : ' . $summary['unreadable_active_sessions']);
        $this->newLine();

        $rows = [];
        foreach ($summary['targets'] as $key => $target) {
            $rows[] = [
                $key,
                $target['exists'] ? 'Ada' : 'Belum Ada',
                $target['scanned'],
                $target['eligible'],
                $target['deleted'],
                $target['skipped'],
                $target['failed'],
                $target['bytes_eligible'],
            ];
        }

        $this->table(
            ['Target', 'Status Dir', 'Dipindai', 'Memenuhi Syarat', 'Dihapus', 'Dilewati', 'Gagal', 'Bytes Memenuhi Syarat'],
            $rows
        );

        $totals = $summary['totals'];
        $this->line(sprintf(
            'Total: scanned=%d, eligible=%d, deleted=%d, skipped=%d, failed=%d',
            $totals['scanned'],
            $totals['eligible'],
            $totals['deleted'],
            $totals['skipped'],
            $totals['failed']
        ));

        return $totals['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    private function parseHoursOption(string $optionName): ?float
    {
        $raw = (string) $this->option($optionName);
        if (!is_numeric($raw) || (float) $raw < 0) {
            $this->error("Nilai opsi --{$optionName} ('{$raw}') harus berupa angka >= 0.");
            return null;
        }

        return (float) $raw;
    }
}
