<?php

namespace Oha\CockpitAgent;

/**
 * Framework-onafhankelijke afhandeling van het endpoint.
 * Bij elke weigering een gewone 404: van buitenaf mag niet te zien zijn dat het endpoint bestaat
 * of waarom een verzoek geweigerd werd.
 */
final class Endpoint
{
    private const NOT_FOUND = [404, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store'], 'Not Found'];

    /**
     * @param  array{method: string, host: string, path: string, ip: ?string, timestamp: ?string, nonce: ?string, signature: ?string}  $request
     * @param  array{secret: ?string, nonce_dir: string, allowed_ips?: string[]}  $config
     * @param  callable(): Agent  $agent
     * @return array{0: int, 1: array<string, string>, 2: string}  status, headers, body
     */
    public static function handle(array $request, array $config, callable $agent): array
    {
        if (! Signature::validSecret($config['secret'] ?? null) || strtoupper($request['method']) !== 'GET') {
            return self::NOT_FOUND;
        }

        $allowed = array_filter($config['allowed_ips'] ?? []);

        if ($allowed && ! in_array($request['ip'], $allowed, true)) {
            return self::NOT_FOUND;
        }

        $valid = Signature::verifyRequest(
            $config['secret'],
            $request['signature'],
            'GET',
            $request['host'],
            $request['path'],
            $request['timestamp'],
            $request['nonce'],
        );

        // Pas na een geldige handtekening de nonce claimen, zodat een aanvaller de map niet kan vullen.
        if (! $valid || ! (new NonceStore($config['nonce_dir']))->claim($request['nonce'])) {
            return self::NOT_FOUND;
        }

        $body = json_encode($agent()->report(), JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) ?: '{}';

        return [200, [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex',
            'X-Content-Type-Options' => 'nosniff',
            Signature::HEADER_SIGNATURE => Signature::signResponse($config['secret'], $request['nonce'], $body),
        ], $body];
    }

    /**
     * Voor projecten zonder framework: zet in public/.well-known/cockpit/index.php
     *
     *   require __DIR__.'/../../../vendor/autoload.php';
     *   Oha\CockpitAgent\Endpoint::serve(dirname(__DIR__, 3), getenv('COCKPIT_AGENT_SECRET'));
     */
    public static function serve(string $basePath, string|false|null $secret, array $options = []): void
    {
        [$status, $headers, $body] = self::handle(
            [
                'method' => $_SERVER['REQUEST_METHOD'] ?? 'GET',
                'host' => $_SERVER['HTTP_HOST'] ?? '',
                'path' => (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH),
                'ip' => $_SERVER['REMOTE_ADDR'] ?? null,
                'timestamp' => $_SERVER['HTTP_X_COCKPIT_TIMESTAMP'] ?? null,
                'nonce' => $_SERVER['HTTP_X_COCKPIT_NONCE'] ?? null,
                'signature' => $_SERVER['HTTP_X_COCKPIT_SIGNATURE'] ?? null,
            ],
            [
                'secret' => $secret ?: null,
                'nonce_dir' => $options['nonce_dir'] ?? rtrim($basePath, '/').'/var/cockpit-agent-nonces',
                'allowed_ips' => $options['allowed_ips'] ?? array_map('trim', explode(',', (string) getenv('COCKPIT_AGENT_ALLOWED_IPS'))),
            ],
            fn () => new Agent($basePath, [
                'name' => 'php',
                'version' => null,
                'environment' => $options['environment'] ?? null,
                'debug' => filter_var(ini_get('display_errors'), FILTER_VALIDATE_BOOLEAN),
                'maintenance' => false,
            ], [], $options),
        );

        http_response_code($status);

        foreach ($headers as $name => $value) {
            header($name.': '.$value);
        }

        echo $body;
    }
}
