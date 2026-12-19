<?php

namespace Oha\CockpitAgent\Tests;

use Oha\CockpitAgent\Agent;
use Oha\CockpitAgent\Collectors\BackupCollector;
use Oha\CockpitAgent\Collectors\LogCollector;
use Oha\CockpitAgent\Collectors\PackageCollector;
use Oha\CockpitAgent\Endpoint;
use Oha\CockpitAgent\NonceStore;
use Oha\CockpitAgent\Signature;
use PHPUnit\Framework\TestCase;

class AgentTest extends TestCase
{
    private const SECRET = 'test-geheim-van-minstens-tweeendertig-tekens';

    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/cockpit-agent-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/vendor/composer', 0777, true);
        mkdir($this->dir.'/logs');
        mkdir($this->dir.'/backups');
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->dir));
    }

    /**
     * Vaste testvector: de Cockpit test exact dezelfde waarde, zodat beide kanten gegarandeerd hetzelfde rekenen.
     */
    public function test_signature_matches_shared_test_vector(): void
    {
        // Onafhankelijk nagerekend met Python hmac. De Cockpit test exact dezelfde waarde.
        $this->assertSame(
            'v1=4995e9c51864b7802678bf81a050aab4eef0fc6846f33585f446334c8d68e49b',
            Signature::signRequest(self::SECRET, 'GET', 'Shop.Example:443', '/.well-known/cockpit', '1800000000', str_repeat('a', 32)),
        );
    }

    public function test_request_signature_is_bound_to_method_host_path_body_and_time(): void
    {
        $now = 1_800_000_000;
        $nonce = Signature::newNonce();
        $sig = Signature::signRequest(self::SECRET, 'GET', 'shop.example', '/.well-known/cockpit', (string) $now, $nonce);

        $this->assertTrue(Signature::verifyRequest(self::SECRET, $sig, 'GET', 'SHOP.example:443', '/.well-known/cockpit', (string) $now, $nonce, '', $now + 10));
        $this->assertFalse(Signature::verifyRequest(self::SECRET, $sig, 'POST', 'shop.example', '/.well-known/cockpit', (string) $now, $nonce, '', $now), 'andere methode');
        $this->assertFalse(Signature::verifyRequest(self::SECRET, $sig, 'GET', 'andere.example', '/.well-known/cockpit', (string) $now, $nonce, '', $now), 'andere host');
        $this->assertFalse(Signature::verifyRequest(self::SECRET, $sig, 'GET', 'shop.example', '/admin', (string) $now, $nonce, '', $now), 'ander pad');
        $this->assertFalse(Signature::verifyRequest(self::SECRET, $sig, 'GET', 'shop.example', '/.well-known/cockpit', (string) $now, $nonce, 'body', $now), 'andere body');
        $this->assertFalse(Signature::verifyRequest(self::SECRET, $sig, 'GET', 'shop.example', '/.well-known/cockpit', (string) $now, $nonce, '', $now + 301), 'te oud');
        $this->assertFalse(Signature::verifyRequest(self::SECRET, $sig, 'GET', 'shop.example', '/.well-known/cockpit', (string) $now, Signature::newNonce(), '', $now), 'andere nonce');
        $this->assertFalse(Signature::verifyRequest('te-kort', Signature::signRequest('te-kort', 'GET', 'shop.example', '/', (string) $now, $nonce), 'GET', 'shop.example', '/', (string) $now, $nonce, '', $now), 'zwak geheim');
        $this->assertFalse(Signature::verifyRequest(self::SECRET, $sig, 'GET', 'shop.example', '/.well-known/cockpit', '12abc', $nonce, '', $now), 'ongeldige tijd');
    }

    public function test_response_signature_is_bound_to_nonce_and_body(): void
    {
        $nonce = Signature::newNonce();
        $sig = Signature::signResponse(self::SECRET, $nonce, '{"ok":true}');

        $this->assertTrue(Signature::verifyResponse(self::SECRET, $sig, $nonce, '{"ok":true}'));
        $this->assertFalse(Signature::verifyResponse(self::SECRET, $sig, $nonce, '{"ok":false}'));
        $this->assertFalse(Signature::verifyResponse(self::SECRET, $sig, Signature::newNonce(), '{"ok":true}'));
    }

    public function test_nonce_can_only_be_used_once(): void
    {
        $store = new NonceStore($this->dir.'/nonces');
        $nonce = Signature::newNonce();

        $this->assertTrue($store->claim($nonce));
        $this->assertFalse($store->claim($nonce));
        $this->assertFalse($store->claim('../../etc/passwd'), 'padmanipulatie');
        $this->assertSame('700', substr(sprintf('%o', fileperms($this->dir.'/nonces')), -3));
    }

    public function test_packages_come_from_installed_json_without_dev_packages(): void
    {
        file_put_contents($this->dir.'/vendor/composer/installed.json', json_encode([
            'packages' => [
                ['name' => 'laravel/framework', 'version' => 'v13.4.0'],
                ['name' => 'phpunit/phpunit', 'version' => '11.5.0'],
            ],
            'dev-package-names' => ['phpunit/phpunit'],
        ]));

        $this->assertSame(['laravel/framework' => 'v13.4.0'], (new PackageCollector($this->dir))->collect());
    }

    public function test_direct_and_custom_packages_are_reported_without_credentials(): void
    {
        file_put_contents($this->dir.'/composer.json', json_encode([
            'require' => ['php' => '^8.3', 'ext-json' => '*', 'laravel/framework' => '^13.0', 'oha/forms' => '^2.0'],
        ]));
        file_put_contents($this->dir.'/vendor/composer/installed.json', json_encode([
            'packages' => [
                ['name' => 'laravel/framework', 'version' => 'v13.4.0', 'notification-url' => 'https://packagist.org/downloads/', 'source' => ['url' => 'https://github.com/laravel/framework.git']],
                ['name' => 'oha/forms', 'version' => 'v2.1.0', 'source' => ['url' => 'https://x-access-token:ghp_geheim@github.com/oha/forms.git']],
                ['name' => 'oha/ssh', 'version' => 'v1.0.0', 'source' => ['url' => 'git@github.com:oha/ssh.git']],
                ['name' => 'oha/local', 'version' => 'dev-main', 'dist' => ['type' => 'path', 'url' => '../packages/local']],
                ['name' => 'oha/private', 'version' => '3.0.0', 'notification-url' => 'https://repo.packagist.com/oha/downloads/', 'dist' => ['url' => 'https://repo.packagist.com/oha/dists/x.zip?token=geheim']],
            ],
        ]));

        $collector = new PackageCollector($this->dir);

        $this->assertSame(['laravel/framework', 'oha/forms'], $collector->direct());
        $this->assertSame([
            'oha/forms' => 'https://github.com/oha/forms.git',
            'oha/local' => '',
            'oha/private' => 'https://repo.packagist.com/oha/dists/x.zip',
            'oha/ssh' => 'https://github.com/oha/ssh.git',
        ], $collector->custom());
        $this->assertStringNotContainsString('geheim', json_encode((new Agent($this->dir, ['name' => 'laravel', 'version' => null, 'environment' => null, 'debug' => false, 'maintenance' => false]))->report()));
    }

    public function test_only_recent_errors_are_counted(): void
    {
        $now = strtotime('2026-12-19 15:00:00');
        file_put_contents($this->dir.'/logs/laravel.log', implode("\n", [
            '[2026-12-17 10:00:00] production.ERROR: te oud',
            '[2026-12-19 09:00:00] production.ERROR: telt',
            '[2026-12-19 09:01:00] production.INFO: telt niet',
            '[2026-12-19T10:00:00.123+01:00] request.CRITICAL: telt (symfony)',
            '#0 /var/www/stacktrace-regel.php(12)',
        ]));
        touch($this->dir.'/logs/laravel.log', $now);

        $this->assertSame(2, (new LogCollector([$this->dir.'/logs/*.log']))->countRecentErrors($now));
        $this->assertNull((new LogCollector([]))->countRecentErrors($now));
    }

    public function test_newest_backup_is_reported(): void
    {
        file_put_contents($this->dir.'/backups/a.zip', 'oud');
        touch($this->dir.'/backups/a.zip', time() - 7200);
        file_put_contents($this->dir.'/backups/b.zip', 'nieuwer');

        $backup = (new BackupCollector([$this->dir.'/backups/*.zip', $this->dir.'/bestaat-niet/*.zip']))->collect();

        $this->assertTrue($backup['found']);
        $this->assertSame(7, $backup['size_bytes']);
        $this->assertSame(['found' => false], (new BackupCollector($this->dir.'/leeg/*.zip'))->collect());
    }

    public function test_endpoint_rejects_everything_except_a_fresh_valid_signed_get(): void
    {
        $config = ['secret' => self::SECRET, 'nonce_dir' => $this->dir.'/nonces'];
        $agent = fn () => new Agent($this->dir, ['name' => 'php', 'version' => null, 'environment' => 'production', 'debug' => false, 'maintenance' => false], [
            'kapot' => fn () => throw new \RuntimeException('mag het rapport niet breken'),
        ]);
        $request = function (array $overrides = []) {
            $nonce = $overrides['nonce'] ?? Signature::newNonce();
            $ts = (string) time();

            return [...[
                'method' => 'GET', 'host' => 'shop.example', 'path' => '/.well-known/cockpit', 'ip' => '203.0.113.5',
                'timestamp' => $ts, 'nonce' => $nonce,
                'signature' => Signature::signRequest(self::SECRET, 'GET', 'shop.example', '/.well-known/cockpit', $ts, $nonce),
            ], ...$overrides];
        };

        $this->assertSame(404, Endpoint::handle($request(['signature' => 'v1=fout']), $config, $agent)[0]);
        $this->assertSame(404, Endpoint::handle($request(['method' => 'POST']), $config, $agent)[0]);
        $this->assertSame(404, Endpoint::handle($request(), ['secret' => null, 'nonce_dir' => $this->dir.'/n'], $agent)[0], 'zonder geheim uit');
        $this->assertSame(404, Endpoint::handle($request(), [...$config, 'allowed_ips' => ['198.51.100.1']], $agent)[0], 'IP niet toegelaten');

        $valid = $request();
        [$status, $headers, $body] = Endpoint::handle($valid, $config, $agent);
        $report = json_decode($body, true);

        $this->assertSame(200, $status);
        $this->assertSame('no-store, private', $headers['Cache-Control']);
        $this->assertTrue(Signature::verifyResponse(self::SECRET, $headers[Signature::HEADER_SIGNATURE], $valid['nonce'], $body));
        $this->assertSame(PHP_VERSION, $report['php']['version']);
        $this->assertNull($report['health']['kapot']);

        $this->assertSame(404, Endpoint::handle($valid, $config, $agent)[0], 'replay van exact hetzelfde verzoek');
    }
}
