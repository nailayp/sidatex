<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'nip',
    'name',
    'nama',
    'email',
    'username',
    'sso_id',
    'auth_provider',
    'sso_synced_at',
    'password',
])]

#[Hidden([
    'password',
    'remember_token',
])]

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Nilai default paling restriktif untuk instance User baru (prinsip least privilege).
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role_id' => Role::PEGAWAI,
        'is_active' => true,
    ];

    /**
     * Menetapkan role pengguna secara eksplisit (hanya boleh dilakukan oleh Super Admin).
     *
     * @throws AuthorizationException
     */
    public function assignRole(int $roleId, self $actor): void
    {
        if (!$actor->isSuperAdmin() || !$actor->is_active) {
            throw new AuthorizationException('Hanya Super Admin aktif yang berwenang mengubah peran pengguna.');
        }

        if (!in_array($roleId, [Role::SUPER_ADMIN, Role::PEGAWAI, Role::VIEWER_EKSEKUTIF], true)) {
            throw new \InvalidArgumentException('Role ID tujuan tidak valid.');
        }

        $this->role_id = $roleId;
        $this->save();
    }

    /**
     * Mengaktifkan atau menonaktifkan akun pengguna (hanya boleh dilakukan oleh Super Admin aktif).
     *
     * @throws AuthorizationException
     */
    public function setActiveStatus(bool $active, self $actor): void
    {
        if (!$actor->isSuperAdmin() || !$actor->is_active) {
            throw new AuthorizationException('Hanya Super Admin aktif yang berwenang mengubah status aktif pengguna.');
        }

        $this->is_active = $active;
        $this->save();
    }

    /**
     * Memeriksa apakah pengguna menggunakan autentikasi lokal SIDATEX.
     */
    public function usesLocalAuthentication(): bool
    {
        return ($this->auth_provider ?? 'local') === 'local' || !empty($this->password);
    }

    /**
     * Menentukan apakah pengguna memiliki peran resmi Super Admin.
     */
    public function isSuperAdmin(): bool
    {
        return (int) $this->role_id === Role::SUPER_ADMIN;
    }

    /**
     * Menentukan apakah pengguna memiliki peran resmi Viewer Eksekutif.
     */
    public function isViewerEksekutif(): bool
    {
        return (int) $this->role_id === Role::VIEWER_EKSEKUTIF;
    }

    /**
     * Menentukan apakah pengguna berperan sebagai Pegawai BPS.
     */
    public function isPegawai(): bool
    {
        if ($this->isSuperAdmin() || $this->isViewerEksekutif()) {
            return false;
        }

        return (int) $this->role_id === Role::PEGAWAI;
    }

    /**
     * Kewenangan membaca data berstatus PRIVATE (khusus Super Admin & Viewer Eksekutif).
     */
    public function canViewPrivateData(): bool
    {
        return $this->isSuperAdmin() || $this->isViewerEksekutif();
    }

    /**
     * Kewenangan mengelola komentar/catatan telaah batch.
     */
    public function canManageComments(): bool
    {
        return $this->isSuperAdmin() || $this->isViewerEksekutif();
    }

    /**
     * Kewenangan administratif pengelolaan data (upload, rilis, edit, trash).
     */
    public function canManageData(): bool
    {
        return $this->isSuperAdmin();
    }

    /**
     * Label peran yang aman ditampilkan pada antarmuka.
     */
    public function resolvedRoleLabel(): string
    {
        return match ((int) $this->role_id) {
            Role::SUPER_ADMIN => 'Super Admin',
            Role::VIEWER_EKSEKUTIF => 'Viewer Eksekutif',
            Role::PEGAWAI => 'Pegawai BPS',
            default => 'Peran Tidak Dikenal',
        };
    }

    /**
     * Relasi ke role untuk menentukan hak akses pengguna.
     */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id', 'role_id');
    }

    /**
     * Relasi ke log aktivitas yang dibuat pengguna.
     */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class, 'user_id', 'id');
    }

    /**
     * Relasi ke komentar yang dibuat pengguna.
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'user_id', 'id');
    }

    /**
     * Relasi ke batch yang diunggah pengguna.
     */
    public function uploadedBatches(): HasMany
    {
        return $this->hasMany(DataBatch::class, 'uploaded_by', 'id');
    }

    /**
     * Relasi ke batch yang dirilis pengguna.
     */
    public function releasedBatches(): HasMany
    {
        return $this->hasMany(DataBatch::class, 'released_by', 'id');
    }

    /**
     * Mengatur konversi tipe data dan keamanan password.
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'sso_synced_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }
}
