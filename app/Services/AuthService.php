<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * Layanan autentikasi SIDATEX yang memisahkan verifikasi kredensial lokal
 * dan menyiapkan titik ekstensi terstruktur untuk integrasi SSO BPS di masa depan.
 */
class AuthService
{
    /**
     * Memverifikasi kredensial login lokal menggunakan username dan password ter-hash.
     */
    public function authenticateLocal(string $username, string $password): ?User
    {
        $user = User::where('username', $username)->first();

        if (!$user || !$user->is_active || empty($user->password)) {
            return null;
        }

        if (!Hash::check($password, $user->password)) {
            return null;
        }

        return $user;
    }

    /**
     * Titik ekstensi pencarian identitas SSO terverifikasi (belum diaktifkan secara lokal).
     */
    public function findActiveUserBySsoIdentity(string $provider, string $ssoId): ?User
    {
        $cleanProvider = strtolower(trim($provider));
        $cleanSsoId = trim($ssoId);

        if ($cleanProvider === '' || $cleanSsoId === '') {
            return null;
        }

        return User::where('auth_provider', $cleanProvider)
            ->where('sso_id', $cleanSsoId)
            ->where('is_active', true)
            ->first();
    }
}
