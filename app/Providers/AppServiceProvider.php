<?php

namespace App\Providers;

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
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $passwordRecoveryLimits = static function (Request $request, int $emailAttempts): array {
            $email = $request->input('email');
            $normalizedEmail = is_string($email) ? Str::lower(trim($email)) : '';
            $emailIpKey = hash('sha256', $normalizedEmail.'|'.$request->ip());

            return [
                Limit::perMinute(10)->by('ip:'.$request->ip()),
                Limit::perMinute($emailAttempts)->by('email-ip:'.$emailIpKey),
            ];
        };

        RateLimiter::for('password-reset-email', fn (Request $request) => $passwordRecoveryLimits($request, 3));
        RateLimiter::for('password-reset', fn (Request $request) => $passwordRecoveryLimits($request, 5));
    }
}
