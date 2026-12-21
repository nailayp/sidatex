<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Http\Requests\StoreCommentRequest;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CommentController extends Controller
{
    /**
     * Memeriksa otorisasi pengguna terhadap batch berdasarkan role, status batch, dan status Trash.
     *
     * @return array{0: ?object, 1: ?\Illuminate\Http\JsonResponse}
     */
    private function authorizeBatchAccess(int $batchId, object $user, bool $requireWrite = false): array
    {
        $isSuperAdmin = $user instanceof User ? $user->isSuperAdmin() : ((int) ($user->role_id ?? 0) === 1);
        $isViewerEksekutif = $user instanceof User ? $user->isViewerEksekutif() : ((int) ($user->role_id ?? 0) === 3);

        // Pegawai BPS (Role 2) maupun role lain di luar Super Admin & Viewer Eksekutif
        // tidak diperbolehkan melihat, menambahkan, maupun menghapus catatan/komentar.
        if (!$isSuperAdmin && !$isViewerEksekutif) {
            return [null, response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Fitur catatan verifikasi hanya tersedia untuk Super Admin dan Viewer Eksekutif.',
            ], 403)];
        }

        $batch = DB::table('data_batches')->where('batch_id', $batchId)->first();
        if (!$batch) {
            return [null, response()->json([
                'success' => false,
                'message' => 'Batch data tidak ditemukan.',
            ], 404)];
        }

        $isTrashed = DB::table('trash')
            ->where('batch_id', $batchId)
            ->whereNull('restored_at')
            ->exists();

        if ($isTrashed && ($requireWrite || !$isSuperAdmin)) {
            return [null, response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Batch data berada di Trash.',
            ], 403)];
        }

        $status = strtoupper(trim((string) ($batch->status ?? '')));

        if ($isSuperAdmin) {
            return [$batch, null];
        }

        if (!in_array($status, ['RILIS', 'PRIVATE'], true)) {
            return [null, response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Viewer Eksekutif hanya dapat mengakses batch berstatus RILIS atau PRIVATE.',
            ], 403)];
        }

        return [$batch, null];
    }

    /**
     * Mengambil daftar komentar pada suatu batch data.
     */
    public function getByBatch($batchId)
    {
        $currentUser = Auth::user();
        if (!$currentUser) {
            return response()->json(['success' => false, 'message' => 'Silakan login terlebih dahulu.'], 401);
        }

        [, $errorResponse] = $this->authorizeBatchAccess((int) $batchId, $currentUser, false);
        if ($errorResponse) {
            return $errorResponse;
        }

        $comments = DB::table('comments')
            ->join('users', 'comments.user_id', '=', 'users.id')
            ->leftJoin('roles', 'users.role_id', '=', 'roles.role_id')
            ->where('comments.batch_id', (int) $batchId)
            ->select(
                'comments.comment_id',
                'comments.batch_id',
                'comments.komentar',
                'comments.created_at',
                'users.id as user_id',
                'users.name as user_name',
                'roles.nama_role'
            )
            ->orderBy('comments.created_at', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $comments,
        ]);
    }

    /**
     * Menambahkan komentar / catatan verifikasi baru pada batch data.
     * Hanya dapat dilakukan oleh Super Admin (Role 1) dan Viewer Eksekutif (Role 3).
     */
    public function store(StoreCommentRequest $request)
    {
        $currentUser = Auth::user();
        if (!$currentUser) {
            return response()->json(['success' => false, 'message' => 'Silakan login terlebih dahulu.'], 401);
        }

        $validated = $request->validated();

        [, $errorResponse] = $this->authorizeBatchAccess((int) $validated['batch_id'], $currentUser, true);
        if ($errorResponse) {
            return $errorResponse;
        }

        $commentId = DB::table('comments')->insertGetId([
            'batch_id' => (int) $validated['batch_id'],
            'user_id' => $currentUser->id,
            'komentar' => trim((string) $validated['komentar']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        ActivityLogger::log(
            'Tambah Komentar',
            'Komentar',
            "Pengguna {$currentUser->name} menambahkan catatan pada batch #{$validated['batch_id']}",
            $currentUser->id
        );

        $createdComment = DB::table('comments')
            ->join('users', 'comments.user_id', '=', 'users.id')
            ->leftJoin('roles', 'users.role_id', '=', 'roles.role_id')
            ->where('comments.comment_id', $commentId)
            ->select(
                'comments.comment_id',
                'comments.batch_id',
                'comments.komentar',
                'comments.created_at',
                'users.id as user_id',
                'users.name as user_name',
                'roles.nama_role'
            )
            ->first();

        return response()->json([
            'success' => true,
            'message' => 'Catatan verifikasi berhasil disimpan.',
            'data' => $createdComment,
        ], 201);
    }

    /**
     * Menghapus komentar.
     * Hanya Super Admin atau pemilik komentar (pada batch non-Trash yang masih boleh diakses) yang berwenang.
     */
    public function destroy($commentId)
    {
        $currentUser = Auth::user();
        if (!$currentUser) {
            return response()->json(['success' => false, 'message' => 'Silakan login terlebih dahulu.'], 401);
        }

        $isSuperAdmin = $currentUser instanceof User && $currentUser->isSuperAdmin();
        if (!$currentUser instanceof User || !Gate::forUser($currentUser)->allows('manage-comments')) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Anda tidak berwenang menghapus komentar.',
            ], 403);
        }

        $comment = DB::table('comments')->where('comment_id', (int) $commentId)->first();

        if (!$comment) {
            return response()->json(['success' => false, 'message' => 'Komentar tidak ditemukan.'], 404);
        }

        $isOwner = ((int) $comment->user_id === (int) $currentUser->id);

        if (!$isSuperAdmin && !$isOwner) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Anda tidak berwenang menghapus komentar ini.',
            ], 403);
        }

        if (!$isSuperAdmin) {
            [, $errorResponse] = $this->authorizeBatchAccess((int) $comment->batch_id, $currentUser, true);
            if ($errorResponse) {
                return $errorResponse;
            }
        }

        DB::table('comments')->where('comment_id', (int) $commentId)->delete();

        ActivityLogger::log(
            'Hapus Komentar',
            'Komentar',
            "Menghapus komentar #{$commentId}",
            $currentUser->id
        );

        return response()->json([
            'success' => true,
            'message' => 'Komentar berhasil dihapus.',
        ]);
    }
}
