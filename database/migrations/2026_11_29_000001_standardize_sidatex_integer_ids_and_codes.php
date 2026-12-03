<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Standarisasi tipe ID, Foreign Key, dan kode kategori dari BIGINT/TINYINT menjadi INT.
     */
    public function up(): void
    {
        // 1. Lepaskan sementara foreign key yang merujuk users.id agar PK dan FK dapat diubah serentak
        Schema::table('data_batches', function (Blueprint $table) {
            $table->dropForeign(['uploaded_by']);
            $table->dropForeign(['released_by']);
        });

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });

        Schema::table('trash', function (Blueprint $table) {
            $table->dropForeign(['deleted_by']);
            $table->dropForeign(['restored_by']);
        });

        // 2. Ubah users.id serta seluruh kolom perujuk dari BIGINT UNSIGNED menjadi INT UNSIGNED
        Schema::table('users', function (Blueprint $table) {
            $table->increments('id')->change();
        });

        if (Schema::hasTable('sessions')) {
            Schema::table('sessions', function (Blueprint $table) {
                $table->unsignedInteger('user_id')->nullable()->change();
            });
        }

        Schema::table('data_batches', function (Blueprint $table) {
            $table->unsignedInteger('uploaded_by')->change();
            $table->unsignedInteger('released_by')->nullable()->change();
        });

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->unsignedInteger('user_id')->change();
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->unsignedInteger('user_id')->change();
        });

        Schema::table('trash', function (Blueprint $table) {
            $table->unsignedInteger('deleted_by')->change();
            $table->unsignedInteger('restored_by')->nullable()->change();
        });

        // 3. Pasang kembali seluruh foreign key ke users.id dengan tipe INT UNSIGNED yang seragam
        Schema::table('data_batches', function (Blueprint $table) {
            $table->foreign('uploaded_by')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();

            $table->foreign('released_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });

        Schema::table('trash', function (Blueprint $table) {
            $table->foreign('deleted_by')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();

            $table->foreign('restored_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        // 4. Standarisasi primary key tabel mart & mapping lain dari BIGINT menjadi INT UNSIGNED
        if (Schema::hasTable('master_hs_mappings')) {
            Schema::table('master_hs_mappings', function (Blueprint $table) {
                $table->increments('mapping_id')->change();
            });
        }

        if (Schema::hasTable('monthly_origin_trade_summaries')) {
            Schema::table('monthly_origin_trade_summaries', function (Blueprint $table) {
                $table->increments('summary_id')->change();
            });
        }

        if (Schema::hasTable('brs_indicator_summaries')) {
            Schema::table('brs_indicator_summaries', function (Blueprint $table) {
                $table->increments('id')->change();
            });
        }

        // 5. Ganti kolom TINYINT klasifikasi menjadi INT standar
        if (Schema::hasTable('master_hs')) {
            Schema::table('master_hs', function (Blueprint $table) {
                if (Schema::hasColumn('master_hs', 'oilgrp_code')) {
                    $table->integer('oilgrp_code')->nullable()->change();
                }
                if (Schema::hasColumn('master_hs', 'sektor_code')) {
                    $table->integer('sektor_code')->nullable()->change();
                }
            });
        }

        if (Schema::hasTable('master_wilayah_bps')) {
            Schema::table('master_wilayah_bps', function (Blueprint $table) {
                if (Schema::hasColumn('master_wilayah_bps', 'level')) {
                    $table->integer('level')->change();
                }
            });
        }
    }

    /**
     * Kembalikan tipe kolom ke definisi awal apabila rollback dijalankan.
     */
    public function down(): void
    {
        Schema::table('data_batches', function (Blueprint $table) {
            $table->dropForeign(['uploaded_by']);
            $table->dropForeign(['released_by']);
        });

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->dropForeign(['user_id']);
        });

        Schema::table('trash', function (Blueprint $table) {
            $table->dropForeign(['deleted_by']);
            $table->dropForeign(['restored_by']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->id()->change();
        });

        if (Schema::hasTable('sessions')) {
            Schema::table('sessions', function (Blueprint $table) {
                $table->foreignId('user_id')->nullable()->change();
            });
        }

        Schema::table('data_batches', function (Blueprint $table) {
            $table->unsignedBigInteger('uploaded_by')->change();
            $table->unsignedBigInteger('released_by')->nullable()->change();
        });

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->change();
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id')->change();
        });

        Schema::table('trash', function (Blueprint $table) {
            $table->unsignedBigInteger('deleted_by')->change();
            $table->unsignedBigInteger('restored_by')->nullable()->change();
        });

        Schema::table('data_batches', function (Blueprint $table) {
            $table->foreign('uploaded_by')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();

            $table->foreign('released_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->foreign('user_id')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();
        });

        Schema::table('trash', function (Blueprint $table) {
            $table->foreign('deleted_by')
                ->references('id')
                ->on('users')
                ->restrictOnDelete();

            $table->foreign('restored_by')
                ->references('id')
                ->on('users')
                ->nullOnDelete();
        });

        if (Schema::hasTable('master_hs_mappings')) {
            Schema::table('master_hs_mappings', function (Blueprint $table) {
                $table->id('mapping_id')->change();
            });
        }

        if (Schema::hasTable('monthly_origin_trade_summaries')) {
            Schema::table('monthly_origin_trade_summaries', function (Blueprint $table) {
                $table->id('summary_id')->change();
            });
        }

        if (Schema::hasTable('brs_indicator_summaries')) {
            Schema::table('brs_indicator_summaries', function (Blueprint $table) {
                $table->id()->change();
            });
        }

        if (Schema::hasTable('master_hs')) {
            Schema::table('master_hs', function (Blueprint $table) {
                if (Schema::hasColumn('master_hs', 'oilgrp_code')) {
                    $table->tinyInteger('oilgrp_code')->nullable()->change();
                }
                if (Schema::hasColumn('master_hs', 'sektor_code')) {
                    $table->tinyInteger('sektor_code')->nullable()->change();
                }
            });
        }

        if (Schema::hasTable('master_wilayah_bps')) {
            Schema::table('master_wilayah_bps', function (Blueprint $table) {
                if (Schema::hasColumn('master_wilayah_bps', 'level')) {
                    $table->tinyInteger('level')->change();
                }
            });
        }
    }
};
