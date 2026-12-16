<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class ExportMasterSnapshot extends Command
{
    protected $signature = 'sidatex:export-master-snapshot
        {--output-dir= : Direktori tujuan ekspor JSON (default: database/seeders/data/snapshots)}';

    protected $description = 'Ekspor read-only seluruh tabel master referensi ke JSON bersih tanpa data transaksi, batch, atau pengguna';

    public function handle(): int
    {
        $targetDir = $this->option('output-dir') ?: database_path('seeders/data/snapshots');
        File::ensureDirectoryExists($targetDir);

        $provMap = DB::table('master_provinsi')->pluck('kode_provinsi', 'provinsi_id')->toArray();
        $kabMap = DB::table('master_kabkota')->pluck('kode_kabkota', 'kabkota_id')->toArray();

        $exports = [
            'master_provinsi.json' => DB::table('master_provinsi')
                ->select('kode_provinsi', 'nama_provinsi')
                ->orderBy('kode_provinsi')
                ->get()
                ->toArray(),
            'master_kabkota.json' => DB::table('master_kabkota')
                ->select('provinsi_id', 'kode_kabkota', 'nama_kabkota')
                ->orderBy('kode_kabkota')
                ->get()
                ->map(fn ($r) => [
                    'kode_provinsi' => $provMap[$r->provinsi_id] ?? substr((string) $r->kode_kabkota, 0, 2),
                    'kode_kabkota' => $r->kode_kabkota,
                    'nama_kabkota' => $r->nama_kabkota,
                ])
                ->toArray(),
            'master_pelabuhan.json' => DB::table('master_pelabuhan')
                ->orderBy('kode_pelabuhan')
                ->get()
                ->map(function ($r) use ($kabMap) {
                    $item = [
                        'kode_pelabuhan' => $r->kode_pelabuhan,
                        'nama_pelabuhan' => $r->nama_pelabuhan,
                        'kode_kabkota' => $kabMap[$r->kabkota_id] ?? ($r->kode_kab ?? null),
                    ];
                    if (property_exists($r, 'un_locode')) {
                        $item['un_locode'] = $r->un_locode;
                    }
                    if (property_exists($r, 'kode_kab')) {
                        $item['kode_kab'] = $r->kode_kab;
                    }

                    return $item;
                })
                ->toArray(),
            'master_wilayah_bps.json' => Schema::hasTable('master_wilayah_bps')
                ? DB::table('master_wilayah_bps')
                    ->select('kode_wilayah', 'nama_wilayah', 'level', 'kode_provinsi', 'is_riau')
                    ->orderBy('kode_wilayah')
                    ->get()
                    ->toArray()
                : [],
            'master_negara.json' => DB::table('master_negara')
                ->select('kode_negara', 'nama_negara', 'nation')
                ->orderBy('kode_negara')
                ->get()
                ->toArray(),
            'master_hs.json' => DB::table('master_hs')
                ->orderBy('hs_code')
                ->get()
                ->map(function ($r) {
                    $arr = (array) $r;
                    unset($arr['hs_id']);

                    return $arr;
                })
                ->toArray(),
        ];

        foreach ($exports as $filename => $data) {
            $path = rtrim($targetDir, '/\\') . DIRECTORY_SEPARATOR . $filename;
            File::put(
                $path,
                json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL
            );
            $this->line(sprintf('Diekspor %-28s : %d baris -> %s', $filename, count($data), $path));
        }

        $this->newLine();
        $this->info('Ekspor snapshot master selesai (mode read-only; transaksi, batch, dan pengguna tidak disertakan).');

        return self::SUCCESS;
    }
}
