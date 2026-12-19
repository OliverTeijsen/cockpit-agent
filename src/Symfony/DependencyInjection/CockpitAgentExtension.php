<?php

namespace Oha\CockpitAgent\Symfony\DependencyInjection;

use Oha\CockpitAgent\Symfony\HealthController;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;

class CockpitAgentExtension extends Extension
{
    public function load(array $configs, ContainerBuilder $container): void
    {
        $container->register(HealthController::class, HealthController::class)
            ->setArguments([
                '%kernel.project_dir%',
                '%kernel.environment%',
                '%kernel.debug%',
                '%kernel.logs_dir%',
                '%env(default::COCKPIT_AGENT_SECRET)%',
                '%env(default::COCKPIT_AGENT_BACKUP_GLOB)%',
                '%env(default::COCKPIT_AGENT_ALLOWED_IPS)%',
            ])
            ->addTag('controller.service_arguments')
            ->setPublic(true);
    }
}
