<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Daftar tepat 98 kode placeholder HS2 (010000–990000 tanpa Bab 77) terverifikasi
     * dari daftar_hs2_sidatex.csv dan audit master_hs.
     *
     * @var array<int, string>
     */
    private const VERIFIED_HS2_PLACEHOLDER_CODES = [
        '010000', '020000', '030000', '040000', '050000', '060000', '070000', '080000', '090000', '100000',
        '110000', '120000', '130000', '140000', '150000', '160000', '170000', '180000', '190000', '200000',
        '210000', '220000', '230000', '240000', '250000', '260000', '270000', '280000', '290000', '300000',
        '310000', '320000', '330000', '340000', '350000', '360000', '370000', '380000', '390000', '400000',
        '410000', '420000', '430000', '440000', '450000', '460000', '470000', '480000', '490000', '500000',
        '510000', '520000', '530000', '540000', '550000', '560000', '570000', '580000', '590000', '600000',
        '610000', '620000', '630000', '640000', '650000', '660000', '670000', '680000', '690000', '700000',
        '710000', '720000', '730000', '740000', '750000', '760000', '780000', '790000', '800000', '810000',
        '820000', '830000', '840000', '850000', '860000', '870000', '880000', '890000', '900000', '910000',
        '920000', '930000', '940000', '950000', '960000', '970000', '980000', '990000',
    ];

    /**
     * Menambahkan master_negara.kode_2 (ISO alpha-2) dan penanda eksplisit master_hs.is_placeholder.
     */
    public function up(): void
    {
        // Precondition check SEBELUM DDL berjalan
        $this->guardPlaceholderPreconditions();

        if (Schema::hasTable('master_negara')) {
            Schema::table('master_negara', function (Blueprint $table) {
                if (!Schema::hasColumn('master_negara', 'kode_2')) {
                    $table->string('kode_2', 2)->nullable()->after('kode_negara');
                }
            });

            Schema::table('master_negara', function (Blueprint $table) {
                if (!Schema::hasIndex('master_negara', 'master_negara_kode_2_unique')) {
                    $table->unique('kode_2', 'master_negara_kode_2_unique');
                }
            });
        }

        if (Schema::hasTable('master_hs')) {
            Schema::table('master_hs', function (Blueprint $table) {
                if (!Schema::hasColumn('master_hs', 'is_placeholder')) {
                    $table->boolean('is_placeholder')->default(false)->after('hs_code');
                }
            });

            Schema::table('master_hs', function (Blueprint $table) {
                if (!Schema::hasIndex('master_hs', 'master_hs_is_placeholder_index')) {
                    $table->index('is_placeholder', 'master_hs_is_placeholder_index');
                }
            });

            // Tandai HANYA daftar eksplisit 98 kode placeholder terverifikasi (tidak menyentuh HS8)
            DB::table('master_hs')
                ->whereIn('hs_code', self::VERIFIED_HS2_PLACEHOLDER_CODES)
                ->update(['is_placeholder' => true]);
        }
    }

    /**
     * Mengembalikan perubahan kolom kode_2 dan is_placeholder secara aman.
     */
    public function down(): void
    {
        if (Schema::hasTable('master_hs')) {
            Schema::table('master_hs', function (Blueprint $table) {
                if (Schema::hasIndex('master_hs', 'master_hs_is_placeholder_index')) {
                    $table->dropIndex('master_hs_is_placeholder_index');
                }
            });

            Schema::table('master_hs', function (Blueprint $table) {
                if (Schema::hasColumn('master_hs', 'is_placeholder')) {
                    $table->dropColumn('is_placeholder');
                }
            });
        }

        if (Schema::hasTable('master_negara')) {
            Schema::table('master_negara', function (Blueprint $table) {
                if (Schema::hasIndex('master_negara', 'master_negara_kode_2_unique')) {
                    $table->dropUnique('master_negara_kode_2_unique');
                }
            });

            Schema::table('master_negara', function (Blueprint $table) {
                if (Schema::hasColumn('master_negara', 'kode_2')) {
                    $table->dropColumn('kode_2');
                }
            });
        }
    }

    /**
     * Memastikan 98 kode target bukan HS8 berklasifikasi dan belum direferensi oleh transaksi/mart.
     */
    private function guardPlaceholderPreconditions(): void
    {
        if (!Schema::hasTable('master_hs')) {
            return;
        }

        $matchedPlaceholders = DB::table('master_hs')
            ->whereIn('hs_code', self::VERIFIED_HS2_PLACEHOLDER_CODES)
            ->get();

        if ($matchedPlaceholders->isEmpty()) {
            return;
        }

        $placeholderIds = [];
        foreach ($matchedPlaceholders as $row) {
            $code = trim((string) $row->hs_code);
            if (strlen($code) !== 6) {
                throw new RuntimeException(
                    "Migrasi dibatalkan: kode '{$code}' dalam daftar placeholder bukan 6 digit."
                );
            }

            $hasClassification = ($row->hs17 ?? null) !== null
                || ($row->bec_code ?? null) !== null
                || ($row->oilgrp_code ?? null) !== null
                || ($row->sektor_code ?? null) !== null
                || ($row->commgrp_code ?? null) !== null
                || ($row->comm_code ?? null) !== null
                || ($row->sitc_code ?? null) !== null
                || ($row->hs_desc ?? null) !== null;

            if ($hasClassification) {
                throw new RuntimeException(
                    "Migrasi dibatalkan: kode '{$code}' (hs_id={$row->hs_id}) memiliki atribut klasifikasi sehingga bukan placeholder HS2."
                );
            }

            $placeholderIds[] = (int) $row->hs_id;
        }

        $refCount = $this->countHsReferences($placeholderIds);
        if ($refCount > 0) {
            throw new RuntimeException(
                "Migrasi dibatalkan: terdapat {$refCount} referensi transaksi/mart yang mengarah ke kode placeholder HS2."
            );
        }
    }

    /**
     * @param array<int, int> $hsIds
     */
    private function countHsReferences(array $hsIds): int
    {
        if ($hsIds === []) {
            return 0;
        }

        $refs = 0;
        foreach (['distribusi_transactions', 'neraca_transactions', 'monthly_trade_summaries', 'transactions'] as $tbl) {
            if (Schema::hasTable($tbl) && Schema::hasColumn($tbl, 'hs_id')) {
                $refs += DB::table($tbl)->whereIn('hs_id', $hsIds)->count();
            }
        }

        return $refs;
    }
};
