<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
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
        Paginator::useBootstrapFive();

        Auth::viaRequest('mobile-token', function (Request $request): ?User {
            $token = $request->bearerToken();
            if (! is_string($token) || ! preg_match('/^[a-zA-Z0-9]{80}$/D', $token)) {
                return null;
            }

            return User::query()->where('mobile_token_hash', hash('sha256', $token))
                ->where('mobile_token_expires_at', '>', now())
                ->where('estado', 'activo')->first();
        });

        RateLimiter::for('mobile-api', fn (Request $request): Limit => Limit::perMinute(120)
            ->by((string) ($request->user()?->id ?? $request->ip())));

        RateLimiter::for('login', function (Request $request): Limit {
            $email = Str::transliterate(Str::lower($request->string('email')->toString()));

            return Limit::perMinute(5)->by($email.'|'.$request->ip());
        });
    }
}
