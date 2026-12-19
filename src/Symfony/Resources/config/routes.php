<?php

use Oha\CockpitAgent\Symfony\HealthController;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

return function (RoutingConfigurator $routes) {
    $routes->add('cockpit_agent', '/.well-known/cockpit')
        ->controller(HealthController::class)
        ->methods(['GET']);
};
