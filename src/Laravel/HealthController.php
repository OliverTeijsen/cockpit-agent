<?php

namespace Oha\CockpitAgent\Laravel;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Oha\CockpitAgent\Agent;
use Oha\CockpitAgent\Endpoint;
use Oha\CockpitAgent\Signature;

class HealthController
{
    public function __invoke(Request $request): Response
    {
        [$status, $headers, $body] = Endpoint::handle(
            [
                'method' => $request->getMethod(),
                'host' => $request->getHost(),
                'path' => (string) parse_url($request->getRequestUri(), PHP_URL_PATH),
                'ip' => $request->ip(),
                'timestamp' => $request->header(Signature::HEADER_TIMESTAMP),
                'nonce' => $request->header(Signature::HEADER_NONCE),
                'signature' => $request->header(Signature::HEADER_SIGNATURE),
            ],
            [
                'secret' => config('cockpit-agent.secret'),
                'nonce_dir' => storage_path('framework/cockpit-agent-nonces'),
                'allowed_ips' => array_filter(array_map('trim', explode(',', (string) config('cockpit-agent.allowed_ips')))),
            ],
            fn () => $this->agent(),
        );

        return new Response($body, $status, $headers);
    }

    private function agent(): Agent
    {
        $app = app();

        return new Agent(
            base_path(),
            [
                'name' => 'laravel',
                'version' => $app->version(),
                'environment' => $app->environment(),
                'debug' => (bool) config('app.debug'),
                'maintenance' => $app->isDownForMaintenance(),
            ],
            [
                'failed_jobs' => function () {
                    $table = config('queue.failed.table', 'failed_jobs');

                    return Schema::hasTable($table) ? DB::table($table)->count() : null;
                },
                'queue_driver' => fn () => config('queue.default'),
                'scheduler_last_run' => function () {
                    $file = storage_path(CockpitAgentServiceProvider::HEARTBEAT_FILE);

                    return is_file($file) ? gmdate('c', filemtime($file)) : null;
                },
                'cache_driver' => fn () => config('cache.default'),
                'config_cached' => fn () => $app->configurationIsCached(),
            ],
            [
                'log_paths' => (array) config('cockpit-agent.log_paths', []),
                'backup_glob' => config('cockpit-agent.backup_glob') ?: $this->spatieBackupGlob(),
            ],
        );
    }

    /**
     * spatie/laravel-backup schrijft standaard naar de local disk; sinds Laravel 11 is dat storage/app/private.
     */
    private function spatieBackupGlob(): ?array
    {
        $name = config('backup.backup.name');

        if (! $name) {
            return null;
        }

        return [
            storage_path('app/'.$name.'/*.zip'),
            storage_path('app/private/'.$name.'/*.zip'),
        ];
    }
}
