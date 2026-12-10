<?php

namespace App\Providers;

use App\Models\Admin;
use App\Services\FeeCalculator;
use App\Services\Gateway\GatewayClient;
use App\Services\Gateway\PaystackClient;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(GatewayClient::class, PaystackClient::class);
        $this->app->singleton(FeeCalculator::class, fn () => FeeCalculator::fromConfig());
    }

    public function boot(): void
    {
        // Render ends HTTPS at its proxy, so build every link and form URL as https in production.
        if ($this->app->environment('production')) {
            URL::forceScheme('https');
        }

        // Receipts and reports show Nigerian local time (WAT), not UTC.
        config(['app.timezone' => config('fees.timezone')]);
        date_default_timezone_set(config('fees.timezone'));

        // Reset links point at the right guard's page.
        ResetPassword::createUrlUsing(function (object $notifiable, string $token) {
            $route = $notifiable instanceof Admin ? 'admin.password.reset' : 'password.reset';

            return route($route, [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]);
        });

        RateLimiter::for('login', function (Request $request) {
            $who = strtolower((string) ($request->input('login') ?? $request->input('reg_no') ?? $request->input('email')));

            return [
                Limit::perMinute(20)->by($request->ip()),
                Limit::perMinute(5)->by($who.'|'.$request->ip()),
            ];
        });

        // Activation is the sensitive one: reg numbers are guessable, so the phone number is the
        // real secret. The per-reg-no hourly cap keeps brute-forcing a phone number infeasible
        // even from many IP addresses (the trade-off: someone can lock a victim out for an hour).
        RateLimiter::for('activate', function (Request $request) {
            $regNo = strtoupper(preg_replace('/\s+/', '', (string) $request->input('reg_no')));

            return [
                Limit::perMinute(10)->by($request->ip()),
                Limit::perHour(10)->by('activate:'.$regNo),
            ];
        });

        // Public receipt verification: 30 checks a minute per address.
        RateLimiter::for('verify', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));

        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));
    }
}
