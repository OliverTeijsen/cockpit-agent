<?php

namespace Oha\CockpitAgent\Collectors;

final class BackupCollector
{
    /**
     * @param  string|string[]|null  $patterns
     */
    public function __construct(private string|array|null $patterns)
    {
    }

    public function collect(): ?array
    {
        $patterns = array_filter((array) $this->patterns);

        if (! $patterns) {
            return null;
        }

        $newest = null;

        foreach ($patterns as $pattern) {
            foreach (glob($pattern) ?: [] as $file) {
                if (is_file($file) && ($newest === null || filemtime($file) > filemtime($newest))) {
                    $newest = $file;
                }
            }
        }

        if (! $newest) {
            return ['found' => false];
        }

        return [
            'found' => true,
            'at' => gmdate('c', filemtime($newest)),
            'size_bytes' => filesize($newest),
        ];
    }
}
