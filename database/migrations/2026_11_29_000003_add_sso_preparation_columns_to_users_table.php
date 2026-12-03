<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan kolom persiapan SSO pada tabel users tanpa mengubah autentikasi lokal.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'sso_id')) {
                $table->string('sso_id', 100)->nullable()->unique()->after('username');
            }
            if (!Schema::hasColumn('users', 'auth_provider')) {
                $table->string('auth_provider', 30)->default('local')->after('sso_id');
            }
            if (!Schema::hasColumn('users', 'sso_synced_at')) {
                $table->timestamp('sso_synced_at')->nullable()->after('auth_provider');
            }
        });
    }

    /**
     * Hapus kolom persiapan SSO pada tabel users saat rollback.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'sso_id')) {
                $table->dropUnique(['sso_id']);
            }
            $columnsToDrop = array_values(array_filter(
                ['sso_id', 'auth_provider', 'sso_synced_at'],
                fn (string $col) => Schema::hasColumn('users', $col)
            ));
            if (!empty($columnsToDrop)) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};
