<?php

namespace App\Providers;

use App\Contracts\ImageOptimizer;
use App\Services\Images\WebpImageOptimizer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // The rest of the application depends on the ImageOptimizer contract
        // only, so the output format can be swapped in this one place.
        $this->app->bind(ImageOptimizer::class, WebpImageOptimizer::class);

        $this->app->when(WebpImageOptimizer::class)
            ->needs('$quality')
            ->giveConfig('uploads.optimization.webp_quality');
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Slows down password guessing and mass registration.
        RateLimiter::for('auth', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(
            config()->integer('uploads.per_minute'),
        )->by($request->user()?->getAuthIdentifier() ?? $request->ip()));
    }
}
