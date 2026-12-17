<?php

namespace App\Providers;

use App\Contracts\PaymentGateway;
use App\Services\SimulatorPaymentGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PaymentGateway::class, SimulatorPaymentGateway::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('customer-login', function (Request $request): array {
            return [
                Limit::perMinute(5)->by('email:'.$this->loginRateLimitKey($request)),
                Limit::perMinute(20)->by('ip:'.($request->ip() ?? 'unknown')),
            ];
        });

        RateLimiter::for('admin-login', function (Request $request): array {
            return [
                Limit::perMinute(5)->by('email:'.$this->loginRateLimitKey($request)),
                Limit::perMinute(20)->by('ip:'.($request->ip() ?? 'unknown')),
            ];
        });

        RateLimiter::for('customer-register', function (Request $request): Limit {
            return Limit::perMinute(3)->by($request->ip() ?? 'unknown');
        });

        RateLimiter::for('stations-list', function (Request $request): Limit {
            return Limit::perMinute(60)->by($request->ip() ?? 'unknown');
        });

        RateLimiter::for('schedule-search', function (Request $request): Limit {
            return Limit::perMinute(30)->by($request->ip() ?? 'unknown');
        });

        RateLimiter::for('schedule-seats', function (Request $request): Limit {
            return Limit::perMinute(30)->by($request->ip() ?? 'unknown');
        });

        RateLimiter::for('booking-read', function (Request $request): Limit {
            return Limit::perMinute(60)->by((string) $request->user()?->getAuthIdentifier());
        });

        RateLimiter::for('booking-write', function (Request $request): Limit {
            return Limit::perMinute(10)->by((string) $request->user()?->getAuthIdentifier());
        });
    }

    private function loginRateLimitKey(Request $request): string
    {
        $email = $request->input('email');
        $normalizedEmail = is_string($email) ? Str::lower(trim($email)) : '';

        return $normalizedEmail.'|'.($request->ip() ?? 'unknown');
    }
}
