<?php

namespace App\Providers;

use App\Listeners\SendTelegramAuthNotification;
use App\Models\User;
use App\Observers\UserObserver;
use App\Services\TelegramService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Event;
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
            return Limit::perMinute(5)->by($request->email.$request->ip())->response(function () {
                return back()->with('error', 'Terlalu banyak percobaan masuk yang salah. Silakan coba lagi dalam beberapa saat.');
            });
        });

        Event::subscribe(SendTelegramAuthNotification::class);
        User::observe(UserObserver::class);

        Queue::failing(function (JobFailed $event): void {
            app(TelegramService::class)->reportFailedJob($event);
        });
    }
}
