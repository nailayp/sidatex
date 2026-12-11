<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MasterWilayahRiau1400Seeder extends Seeder
{
    public function run(): void
    {
        if (!Schema::hasTable('master_wilayah_bps')) {
            return;
        }

        $now = now();
        $payload = [
            'nama_wilayah' => 'Provinsi Riau (Kab/Kota Tidak Dirinci)',
            'level' => 1,
            'kode_provinsi' => '14',
            'is_riau' => true,
            'updated_at' => $now,
        ];

        $exists = DB::table('master_wilayah_bps')->where('kode_wilayah', '1400')->exists();
        if ($exists) {
            DB::table('master_wilayah_bps')->where('kode_wilayah', '1400')->update($payload);
            return;
        }

        DB::table('master_wilayah_bps')->insert(array_merge([
            'kode_wilayah' => '1400',
            'created_at' => $now,
        ], $payload));
    }
}
