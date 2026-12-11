<?php

namespace App\Routing;

use App\Bundle\ModuleBundle;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Routing\RouteCollection;

/**
 * Charge les routes des modules actifs (type « modules » dans config/routes.yaml).
 *
 * Seuls les bundles déclarés dans bundles.php sont parcourus : un module absent n'apporte aucune route.
 */
#[AutoconfigureTag('routing.loader')]
final class ModuleRouteLoader extends Loader
{
    public function __construct(private readonly KernelInterface $kernel, ?string $env = null)
    {
        parent::__construct($env);
    }

    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        $routes = new RouteCollection();
        foreach ($this->kernel->getBundles() as $bundle) {
            if (!$bundle instanceof ModuleBundle) {
                continue;
            }
            foreach ($bundle->routes() as $ressource) {
                $routes->addCollection($this->import($ressource, 'attribute'));
            }
        }

        return $routes;
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return 'modules' === $type;
    }
}
