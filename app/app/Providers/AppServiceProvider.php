<?php

namespace App\Providers;

use App\Models\User;
use App\Services\AuditEvents;
use App\Services\InstanceTimezone;
use App\Support\Rbac;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\ScheduleInterruptCommand;
use Illuminate\Console\Scheduling\SchedulePauseCommand;
use Illuminate\Console\Scheduling\ScheduleResumeCommand;
use Illuminate\Console\Scheduling\ScheduleRunCommand;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $recoveredKeyFile = storage_path('app/private/recovery/APP_KEY.override');
        if (is_file($recoveredKeyFile) && ! is_link($recoveredKeyFile)) {
            $contents = @file_get_contents($recoveredKeyFile);
            if (is_string($contents) && preg_match('/\AAPP_KEY=(base64:[A-Za-z0-9+\/]{43}=)\n?\z/D', $contents, $matches)) {
                config()->set('app.key', $matches[1]);
            }
        }
        // Singleton so InstanceTimezone::get()'s per-instance cache (see that
        // class) is shared across the whole request instead of a fresh
        // (fresh-query) instance on every resolution — that was the actual
        // N+1. In production this is safe because each php-fpm request boots
        // a brand new container; a test that simulates two separate requests
        // in one test method must explicitly forget the bound instance
        // between them (see DashboardTimezoneTest) — scoped() would only do
        // that automatically under Octane, which this app doesn't use.
        $this->app->singleton(InstanceTimezone::class);
        $this->app->when([
            ScheduleRunCommand::class, SchedulePauseCommand::class,
            ScheduleResumeCommand::class, ScheduleInterruptCommand::class,
        ])->needs(Repository::class)->give(fn () => $this->app->make('cache')->store('database'));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::defaultView('pagination.default');

        foreach (Rbac::PERMISSIONS as $permission) {
            Gate::define($permission, fn (User $user) => $user->hasPermission($permission));
        }

        RateLimiter::for('login', function ($request) {
            $identifier = mb_strtolower(trim((string) $request->input('email')));
            $identifierHash = hash('sha256', $identifier);
            $onThrottle = function () use ($request) {
                app(AuditEvents::class)->record('auth.login_throttled', 'user', null,
                    mb_substr(trim((string) $request->input('email')), 0, 255), 'denied', [], null, $request->ip());

                return back()->withErrors(['email' => 'Muitas tentativas. Aguarde alguns minutos antes de tentar novamente.'])
                    ->onlyInput('email');
            };

            return [
                Limit::perMinute(5)->by('ip-account:'.$identifierHash.'|'.$request->ip())->response($onThrottle),
                Limit::perMinutes(5, 20)->by('account:'.$identifierHash)->response($onThrottle),
            ];
        });
        RateLimiter::for('mikrotik-ftp-integrate', fn ($request) => Limit::perMinutes(10, 3)
            ->by('integrate:'.($request->user()?->id ?? $request->ip()).':'.(data_get($request->route('ftpAccount'), 'id') ?? $request->route('ftpAccount'))));
        RateLimiter::for('mikrotik-ftp-status', fn ($request) => Limit::perMinute(30)
            ->by('status:'.($request->user()?->id ?? $request->ip()).':'.(data_get($request->route('ftpAccount'), 'id') ?? $request->route('ftpAccount'))));
        RateLimiter::for('integration-api', fn ($request) => [
            Limit::perMinute(30)->by('integration-ip:'.$request->ip()),
            Limit::perMinute(120)->by('integration-token:'.hash('sha256', (string) $request->bearerToken())),
        ]);
        RateLimiter::for('integration-artifact-download', fn ($request) => Limit::perMinute(10)
            ->by('integration-artifact-token:'.hash('sha256', (string) $request->bearerToken())));
    }
}
