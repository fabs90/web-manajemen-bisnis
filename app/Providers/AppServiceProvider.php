<?php

namespace App\Providers;

use App\Models\User;
use App\Observers\UserObserver;
use App\Services\TelegramService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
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
        RateLimiter::for('login', function (Request $request) {
            return Limit::perHour(10)->by($request->email.$request->ip())->response(function () {
                return back()->with('error', 'Terlalu banyak percobaan masuk yang salah. Silakan coba lagi dalam beberapa saat.');
            });
        });

        RateLimiter::for('register', function (Request $request) {
            return Limit::perHour(5)->by($request->ip())->response(function (Request $request, array $headers) {
                $ip = (string) $request->ip();
                $email = (string) $request->input('email', '-');

                Log::warning('Registration rate limit exceeded', [
                    'ip' => $ip,
                    'email' => $email,
                    'user_agent' => $request->userAgent(),
                ]);

                return back()
                    ->withInput($request->except('password', 'password_confirmation'))
                    ->with('error', 'Terlalu banyak percobaan pendaftaran. Silakan coba lagi nanti.');
            });
        });

        User::observe(UserObserver::class);

        Queue::failing(function (JobFailed $event): void {
            app(TelegramService::class)->reportFailedJob($event);
        });
    }
}
