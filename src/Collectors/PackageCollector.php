<?php

namespace Oha\CockpitAgent\Collectors;

final class PackageCollector
{
    public function __construct(private string $basePath)
    {
    }

    /**
     * Leest wat er echt geïnstalleerd is (vendor/composer/installed.json), zonder dev-pakketten.
     *
     * @return array<string, string>
     */
    public function collect(): array
    {
        $result = [];

        foreach ($this->packages() as $package) {
            $result[$package['name']] = $package['version'];
        }

        ksort($result);

        return $result;
    }

    /**
     * Welke pakketten rechtstreeks in composer.json staan (de rest komt mee als afhankelijkheid).
     *
     * @return list<string>
     */
    public function direct(): array
    {
        $composer = $this->read($this->path('composer.json'));
        $names = array_keys(is_array($composer['require'] ?? null) ? $composer['require'] : []);

        // php, ext-* en lib-* zijn geen pakketten die je kan updaten.
        $names = array_values(array_filter($names, fn ($name) => is_string($name) && str_contains($name, '/')));
        sort($names);

        return $names;
    }

    /**
     * Eigen pakketten: alles wat niet via packagist.org komt (VCS, path, private registry).
     * Geeft per pakket de bron-URL terug, zonder inloggegevens en zonder lokale paden.
     *
     * @return array<string, string>
     */
    public function custom(): array
    {
        $result = [];

        foreach ($this->packages() as $package) {
            $notify = (string) ($package['notification-url'] ?? '');

            if (preg_match('#^https://packagist\.org/#', $notify)) {
                continue;
            }

            $result[$package['name']] = self::publicUrl($package['source']['url'] ?? null)
                ?? self::publicUrl($package['dist']['url'] ?? null)
                ?? '';
        }

        ksort($result);

        return $result;
    }

    /**
     * Alleen https- of git@-adressen, en nooit een token of wachtwoord dat in de URL is meegegeven.
     */
    public static function publicUrl(mixed $url): ?string
    {
        if (! is_string($url) || strlen($url) > 300) {
            return null;
        }

        if (preg_match('#^git@([a-z0-9.-]+):([A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+)$#i', $url, $m)) {
            return 'https://'.strtolower($m[1]).'/'.$m[2];
        }

        $parts = parse_url($url);

        if (($parts['scheme'] ?? null) !== 'https' || empty($parts['host'])) {
            return null;
        }

        // Geen query: die bevat bij private registries vaak een token.
        return 'https://'.strtolower($parts['host']).(isset($parts['port']) ? ':'.$parts['port'] : '').($parts['path'] ?? '');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function packages(): array
    {
        $installed = $this->read($this->path('vendor/composer/installed.json'));

        if ($installed === null) {
            $lock = $this->read($this->path('composer.lock'));

            return $this->valid($lock['packages'] ?? []);
        }

        // Composer 1 had een platte lijst, Composer 2 een object met "packages".
        $dev = array_flip($installed['dev-package-names'] ?? []);

        return array_values(array_filter(
            $this->valid($installed['packages'] ?? $installed),
            fn ($package) => ! isset($dev[$package['name']]),
        ));
    }

    private function valid(mixed $packages): array
    {
        return array_values(array_filter(
            is_array($packages) ? $packages : [],
            fn ($package) => is_array($package) && is_string($package['name'] ?? null) && is_string($package['version'] ?? null),
        ));
    }

    private function path(string $file): string
    {
        return rtrim($this->basePath, '/').'/'.$file;
    }

    private function read(string $path): ?array
    {
        if (! is_file($path)) {
            return null;
        }

        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : null;
    }
}
