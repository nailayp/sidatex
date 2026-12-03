<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Standarisasi tipe kolom database SIDATEX:
     * 1. Mengubah seluruh kolom ENUM menjadi VARCHAR standar (validasi nilai di lapisan Laravel).
     * 2. Menghapus status 'DRAFT' dan 'NON-RILIS' pada data_batches (hanya PRIVATE dan RILIS).
     * 3. Menstandarkan kolom BIGINT/SMALLINT pada tabel utilitas (jobs, failed_jobs, cache) ke INT UNSIGNED.
     * 4. Tetap mempertahankan DECIMAL(20,6), VARCHAR kode wilayah/periode (leading zero), dan BOOLEAN.
     */
    public function up(): void
    {
        if (Schema::hasTable('data_batches')) {
            DB::table('data_batches')
                ->whereNotIn('status', ['PRIVATE', 'RILIS'])
                ->update(['status' => 'PRIVATE']);

            Schema::table('data_batches', function (Blueprint $table) {
                $table->string('tipe_sumber', 20)->default('distribusi')->change();
                $table->string('status', 20)->default('PRIVATE')->change();
            });
        }

        if (Schema::hasTable('distribusi_transactions')) {
            Schema::table('distribusi_transactions', function (Blueprint $table) {
                $table->string('jenis_transaksi', 20)->change();
                $table->string('tipe_sumber', 20)->default('distribusi')->change();
            });
        }

        if (Schema::hasTable('neraca_transactions')) {
            Schema::table('neraca_transactions', function (Blueprint $table) {
                $table->string('mapping_status', 20)->default('mapped')->change();
                $table->string('jenis_transaksi', 20)->change();
                $table->string('tipe_sumber', 20)->default('neraca')->change();
            });
        }

        if (Schema::hasTable('transactions')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->string('jenis_transaksi', 20)->change();
                $table->string('tipe_sumber', 20)->default('distribusi')->change();
            });
        }

        if (Schema::hasTable('monthly_trade_summaries')) {
            Schema::table('monthly_trade_summaries', function (Blueprint $table) {
                $table->string('status_visibilitas', 20)->default('PRIVATE')->change();
                $table->string('jenis_transaksi', 20)->change();
                $table->string('tipe_sumber', 20)->default('distribusi')->change();
                $table->string('mapping_status', 20)->default('mapped')->change();
            });
        }

        if (Schema::hasTable('monthly_origin_trade_summaries')) {
            Schema::table('monthly_origin_trade_summaries', function (Blueprint $table) {
                $table->string('jenis_transaksi', 20)->default('ekspor')->change();
            });
        }

        if (Schema::hasTable('brs_indicator_summaries')) {
            Schema::table('brs_indicator_summaries', function (Blueprint $table) {
                $table->string('status_visibilitas', 20)->default('PRIVATE')->change();
                $table->string('tipe_sumber', 20)->change();
                $table->string('jenis_transaksi', 30)->change();
                $table->string('periode_tipe', 20)->default('BULANAN')->change();
            });
        }

        if (Schema::hasTable('jobs')) {
            Schema::table('jobs', function (Blueprint $table) {
                $table->increments('id')->change();
                $table->unsignedInteger('attempts')->change();
            });
        }

        if (Schema::hasTable('failed_jobs')) {
            Schema::table('failed_jobs', function (Blueprint $table) {
                $table->increments('id')->change();
            });
        }

        if (Schema::hasTable('cache')) {
            Schema::table('cache', function (Blueprint $table) {
                $table->unsignedInteger('expiration')->change();
            });
        }

        if (Schema::hasTable('cache_locks')) {
            Schema::table('cache_locks', function (Blueprint $table) {
                $table->unsignedInteger('expiration')->change();
            });
        }
    }

    /**
     * Mengembalikan definisi kolom sebelum standarisasi saat rollback.
     */
    public function down(): void
    {
        if (Schema::hasTable('data_batches')) {
            Schema::table('data_batches', function (Blueprint $table) {
                $table->enum('tipe_sumber', ['distribusi', 'neraca'])->default('distribusi')->change();
                $table->enum('status', ['DRAFT', 'PRIVATE', 'NON-RILIS', 'RILIS'])->default('PRIVATE')->change();
            });
        }

        if (Schema::hasTable('distribusi_transactions')) {
            Schema::table('distribusi_transactions', function (Blueprint $table) {
                $table->enum('jenis_transaksi', ['Ekspor', 'Impor'])->change();
                $table->enum('tipe_sumber', ['distribusi', 'neraca'])->default('distribusi')->change();
            });
        }

        if (Schema::hasTable('neraca_transactions')) {
            Schema::table('neraca_transactions', function (Blueprint $table) {
                $table->enum('mapping_status', ['mapped', 'unmapped'])->default('mapped')->change();
                $table->enum('jenis_transaksi', ['Ekspor', 'Impor'])->change();
                $table->enum('tipe_sumber', ['distribusi', 'neraca'])->default('neraca')->change();
            });
        }

        if (Schema::hasTable('transactions')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->enum('jenis_transaksi', ['Ekspor', 'Impor'])->change();
                $table->enum('tipe_sumber', ['distribusi', 'neraca'])->default('distribusi')->change();
            });
        }

        if (Schema::hasTable('monthly_trade_summaries')) {
            Schema::table('monthly_trade_summaries', function (Blueprint $table) {
                $table->enum('status_visibilitas', ['PRIVATE', 'RILIS'])->default('PRIVATE')->change();
                $table->enum('jenis_transaksi', ['Ekspor', 'Impor'])->change();
                $table->enum('tipe_sumber', ['distribusi', 'neraca'])->default('distribusi')->change();
                $table->enum('mapping_status', ['mapped', 'unmapped'])->default('mapped')->change();
            });
        }

        if (Schema::hasTable('monthly_origin_trade_summaries')) {
            Schema::table('monthly_origin_trade_summaries', function (Blueprint $table) {
                $table->enum('jenis_transaksi', ['ekspor', 'impor'])->default('ekspor')->change();
            });
        }

        if (Schema::hasTable('brs_indicator_summaries')) {
            Schema::table('brs_indicator_summaries', function (Blueprint $table) {
                $table->enum('status_visibilitas', ['PRIVATE', 'RILIS'])->default('PRIVATE')->change();
                $table->enum('tipe_sumber', ['distribusi', 'neraca'])->change();
                $table->enum('jenis_transaksi', ['Ekspor', 'Impor', 'Neraca_Perdagangan'])->change();
                $table->enum('periode_tipe', ['BULANAN', 'TRIWULAN', 'KUMULATIF', 'TAHUNAN'])->default('BULANAN')->change();
            });
        }

        if (Schema::hasTable('jobs')) {
            Schema::table('jobs', function (Blueprint $table) {
                $table->bigIncrements('id')->change();
                $table->unsignedSmallInteger('attempts')->change();
            });
        }

        if (Schema::hasTable('failed_jobs')) {
            Schema::table('failed_jobs', function (Blueprint $table) {
                $table->bigIncrements('id')->change();
            });
        }

        if (Schema::hasTable('cache')) {
            Schema::table('cache', function (Blueprint $table) {
                $table->bigInteger('expiration')->change();
            });
        }

        if (Schema::hasTable('cache_locks')) {
            Schema::table('cache_locks', function (Blueprint $table) {
                $table->bigInteger('expiration')->change();
            });
        }
    }
};
