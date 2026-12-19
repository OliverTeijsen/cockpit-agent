<?php

namespace Oha\CockpitAgent\Symfony;

use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Registreer in config/bundles.php en importeer de route:
 *
 *   # config/routes/cockpit_agent.yaml
 *   cockpit_agent:
 *       resource: '@CockpitAgentBundle/Resources/config/routes.php'
 */
class CockpitAgentBundle extends Bundle
{
}
