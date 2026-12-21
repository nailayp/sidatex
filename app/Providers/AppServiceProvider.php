<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Pastikan Laravel Boost (termasuk /_boost/browser-logs) tidak pernah aktif di luar environment local.
        if (! $this->app->environment('local')) {
            config([
                'boost.enabled' => false,
                'boost.browser_logs_watcher' => false,
            ]);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (! $this->app->environment('local')) {
            config([
                'boost.enabled' => false,
                'boost.browser_logs_watcher' => false,
            ]);
        }

        RateLimiter::for('login', function (Request $request): Limit {
            $usernameKey = Str::lower(trim((string) $request->input('username', '')));
            $identifier = sha1($usernameKey . '|' . (string) $request->ip());

            return Limit::perMinute(5)->by($identifier);
        });

        Gate::define('manage-data', fn (User $user): bool => $user->canManageData());
        Gate::define('view-private-data', fn (User $user): bool => $user->canViewPrivateData());
        Gate::define('manage-comments', fn (User $user): bool => $user->canManageComments());
        Gate::define('view-activity-logs', fn (User $user): bool => $user->isSuperAdmin());

        View::composer('layouts.app', function ($view): void {
            $user = Auth::user();
            if (!$user instanceof User || !$user->isSuperAdmin()) {
                $view->with('sidebarTotalTrash', 0);
                return;
            }

            try {
                $totalTrash = DB::table('trash')->whereNull('restored_at')->count();
                $view->with('sidebarTotalTrash', $totalTrash);
            } catch (\Throwable $e) {
                $view->with('sidebarTotalTrash', 0);
            }
        });
    }
}
