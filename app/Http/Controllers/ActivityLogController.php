<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ActivityLogController extends Controller
{
    /**
     * Menampilkan riwayat log aktivitas pengguna SIDATEX.
     * Hanya dapat diakses oleh Super Admin.
     */
    public function index(Request $request)
    {
        $currentUser = Auth::user();
        if (!$currentUser) {
            return redirect()->route('login');
        }

        $isSuperAdmin = ((int) $currentUser->role_id === 1 || ($currentUser->role && strtolower(trim((string) $currentUser->role->nama_role)) === 'super admin'));
        $isViewerEksekutif = ((int) $currentUser->role_id === 3 || ($currentUser->role && strtolower(trim((string) $currentUser->role->nama_role)) === 'viewer eksekutif'));

        // Viewer Eksekutif: dialihkan ke dashboard dengan pesan otorisasi yang jelas
        if ($isViewerEksekutif) {
            return redirect()->route('dashboard')->with('error', 'Akses ditolak. Halaman Log Aktivitas hanya dapat diakses oleh Super Admin.');
        }

        // Pegawai BPS maupun role non-Super Admin lainnya dilarang mengakses Log Aktivitas
        if (!$isSuperAdmin) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak. Halaman Log Aktivitas hanya dapat diakses oleh Super Admin.',
                ], 403);
            }
            abort(403, 'Akses ditolak. Halaman Log Aktivitas hanya dapat diakses oleh Super Admin.');
        }

        $query = ActivityLog::with(['user.role'])
            ->leftJoin('users', 'activity_logs.user_id', '=', 'users.id')
            ->select('activity_logs.*');

        // Pembatasan data:
        // - Super Admin: Dapat melihat seluruh audit trail sistem (semua user & modul)
        // - Pegawai: Hanya melihat log aktivitas yang dilakukannya sendiri atau aktivitas modul operasional miliknya
        if (!$isSuperAdmin) {
            $query->where('activity_logs.user_id', $currentUser->id);
        }

        // Filter Pencarian (keyword di aktivitas, modul, deskripsi, atau nama user)
        if ($request->filled('q')) {
            $keyword = trim($request->q);
            $query->where(function ($q) use ($keyword) {
                $q->where('activity_logs.aktivitas', 'like', "%{$keyword}%")
                    ->orWhere('activity_logs.modul', 'like', "%{$keyword}%")
                    ->orWhere('activity_logs.deskripsi', 'like', "%{$keyword}%")
                    ->orWhere('users.name', 'like', "%{$keyword}%")
                    ->orWhere('users.nama', 'like', "%{$keyword}%")
                    ->orWhere('users.username', 'like', "%{$keyword}%");
            });
        }

        // Filter Modul
        if ($request->filled('modul') && $request->modul !== 'ALL') {
            $query->where('activity_logs.modul', $request->modul);
        }

        // Filter Aktivitas
        if ($request->filled('aktivitas') && $request->aktivitas !== 'ALL') {
            $query->where('activity_logs.aktivitas', $request->aktivitas);
        }

        // Filter Tanggal
        if ($request->filled('tanggal_mulai')) {
            $query->whereDate('activity_logs.created_at', '>=', $request->tanggal_mulai);
        }
        if ($request->filled('tanggal_selesai')) {
            $query->whereDate('activity_logs.created_at', '<=', $request->tanggal_selesai);
        }

        $perPage = in_array((int) $request->input('per_page', 10), [10, 25, 50, 100], true)
            ? (int) $request->input('per_page', 10)
            : 10;

        $sortBy = (string) $request->input('sort_by', 'created_at');
        $sortDir = strtolower((string) $request->input('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        match ($sortBy) {
            'pengguna' => $query->orderBy('users.name', $sortDir),
            'aktivitas' => $query->orderBy('activity_logs.aktivitas', $sortDir),
            'modul' => $query->orderBy('activity_logs.modul', $sortDir),
            default => $query->orderBy('activity_logs.created_at', $sortDir),
        };

        $logs = $query
            ->orderBy('activity_logs.log_id', $sortDir)
            ->paginate($perPage)
            ->withQueryString();

        // Opsi modul & aktivitas untuk filter dropdown (dibatasi sesuai hak akses role)
        $modQuery = DB::table('activity_logs')->whereNotNull('modul');
        $actQuery = DB::table('activity_logs');
        $countQuery = DB::table('activity_logs');

        if (!$isSuperAdmin) {
            $modQuery->where('user_id', $currentUser->id);
            $actQuery->where('user_id', $currentUser->id);
            $countQuery->where('user_id', $currentUser->id);
        }

        $availableModules = $modQuery
            ->select('modul')
            ->distinct()
            ->orderBy('modul')
            ->pluck('modul');

        $availableActivities = $actQuery
            ->select('aktivitas')
            ->distinct()
            ->orderBy('aktivitas')
            ->pluck('aktivitas');

        $totalLogsCount = $countQuery->count();

        return view('pages.activity-logs', compact(
            'logs',
            'availableModules',
            'availableActivities',
            'totalLogsCount',
            'isSuperAdmin',
            'sortBy',
            'sortDir'
        ));
    }
}
