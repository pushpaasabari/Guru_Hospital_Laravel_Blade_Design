<?php

namespace App\Providers;

use App\Services\DatabaseBackupService;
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
        RateLimiter::for('email-otp-send', function (Request $request) {
            $key = $request->user()?->id ? 'user:' . $request->user()->id : 'ip:' . $request->ip();

            return Limit::perMinutes(5, 25)->by($key);
        });

        RateLimiter::for('password-security-action', function (Request $request) {
            $key = $request->user()?->id ? 'user:' . $request->user()->id : 'ip:' . $request->ip();

            return Limit::perMinutes(5, 30)->by($key);
        });

        RateLimiter::for('forgot-password-otp', function (Request $request) {
            return Limit::perMinutes(5, 15)->by('forgot-ip:' . $request->ip());
        });

        RateLimiter::for('login', function (Request $request) {
            $email = mb_strtolower(trim((string) $request->input('email')), 'UTF-8');

            return Limit::perMinute(5)->by('login:' . $email . '|' . $request->ip());
        });

        RateLimiter::for('audit-events', function (Request $request) {
            $key = $request->user()?->id ? 'user:' . $request->user()->id : 'ip:' . $request->ip();

            return Limit::perMinute(180)->by('audit-events:' . $key);
        });

        RateLimiter::for('chat-send', function (Request $request) {
            $key = $request->user()?->id ? 'user:' . $request->user()->id : 'ip:' . $request->ip();

            return Limit::perMinute(60)->by('chat-send:' . $key);
        });

        // Opportunistic post-response backup catch-up when shared hosting lacks a 1-minute OS cron.
        $this->app->terminating(function (): void {
            if ($this->app->runningInConsole() || $this->app->runningUnitTests() || !$this->app->bound('request')) {
                return;
            }

            $request = request();
            if (
                !$request->isMethod('GET')
                || $request->user() === null
                || $request->header('X-Inertia-Partial-Data')
                || $request->is('chat/unread-count', 'whatsapp/bridge/*', 'audit-logs/*', 'backups*', 'up')
            ) {
                return;
            }

            app(DatabaseBackupService::class)->handleWebRequestCatchup();
        });
    }
}
