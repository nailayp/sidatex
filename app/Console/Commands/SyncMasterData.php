<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\MasterDataSyncService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncMasterData extends Command
{
    protected $signature = 'sidatex:sync-master-data';

    protected $description = 'Sinkronisasi idempoten seluruh tabel master referensi SIDATEX tanpa menghapus data transaksi maupun batch';

    public function handle(MasterDataSyncService $syncService): int
    {
        $driver = DB::connection()->getDriverName();
        $dbName = (string) DB::connection()->getDatabaseName();

        $this->info('=== SINKRONISASI MASTER DATA REFERENSI SIDATEX ===');
        $this->line("Koneksi DB : {$driver} / {$dbName}");
        $this->newLine();

        $report = $syncService->syncAll();

        $rows = [];
        foreach ($report['tables'] as $table => $info) {
            $rows[] = [
                $table,
                $info['before'],
                $info['after'],
                $info['processed'],
                strtoupper($info['status']),
                $info['source'],
            ];
        }

        $this->table(
            ['Tabel Master', 'Sebelum', 'Sesudah', 'Diproses', 'Status', 'Sumber Data'],
            $rows
        );

        if (!empty($report['missing_sources'])) {
            $this->newLine();
            $this->warn('Sumber referensi berikut belum tersedia penuh di repository / database lokal (tidak ada data palsu yang disisipkan):');
            foreach ($report['missing_sources'] as $table => $reason) {
                $this->line(" - [{$table}] {$reason}");
            }
        }

        $this->newLine();
        $this->info('Sinkronisasi master data selesai tanpa mengubah data transaksi, batch, maupun log aktivitas.');

        return self::SUCCESS;
    }
}
