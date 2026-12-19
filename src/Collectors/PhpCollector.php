<?php

namespace Oha\CockpitAgent\Collectors;

final class PhpCollector
{
    public function collect(): array
    {
        return [
            'version' => PHP_VERSION,
            'sapi' => PHP_SAPI,
            'memory_limit' => ini_get('memory_limit') ?: null,
            'max_execution_time' => (int) ini_get('max_execution_time'),
            'opcache' => function_exists('opcache_get_status') && (bool) @opcache_get_status(false),
            'display_errors' => filter_var(ini_get('display_errors'), FILTER_VALIDATE_BOOLEAN),
            'extensions' => array_values(array_map('strtolower', get_loaded_extensions())),
        ];
    }
}
