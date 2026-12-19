<?php

namespace Oha\CockpitAgent\Collectors;

final class DiskCollector
{
    public function __construct(private string $path)
    {
    }

    public function collect(): ?array
    {
        $free = @disk_free_space($this->path);
        $total = @disk_total_space($this->path);

        // Shared hosting verbergt soms de echte schijf; dan liever niets dan onzin.
        if ($free === false || $total === false || $total <= 0) {
            return null;
        }

        return [
            'free_bytes' => (int) $free,
            'total_bytes' => (int) $total,
            'free_percent' => round($free / $total * 100, 1),
        ];
    }
}
