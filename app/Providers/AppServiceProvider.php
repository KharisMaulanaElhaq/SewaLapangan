<?php

namespace App\Providers;

use App\Models\NotificationLog;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('admin', fn (User $user) => $user->isAdmin() && $user->isActive());
        Gate::define('pengelola', fn (User $user) => $user->isPengelola() && $user->isActive());
        Gate::define('penyewa', fn (User $user) => $user->isPenyewa() && $user->isActive());

        Gate::define('manage-venue', function (User $user, Venue $venue) {
            return ($user->isAdmin() || ($user->isPengelola() && $venue->owner_id === $user->id)) && $user->isActive();
        });

        $this->configureRateLimiting();
        $this->configureNavbarNotifications();
    }

    /**
     * Share recent notifications and unread count with the app layout navbar.
     */
    protected function configureNavbarNotifications(): void
    {
        View::composer('layouts.app', function ($view): void {
            if (! Auth::check()) {
                $view->with([
                    'navUnreadCount' => 0,
                    'navNotifications' => collect(),
                ]);

                return;
            }

            $userId = Auth::id();
            $navUnreadCount = NotificationLog::query()
                ->where('user_id', $userId)
                ->unread()
                ->count();

            $navNotifications = NotificationLog::query()
                ->where('user_id', $userId)
                ->latest('id')
                ->limit(8)
                ->get();

            $view->with([
                'navUnreadCount' => $navUnreadCount,
                'navNotifications' => $navNotifications,
            ]);
        });
    }

    /**
     * Configure granular API rate limiters (OWASP API Security / M4).
     */
    protected function configureRateLimiting(): void
    {
        $rateLimitResponse = function (Request $request, array $headers) {
            return response()->json([
                'status' => 'error',
                'code' => 'RATE_LIMIT_EXCEEDED',
                'message' => 'Terlalu banyak permintaan. Silakan coba lagi beberapa saat lagi.',
            ], 429, $headers);
        };

        RateLimiter::for('auth-strict', function (Request $request) use ($rateLimitResponse) {
            return Limit::perMinute(5)
                ->by($request->ip())
                ->response($rateLimitResponse);
        });

        RateLimiter::for('booking-action', function (Request $request) use ($rateLimitResponse) {
            return Limit::perMinute(15)
                ->by($request->user()?->id ?: $request->ip())
                ->response($rateLimitResponse);
        });

        RateLimiter::for('api-public', function (Request $request) use ($rateLimitResponse) {
            return Limit::perMinute(60)
                ->by($request->user()?->id ?: $request->ip())
                ->response($rateLimitResponse);
        });
    }
}
