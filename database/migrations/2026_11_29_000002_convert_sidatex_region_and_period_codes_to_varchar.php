<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Konversi kolom kode provinsi/kabkota dan kode bulan/tahun menjadi VARCHAR
     * dengan menjaga angka nol di depan (leading zero) tanpa kehilangan data.
     */
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();

        // 1. Master Provinsi: kode_provinsi -> VARCHAR(2)
        if (Schema::hasTable('master_provinsi')) {
            if ($driver === 'sqlite') {
                DB::statement("UPDATE master_provinsi SET kode_provinsi = printf('%02d', CAST(TRIM(kode_provinsi) AS INTEGER)) WHERE kode_provinsi IS NOT NULL AND TRIM(kode_provinsi) GLOB '[0-9]'");
            } else {
                DB::statement("UPDATE master_provinsi SET kode_provinsi = LPAD(TRIM(kode_provinsi), 2, '0') WHERE kode_provinsi IS NOT NULL AND TRIM(kode_provinsi) REGEXP '^[0-9]$'");
            }

            $oversizedProv = DB::table('master_provinsi')
                ->whereRaw('LENGTH(TRIM(kode_provinsi)) > 2')
                ->count();
            if ($oversizedProv > 0) {
                throw new RuntimeException("Terdapat {$oversizedProv} baris master_provinsi.kode_provinsi dengan panjang > 2 karakter.");
            }

            Schema::table('master_provinsi', function (Blueprint $table) {
                $table->string('kode_provinsi', 2)->change();
            });
        }

        // 2. Master Kabupaten/Kota: kode_kabkota -> VARCHAR(4)
        if (Schema::hasTable('master_kabkota')) {
            if ($driver === 'sqlite') {
                DB::statement("UPDATE master_kabkota SET kode_kabkota = printf('%04d', CAST(TRIM(kode_kabkota) AS INTEGER)) WHERE kode_kabkota IS NOT NULL AND LENGTH(TRIM(kode_kabkota)) < 4 AND TRIM(kode_kabkota) GLOB '[0-9]*'");
            } else {
                DB::statement("UPDATE master_kabkota SET kode_kabkota = LPAD(TRIM(kode_kabkota), 4, '0') WHERE kode_kabkota IS NOT NULL AND CHAR_LENGTH(TRIM(kode_kabkota)) < 4 AND TRIM(kode_kabkota) REGEXP '^[0-9]+$'");
            }

            $oversizedKab = DB::table('master_kabkota')
                ->whereRaw('LENGTH(TRIM(kode_kabkota)) > 4')
                ->count();
            if ($oversizedKab > 0) {
                throw new RuntimeException("Terdapat {$oversizedKab} baris master_kabkota.kode_kabkota dengan panjang > 4 karakter.");
            }

            Schema::table('master_kabkota', function (Blueprint $table) {
                $table->string('kode_kabkota', 4)->change();
            });
        }

        // 3. Kolom periode_bulan VARCHAR(2) & periode_tahun VARCHAR(4) pada data_batches
        if (Schema::hasTable('data_batches')) {
            Schema::table('data_batches', function (Blueprint $table) {
                $table->string('periode_bulan', 2)->nullable()->change();
                $table->string('periode_tahun', 4)->nullable()->change();
            });

            $this->normalizePeriodColumns('data_batches', 'periode_bulan', 'periode_tahun', $driver);
        }

        // 4. Kolom bulan VARCHAR(2) & tahun VARCHAR(4) pada tabel transaksi & data mart
        $periodTables = [
            'transactions',
            'distribusi_transactions',
            'neraca_transactions',
            'monthly_trade_summaries',
            'monthly_origin_trade_summaries',
            'brs_indicator_summaries',
        ];

        foreach ($periodTables as $tableName) {
            if (!Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) {
                $table->string('bulan', 2)->change();
                $table->string('tahun', 4)->change();
            });

            $this->normalizePeriodColumns($tableName, 'bulan', 'tahun', $driver);
        }
    }

    /**
     * Mengembalikan tipe kolom kode wilayah dan periode ke definisi sebelumnya.
     */
    public function down(): void
    {
        if (Schema::hasTable('master_provinsi')) {
            Schema::table('master_provinsi', function (Blueprint $table) {
                $table->string('kode_provinsi', 20)->change();
            });
        }

        if (Schema::hasTable('master_kabkota')) {
            Schema::table('master_kabkota', function (Blueprint $table) {
                $table->string('kode_kabkota', 20)->change();
            });
        }

        if (Schema::hasTable('data_batches')) {
            Schema::table('data_batches', function (Blueprint $table) {
                $table->unsignedTinyInteger('periode_bulan')->nullable()->change();
                $table->year('periode_tahun')->nullable()->change();
            });
        }

        foreach (['transactions', 'distribusi_transactions', 'neraca_transactions', 'monthly_trade_summaries', 'brs_indicator_summaries'] as $tableName) {
            if (Schema::hasTable($tableName)) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->unsignedTinyInteger('bulan')->change();
                    $table->unsignedSmallInteger('tahun')->change();
                });
            }
        }

        if (Schema::hasTable('monthly_origin_trade_summaries')) {
            Schema::table('monthly_origin_trade_summaries', function (Blueprint $table) {
                $table->unsignedTinyInteger('bulan')->change();
                $table->year('tahun')->change();
            });
        }
    }

    private function normalizePeriodColumns(string $table, string $bulanCol, string $tahunCol, string $driver): void
    {
        if ($driver === 'sqlite') {
            DB::statement(
                "UPDATE \"{$table}\" SET \"{$bulanCol}\" = printf('%02d', CAST(\"{$bulanCol}\" AS INTEGER)) " .
                "WHERE \"{$bulanCol}\" IS NOT NULL AND TRIM(\"{$bulanCol}\") != ''"
            );
            DB::statement(
                "UPDATE \"{$table}\" SET \"{$tahunCol}\" = printf('%04d', CAST(\"{$tahunCol}\" AS INTEGER)) " .
                "WHERE \"{$tahunCol}\" IS NOT NULL AND TRIM(\"{$tahunCol}\") != ''"
            );
            return;
        }

        DB::statement(
            "UPDATE `{$table}` SET `{$bulanCol}` = LPAD(TRIM(`{$bulanCol}`), 2, '0') " .
            "WHERE `{$bulanCol}` IS NOT NULL AND TRIM(`{$bulanCol}`) != ''"
        );
        DB::statement(
            "UPDATE `{$table}` SET `{$tahunCol}` = LPAD(TRIM(`{$tahunCol}`), 4, '0') " .
            "WHERE `{$tahunCol}` IS NOT NULL AND TRIM(`{$tahunCol}`) != ''"
        );
    }
};
