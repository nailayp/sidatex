<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tambah tabel brs_release_metadata untuk menyimpan metadata rilis BRS
     * (nomor rilis, tanggal rilis, catatan peristiwa, dan angka pembanding nasional)
     * secara terpisah per periode (tahun, bulan) dan metodologi (distribusi/neraca).
     */
    public function up(): void
    {
        Schema::create('brs_release_metadata', function (Blueprint $table) {
            $table->increments('id');
            $table->string('periode_tahun', 4);
            $table->string('periode_bulan', 2);
            $table->string('tipe_sumber', 20)->default('distribusi');
            $table->string('nomor_brs', 120)->nullable();
            $table->date('tanggal_rilis')->nullable();
            $table->text('catatan_peristiwa_1')->nullable();
            $table->string('sumber_peristiwa_1', 255)->nullable();
            $table->text('catatan_peristiwa_2')->nullable();
            $table->string('sumber_peristiwa_2', 255)->nullable();
            $table->decimal('ekspor_nasional_usd', 20, 6)->nullable();
            $table->decimal('ekspor_nasional_prev_usd', 20, 6)->nullable();
            $table->decimal('impor_nasional_usd', 20, 6)->nullable();
            $table->decimal('impor_nasional_prev_usd', 20, 6)->nullable();
            $table->unsignedInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['periode_tahun', 'periode_bulan', 'tipe_sumber'], 'brs_release_meta_period_source_unique');
            $table->foreign('updated_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brs_release_metadata');
    }
};
