<?php

namespace Oha\CockpitAgent\Laravel;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class CockpitAgentServiceProvider extends ServiceProvider
{
    public const HEARTBEAT_FILE = 'framework/cockpit-agent-heartbeat';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../../config/cockpit-agent.php', 'cockpit-agent');
    }

    public function boot(): void
    {
        $this->publishes([__DIR__.'/../../config/cockpit-agent.php' => config_path('cockpit-agent.php')], 'cockpit-agent');

        // Geen web-middleware: geen sessie, geen cookies, geen CSRF voor een machine-endpoint.
        if (! $this->app->routesAreCached()) {
            Route::get(config('cockpit-agent.path'), HealthController::class)->name('cockpit-agent');
        }

        if (config('cockpit-agent.heartbeat') && config('cockpit-agent.secret')) {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->call(fn () => @touch(storage_path(self::HEARTBEAT_FILE)))
                    ->everyMinute()
                    ->name('cockpit-agent-heartbeat');
            });
        }
    }
}
