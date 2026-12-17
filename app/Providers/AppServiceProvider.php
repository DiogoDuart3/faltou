<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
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
        // TLS terminates at the proxy. Discovery URLs must use the public scheme.
        if (parse_url(config('app.url'), PHP_URL_SCHEME) === 'https') {
            URL::forceScheme('https');
        }

        RateLimiter::for('reports', function (Request $request): Limit {
            return Limit::perMinutes(5, 1)->by($request->ip());
        });

        RateLimiter::for('comments', function (Request $request): Limit {
            return Limit::perMinutes(3, 3)->by($request->ip());
        });
    }
}
