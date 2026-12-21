<?php

namespace App\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Request;

class ActivityLogger
{
    /**
     * Mencatat aksi pengguna secara best-effort ke tabel activity_logs.
     * Kegagalan pencatatan dicatat ke application log tanpa menggagalkan proses utama.
     */
    public static function log(
        string $aktivitas,
        string $modul,
        ?string $deskripsi = null,
        ?int $userId = null,
        ?string $ipAddress = null
    ): void {
        try {
            self::insertLog($userId ?? Auth::id(), $aktivitas, $modul, $deskripsi, $ipAddress);
        } catch (\Throwable $e) {
            logger()->warning("Gagal mencatat ActivityLog [{$aktivitas}]: " . $e->getMessage());
        }
    }

    /**
     * Mencatat aktivitas sistem/CLI atau kejadian anonim dengan user_id NULL
     * agar tidak keliru diatribusikan ke akun pengguna tertentu (best-effort).
     */
    public static function logSystem(
        string $aktivitas,
        string $modul,
        ?string $deskripsi = null,
        ?string $ipAddress = null
    ): void {
        try {
            self::insertLog(null, $aktivitas, $modul, $deskripsi, $ipAddress);
        } catch (\Throwable $e) {
            logger()->warning("Gagal mencatat ActivityLog sistem [{$aktivitas}]: " . $e->getMessage());
        }
    }

    /**
     * Mencatat audit log wajib untuk proses kritis (hapus permanen, mutasi batch,
     * unggah transaksi, ekspor data). Exception diteruskan agar transaksi dapat di-rollback.
     *
     * @throws \Throwable
     */
    public static function logMandatory(
        string $aktivitas,
        string $modul,
        ?string $deskripsi = null,
        ?int $userId = null,
        ?string $ipAddress = null
    ): void {
        self::insertLog($userId ?? Auth::id(), $aktivitas, $modul, $deskripsi, $ipAddress);
    }

    private static function insertLog(
        ?int $userId,
        string $aktivitas,
        string $modul,
        ?string $deskripsi = null,
        ?string $ipAddress = null
    ): void {
        DB::table('activity_logs')->insert([
            'user_id' => $userId,
            'aktivitas' => $aktivitas,
            'modul' => $modul,
            'deskripsi' => $deskripsi,
            'ip_address' => $ipAddress ?? self::resolveIpAddress(),
            'created_at' => now(),
        ]);
    }

    /**
     * Mengembalikan IP klien untuk request HTTP dan NULL untuk eksekusi CLI/konsol.
     */
    private static function resolveIpAddress(): ?string
    {
        if (app()->runningInConsole()) {
            // Di dalam PHPUnit, request HTTP test memiliki route aktif; eksekusi Artisan/CLI tidak.
            if (!app()->runningUnitTests() || request()->route() === null) {
                return null;
            }
        }

        return Request::ip();
    }
}
