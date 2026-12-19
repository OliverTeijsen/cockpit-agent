<?php

namespace Oha\CockpitAgent;

use Oha\CockpitAgent\Collectors\BackupCollector;
use Oha\CockpitAgent\Collectors\DiskCollector;
use Oha\CockpitAgent\Collectors\LogCollector;
use Oha\CockpitAgent\Collectors\PackageCollector;
use Oha\CockpitAgent\Collectors\PhpCollector;
use Throwable;

final class Agent
{
    public const VERSION = '1.1.0';

    /**
     * @param  array{name: string, version: ?string, environment: ?string, debug: bool, maintenance: bool}  $framework
     * @param  array<string, callable(): mixed>  $extra  framework-specifieke metingen
     * @param  array{log_paths?: string[], backup_glob?: string|string[]|null}  $options
     */
    public function __construct(
        private string $basePath,
        private array $framework,
        private array $extra = [],
        private array $options = [],
    ) {
    }

    public function report(): array
    {
        return [
            'agent_version' => self::VERSION,
            'generated_at' => gmdate('c'),
            'php' => $this->safe(fn () => (new PhpCollector())->collect(), []),
            'framework' => $this->framework,
            'packages' => [
                'composer' => $this->safe(fn () => (new PackageCollector($this->basePath))->collect(), []),
                // Sinds 1.1: welke pakketten direct gebruikt worden en welke eigen pakketten zijn.
                'direct' => ['composer' => $this->safe(fn () => (new PackageCollector($this->basePath))->direct(), [])],
                'custom' => ['composer' => $this->safe(fn () => (new PackageCollector($this->basePath))->custom(), [])],
            ],
            'health' => array_merge(
                [
                    'disk' => $this->safe(fn () => (new DiskCollector($this->basePath))->collect()),
                    'log_errors_24h' => $this->safe(fn () => (new LogCollector($this->options['log_paths'] ?? []))->countRecentErrors()),
                    'last_backup' => $this->safe(fn () => (new BackupCollector($this->options['backup_glob'] ?? null))->collect()),
                ],
                array_map(fn (callable $metric) => $this->safe($metric), $this->extra),
            ),
        ];
    }

    // Eén kapotte meting mag nooit het hele rapport of de site breken.
    private function safe(callable $callback, mixed $fallback = null): mixed
    {
        try {
            return $callback();
        } catch (Throwable) {
            return $fallback;
        }
    }
}
