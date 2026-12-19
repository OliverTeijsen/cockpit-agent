<?php

return [

    // Hetzelfde geheim als bij de site in de Cockpit. Leeg = endpoint uitgeschakeld.
    'secret' => env('COCKPIT_AGENT_SECRET'),

    'path' => env('COCKPIT_AGENT_PATH', '.well-known/cockpit'),

    // Optioneel: komma-gescheiden IP's van de Cockpit. Extra slot bovenop de handtekening.
    'allowed_ips' => env('COCKPIT_AGENT_ALLOWED_IPS'),

    // Raakt elke minuut een bestandje aan via de scheduler, zodat de Cockpit ziet of schedule:run nog draait.
    'heartbeat' => env('COCKPIT_AGENT_HEARTBEAT', true),

    'log_paths' => [
        storage_path('logs/*.log'),
    ],

    // Null = automatisch: spatie/laravel-backup wordt herkend als het geïnstalleerd is.
    'backup_glob' => env('COCKPIT_AGENT_BACKUP_GLOB'),
];
