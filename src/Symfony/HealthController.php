<?php

namespace Oha\CockpitAgent\Symfony;

use Oha\CockpitAgent\Agent;
use Oha\CockpitAgent\Endpoint;
use Oha\CockpitAgent\Signature;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;

class HealthController
{
    public function __construct(
        private string $projectDir,
        private string $environment,
        private bool $debug,
        private string $logsDir,
        private ?string $secret,
        private ?string $backupGlob,
        private ?string $allowedIps = null,
    ) {
    }

    public function __invoke(Request $request): Response
    {
        [$status, $headers, $body] = Endpoint::handle(
            [
                'method' => $request->getMethod(),
                'host' => $request->getHost(),
                'path' => (string) parse_url($request->getRequestUri(), PHP_URL_PATH),
                'ip' => $request->getClientIp(),
                'timestamp' => $request->headers->get(Signature::HEADER_TIMESTAMP),
                'nonce' => $request->headers->get(Signature::HEADER_NONCE),
                'signature' => $request->headers->get(Signature::HEADER_SIGNATURE),
            ],
            [
                'secret' => $this->secret,
                'nonce_dir' => $this->projectDir.'/var/cockpit-agent-nonces',
                'allowed_ips' => array_filter(array_map('trim', explode(',', (string) $this->allowedIps))),
            ],
            fn () => new Agent(
                $this->projectDir,
                [
                    'name' => class_exists('Shopware\Core\Kernel') ? 'shopware' : 'symfony',
                    'version' => Kernel::VERSION,
                    'environment' => $this->environment,
                    'debug' => $this->debug,
                    'maintenance' => false,
                ],
                [],
                [
                    'log_paths' => [$this->logsDir.'/*.log'],
                    'backup_glob' => $this->backupGlob ?: null,
                ],
            ),
        );

        return new Response($body, $status, $headers);
    }
}
