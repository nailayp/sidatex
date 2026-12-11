<?php

use Database\Seeders\MasterWilayahRiau1400Seeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        (new MasterWilayahRiau1400Seeder())->run();
    }

    public function down(): void
    {
        if (Schema::hasTable('master_wilayah_bps')) {
            DB::table('master_wilayah_bps')->where('kode_wilayah', '1400')->delete();
        }
    }
};
