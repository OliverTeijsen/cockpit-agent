<?php

namespace Oha\CockpitAgent\Collectors;

final class LogCollector
{
    // Alleen het einde van grote logbestanden lezen, zodat een request nooit traag wordt.
    private const MAX_BYTES = 2_000_000;

    /**
     * @param  string[]  $patterns  glob-patronen, bv. storage/logs/*.log
     */
    public function __construct(private array $patterns)
    {
    }

    public function countRecentErrors(?int $now = null): ?int
    {
        $now ??= time();
        $since = $now - 86400;
        $files = [];

        foreach ($this->patterns as $pattern) {
            foreach (glob($pattern) ?: [] as $file) {
                if (is_file($file) && filemtime($file) >= $since) {
                    $files[] = $file;
                }
            }
        }

        if (! $files) {
            return $this->patterns ? 0 : null;
        }

        $count = 0;

        foreach (array_unique($files) as $file) {
            $count += $this->countInFile($file, $since);
        }

        return $count;
    }

    private function countInFile(string $file, int $since): int
    {
        $size = filesize($file);
        $handle = fopen($file, 'rb');

        if (! $handle) {
            return 0;
        }

        if ($size > self::MAX_BYTES) {
            fseek($handle, -self::MAX_BYTES, SEEK_END);
            fgets($handle);
        }

        $count = 0;

        while (($line = fgets($handle)) !== false) {
            // Laravel/Monolog: [2026-12-19 14:02:11] production.ERROR: ...
            // Symfony/Monolog: [2026-12-19T14:02:11.123+01:00] request.CRITICAL: ...
            if (! preg_match('/^\[(\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2})[^\]]*\]\s+[\w-]+\.(ERROR|CRITICAL|ALERT|EMERGENCY):/', $line, $m)) {
                continue;
            }

            $time = strtotime(str_replace('T', ' ', $m[1]));

            if ($time !== false && $time >= $since) {
                $count++;
            }
        }

        fclose($handle);

        return $count;
    }
}
