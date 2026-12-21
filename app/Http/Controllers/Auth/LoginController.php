<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use App\Services\AuthService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;

class LoginController extends Controller
{
    private const MAX_LOGIN_ATTEMPTS = 5;
    private const LOCKOUT_DECAY_SECONDS = 60;

    public function __construct(
        private readonly AuthService $authService
    ) {
    }

    /**
     * Menampilkan halaman login SIDATEX.
     */
    public function showLoginForm()
    {
        return view('auth.login');
    }

    /**
     * Memeriksa username dan password pengguna dengan proteksi rate limiting per (akun + IP).
     */
    public function login(Request $request)
    {
        // Validasi input sebelum memeriksa akun.
        $request->validate([
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ]);

        $throttleKey = $this->resolveThrottleKey($request);

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_LOGIN_ATTEMPTS)) {
            $seconds = max(1, RateLimiter::availableIn($throttleKey));
            $throttleMessage = "Terlalu banyak percobaan login gagal. Silakan coba lagi dalam {$seconds} detik.";

            ActivityLogger::logSystem(
                'Login Dibatasi Rate Limit',
                'Autentikasi',
                'Percobaan login berulang melampaui batas maksimal dari alamat IP terdeteksi.'
            );

            if ($request->expectsJson() || $request->ajax()) {
                return response()
                    ->json([
                        'success' => false,
                        'message' => $throttleMessage,
                        'retry_after' => $seconds,
                    ], 429)
                    ->header('Retry-After', (string) $seconds);
            }

            $errorBag = new ViewErrorBag();
            $errorBag->put('default', new MessageBag(['username' => [$throttleMessage]]));

            return response()
                ->view('auth.login', ['errors' => $errorBag], 429)
                ->header('Retry-After', (string) $seconds);
        }

        // Autentikasi lokal standar (tetap dipertahankan dan kompatibel untuk ekstensi SSO di AuthService).
        $user = $this->authService->authenticateLocal(
            (string) $request->username,
            (string) $request->password
        );

        // Tolak login jika akun tidak ditemukan, tidak aktif, atau password salah.
        if (!$user) {
            RateLimiter::hit($throttleKey, self::LOCKOUT_DECAY_SECONDS);

            return back()
                ->withErrors([
                    'username' => 'Username atau password tidak sesuai.',
                ])
                ->onlyInput('username');
        }

        RateLimiter::clear($throttleKey);

        // Buat sesi login baru untuk mencegah session fixation.
        Auth::login($user);
        $request->session()->regenerate();

        // Catat aktivitas Login pengguna (tanpa pernah menyertakan password).
        ActivityLogger::log('Login Pengguna', 'Autentikasi', "Pengguna {$user->name} ({$user->username}) berhasil masuk ke sistem.", $user->id);

        // Hanya Super Admin diarahkan ke Upload Data; Pegawai & Viewer Eksekutif ke Dashboard.
        $displayName = trim((string) ($user->nama ?: ($user->name ?: $user->username)));
        $welcomeMessage = "Selamat datang, {$displayName}!";

        if ($user->isSuperAdmin()) {
            return redirect()->route('upload-data')->with('welcome_toast', $welcomeMessage);
        }

        return redirect()->route('dashboard')->with('welcome_toast', $welcomeMessage);
    }

    /**
     * Mengakhiri sesi login pengguna.
     */
    public function logout(Request $request)
    {
        $user = Auth::user();
        if ($user) {
            ActivityLogger::log('Logout Pengguna', 'Autentikasi', "Pengguna {$user->name} ({$user->username}) keluar dari sistem.", $user->id);
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * Menghasilkan kunci throttle berbasis hash identitas + IP (tidak menyimpan password/username mentah di cache).
     */
    private function resolveThrottleKey(Request $request): string
    {
        $normalizedUsername = Str::lower(trim((string) $request->input('username', '')));

        return 'login:' . sha1($normalizedUsername . '|' . (string) $request->ip());
    }
}
