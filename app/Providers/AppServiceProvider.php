<?php

namespace App\Providers;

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
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('review-submissions', function (Request $request) {
            return Limit::perMinute(10)->by($request->ip());
        });

        RateLimiter::for('panel-login', function (Request $request): array {
            $input = $request->input('email');
            $email = is_string($input) ? strtolower(trim($input)) : '';

            return [
                Limit::perMinute(5)->by('email-ip:'.hash('sha256', $email).'|'.$request->ip()),
                Limit::perMinute(30)->by($request->ip()),
            ];
        });

        RateLimiter::for('inquiry-drafts', function (Request $request): Limit {
            return Limit::perMinute(6)->by($request->user()->getAuthIdentifier());
        });

        RateLimiter::for('post-inquiries', function (Request $request): array {
            $input = $request->input('customer_email');
            $email = is_string($input) ? strtolower(trim($input)) : '';

            return [
                Limit::perMinute(10)->by('email-ip:'.hash('sha256', $email).'|'.$request->ip()),
                Limit::perMinute(30)->by($request->ip()),
            ];
        });
    }
}
