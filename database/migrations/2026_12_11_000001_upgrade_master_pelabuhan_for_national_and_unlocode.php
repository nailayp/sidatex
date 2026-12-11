<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Memperluas skema master_pelabuhan untuk referensi nasional & UN/LOCODE tanpa mengubah ID/relasi lama.
     */
    public function up(): void
    {
        if (!Schema::hasTable('master_pelabuhan')) {
            return;
        }

        // Precondition check SEBELUM DDL (menghindari implicit commit parsial di MySQL)
        $this->guardUniqueUnLocodePreconditions();

        // Normalisasi data aman sebelum indeks unik dipasang
        if (Schema::hasColumn('master_pelabuhan', 'un_locode')) {
            DB::table('master_pelabuhan')
                ->whereNotNull('un_locode')
                ->whereRaw("TRIM(un_locode) = ''")
                ->update(['un_locode' => null]);

            $this->clearAnomalyRiauPortUnLocodeIfUnused();
        }

        $this->runWithSqliteRebuildFkGuard(function (): void {
            // 1. Lepaskan sementara FK kabkota_id agar kolom dapat diubah menjadi nullable di MySQL 8
            $this->dropForeignKeyForColumn('master_pelabuhan', 'kabkota_id');

            // 2. Lepaskan unique index lama pada kode_pelabuhan (3-digit tidak unik secara nasional)
            if (Schema::hasIndex('master_pelabuhan', 'master_pelabuhan_kode_pelabuhan_unique')) {
                Schema::table('master_pelabuhan', function (Blueprint $table) {
                    $table->dropUnique('master_pelabuhan_kode_pelabuhan_unique');
                });
            }

            // 3. Perbarui struktur kolom & indeks non-unique
            Schema::table('master_pelabuhan', function (Blueprint $table) {
                $table->unsignedInteger('kabkota_id')->nullable()->change();

                if (!Schema::hasColumn('master_pelabuhan', 'kode_provinsi')) {
                    $table->string('kode_provinsi', 2)->nullable()->after('kabkota_id');
                }
                if (!Schema::hasColumn('master_pelabuhan', 'kode_bps_5')) {
                    $table->string('kode_bps_5', 10)->nullable()->after('kode_pelabuhan');
                }
                if (!Schema::hasColumn('master_pelabuhan', 'kode_bps_3')) {
                    $table->string('kode_bps_3', 10)->nullable()->after('kode_bps_5');
                }
                if (!Schema::hasColumn('master_pelabuhan', 'un_locode')) {
                    $table->string('un_locode', 10)->nullable()->after('kode_bps_3');
                }
                if (!Schema::hasColumn('master_pelabuhan', 'kode_kab')) {
                    $table->string('kode_kab', 10)->nullable()->after('un_locode');
                }
                if (!Schema::hasColumn('master_pelabuhan', 'moda')) {
                    $table->string('moda', 5)->nullable()->after('kode_kab');
                }
            });

            Schema::table('master_pelabuhan', function (Blueprint $table) {
                if (!Schema::hasIndex('master_pelabuhan', 'master_pelabuhan_kode_pelabuhan_index')) {
                    $table->index('kode_pelabuhan', 'master_pelabuhan_kode_pelabuhan_index');
                }
                if (!Schema::hasIndex('master_pelabuhan', 'master_pelabuhan_kode_provinsi_index')) {
                    $table->index('kode_provinsi', 'master_pelabuhan_kode_provinsi_index');
                }
                if (!Schema::hasIndex('master_pelabuhan', 'master_pelabuhan_kode_bps_5_index')) {
                    $table->index('kode_bps_5', 'master_pelabuhan_kode_bps_5_index');
                }
                if (!Schema::hasIndex('master_pelabuhan', 'master_pelabuhan_kode_bps_3_index')) {
                    $table->index('kode_bps_3', 'master_pelabuhan_kode_bps_3_index');
                }
                if (!Schema::hasIndex('master_pelabuhan', 'master_pelabuhan_un_locode_unique')) {
                    $table->unique('un_locode', 'master_pelabuhan_un_locode_unique');
                }

                $table->foreign('kabkota_id', 'master_pelabuhan_kabkota_id_foreign')
                    ->references('kabkota_id')
                    ->on('master_kabkota')
                    ->restrictOnDelete()
                    ->cascadeOnUpdate();
            });
        });
    }

    /**
     * Mengembalikan skema lama hanya jika precondition data terpenuhi tanpa menghapus/mengarang data.
     */
    public function down(): void
    {
        if (!Schema::hasTable('master_pelabuhan')) {
            return;
        }

        // Precondition 1: Pastikan tidak ada baris dengan kabkota_id NULL
        $nullKabCount = DB::table('master_pelabuhan')->whereNull('kabkota_id')->count();
        if ($nullKabCount > 0) {
            throw new RuntimeException(
                "Rollback dibatalkan: terdapat {$nullKabCount} baris master_pelabuhan dengan kabkota_id NULL. "
                . "Pulihkan database dari backup terverifikasi daripada memaksa rollback DDL."
            );
        }

        // Precondition 2: Pastikan seluruh kabkota_id masih valid merujuk master_kabkota
        if (Schema::hasTable('master_kabkota')) {
            $orphanKabCount = DB::table('master_pelabuhan as p')
                ->leftJoin('master_kabkota as k', 'p.kabkota_id', '=', 'k.kabkota_id')
                ->whereNull('k.kabkota_id')
                ->count();
            if ($orphanKabCount > 0) {
                throw new RuntimeException(
                    "Rollback dibatalkan: terdapat {$orphanKabCount} baris master_pelabuhan dengan kabkota_id tidak valid."
                );
            }
        }

        // Precondition 3: Pastikan tidak ada duplikasi kode_pelabuhan sebelum unique index dipulihkan
        $duplicateKode = DB::table('master_pelabuhan')
            ->select('kode_pelabuhan')
            ->groupBy('kode_pelabuhan')
            ->havingRaw('COUNT(*) > 1')
            ->first();

        if ($duplicateKode !== null) {
            throw new RuntimeException(
                "Rollback dibatalkan: terdapat duplikasi kode_pelabuhan ('{$duplicateKode->kode_pelabuhan}') "
                . "pada master_pelabuhan. Pulihkan database dari backup terverifikasi."
            );
        }

        $this->runWithSqliteRebuildFkGuard(function (): void {
            $this->dropForeignKeyForColumn('master_pelabuhan', 'kabkota_id');

            Schema::table('master_pelabuhan', function (Blueprint $table) {
                foreach ([
                    'master_pelabuhan_un_locode_unique',
                    'master_pelabuhan_kode_pelabuhan_index',
                    'master_pelabuhan_kode_provinsi_index',
                    'master_pelabuhan_kode_bps_5_index',
                    'master_pelabuhan_kode_bps_3_index',
                ] as $indexName) {
                    if (Schema::hasIndex('master_pelabuhan', $indexName)) {
                        if ($indexName === 'master_pelabuhan_un_locode_unique') {
                            $table->dropUnique($indexName);
                        } else {
                            $table->dropIndex($indexName);
                        }
                    }
                }
            });

            Schema::table('master_pelabuhan', function (Blueprint $table) {
                $dropCols = array_values(array_filter(
                    ['kode_provinsi', 'kode_bps_5', 'kode_bps_3', 'moda'],
                    fn (string $col): bool => Schema::hasColumn('master_pelabuhan', $col)
                ));
                if ($dropCols !== []) {
                    $table->dropColumn($dropCols);
                }
            });

            Schema::table('master_pelabuhan', function (Blueprint $table) {
                $table->unsignedInteger('kabkota_id')->nullable(false)->change();

                if (!Schema::hasIndex('master_pelabuhan', 'master_pelabuhan_kode_pelabuhan_unique')) {
                    $table->unique('kode_pelabuhan', 'master_pelabuhan_kode_pelabuhan_unique');
                }

                $table->foreign('kabkota_id', 'master_pelabuhan_kabkota_id_foreign')
                    ->references('kabkota_id')
                    ->on('master_kabkota')
                    ->restrictOnDelete()
                    ->cascadeOnUpdate();
            });
        });
    }

    /**
     * SQLite mengeksekusi emulasi ALTER/DROP COLUMN melalui rebuild tabel sementara (DROP TABLE + RENAME),
     * yang gagal jika ada baris tabel anak merujuk ke master_pelabuhan saat PRAGMA foreign_keys = ON.
     * Guard ini hanya berlaku untuk SQLite setelah seluruh precondition terverifikasi; MySQL tetap FK aktif.
     */
    private function runWithSqliteRebuildFkGuard(callable $callback): void
    {
        $isSqlite = DB::connection()->getDriverName() === 'sqlite';
        if ($isSqlite) {
            Schema::disableForeignKeyConstraints();
        }

        try {
            $callback();
        } finally {
            if ($isSqlite) {
                Schema::enableForeignKeyConstraints();
            }
        }
    }

    /**
     * Memastikan tidak ada konflik UN/LOCODE non-kosong sebelum DDL berjalan.
     */
    private function guardUniqueUnLocodePreconditions(): void
    {
        if (!Schema::hasColumn('master_pelabuhan', 'un_locode')) {
            return;
        }

        $rows = DB::table('master_pelabuhan')
            ->select('pelabuhan_id', 'kode_pelabuhan', 'un_locode')
            ->whereNotNull('un_locode')
            ->get();

        $seen = [];
        foreach ($rows as $row) {
            $trimmed = trim((string) $row->un_locode);
            if ($trimmed === '') {
                continue;
            }

            $isGuardedAnomalyRow = ((int) $row->pelabuhan_id === 40)
                && ((string) $row->kode_pelabuhan === 'RIAU')
                && ($trimmed === '1473');

            if ($isGuardedAnomalyRow) {
                $refCount = $this->countPortReferences(40);
                if ($refCount > 0) {
                    throw new RuntimeException(
                        "Migrasi dibatalkan: baris anomali pelabuhan_id=40 ('RIAU'/'1473') ternyata memiliki {$refCount} referensi transaksi/mart."
                    );
                }
                continue;
            }

            $norm = strtoupper($trimmed);
            if (isset($seen[$norm])) {
                throw new RuntimeException(
                    "Migrasi dibatalkan: duplikasi un_locode '{$norm}' ditemukan pada pelabuhan_id {$seen[$norm]} dan {$row->pelabuhan_id}."
                );
            }
            $seen[$norm] = $row->pelabuhan_id;
        }
    }

    /**
     * Membersihkan un_locode='1473' pada baris anomali pelabuhan_id=40 hanya bila 0 referensi terverifikasi.
     */
    private function clearAnomalyRiauPortUnLocodeIfUnused(): void
    {
        $anomaly = DB::table('master_pelabuhan')
            ->where('pelabuhan_id', 40)
            ->where('kode_pelabuhan', 'RIAU')
            ->where('un_locode', '1473')
            ->first();

        if (!$anomaly) {
            return;
        }

        if ($this->countPortReferences(40) > 0) {
            throw new RuntimeException(
                'Migrasi dibatalkan: pelabuhan_id=40 memiliki referensi transaksi/mart sehingga un_locode tidak boleh diubah.'
            );
        }

        DB::table('master_pelabuhan')
            ->where('pelabuhan_id', 40)
            ->where('kode_pelabuhan', 'RIAU')
            ->where('un_locode', '1473')
            ->update(['un_locode' => null]);
    }

    private function countPortReferences(int $pelabuhanId): int
    {
        $refs = 0;

        if (Schema::hasTable('distribusi_transactions') && Schema::hasColumn('distribusi_transactions', 'pelabuhan_id')) {
            $refs += DB::table('distribusi_transactions')->where('pelabuhan_id', $pelabuhanId)->count();
        }
        if (Schema::hasTable('neraca_transactions') && Schema::hasColumn('neraca_transactions', 'pelabuhan_id')) {
            $refs += DB::table('neraca_transactions')->where('pelabuhan_id', $pelabuhanId)->count();
        }
        if (Schema::hasTable('monthly_trade_summaries')) {
            $refs += DB::table('monthly_trade_summaries')
                ->where(function ($q) use ($pelabuhanId) {
                    $q->where('pelabuhan_id', $pelabuhanId);
                    if (Schema::hasColumn('monthly_trade_summaries', 'pelabuhan_key')) {
                        $q->orWhere('pelabuhan_key', $pelabuhanId);
                    }
                })
                ->count();
        }
        if (Schema::hasTable('transactions') && Schema::hasColumn('transactions', 'pelabuhan_id')) {
            $refs += DB::table('transactions')->where('pelabuhan_id', $pelabuhanId)->count();
        }

        return $refs;
    }

    private function dropForeignKeyForColumn(string $tableName, string $columnName): void
    {
        $fks = Schema::getForeignKeys($tableName);
        foreach ($fks as $fk) {
            if (in_array($columnName, $fk['columns'] ?? [], true)) {
                $fkName = $fk['name'] ?? null;
                Schema::table($tableName, function (Blueprint $table) use ($fkName, $columnName) {
                    if ($fkName) {
                        $table->dropForeign($fkName);
                    } else {
                        $table->dropForeign([$columnName]);
                    }
                });
            }
        }
    }
};
