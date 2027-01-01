<?php

namespace App;

use App\Extension\AffectationsEnseignementInterface;
use App\Extension\ChampsSerialisesInterface;
use App\Extension\PerimetreAnnuelProviderInterface;
use App\Extension\SuppressionBloqueeInterface;
use App\Notification\NotificationTypeProviderInterface;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\Bundle;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    private const DISTRIBUTION_COMPLETE = 'intranet';

    /** Points d'extension du cœur : un service (cœur ou package) qui implémente l'interface est enregistré seul. */
    private const EXTENSIONS = [
        NotificationTypeProviderInterface::class => 'app.notification_type_provider',
        ChampsSerialisesInterface::class => 'app.champs_serialises',
        AffectationsEnseignementInterface::class => 'app.affectations_enseignement',
        PerimetreAnnuelProviderInterface::class => 'app.perimetre_annuel',
        SuppressionBloqueeInterface::class => 'app.suppression_bloquee',
        \App\Extension\AlerteProviderInterface::class => 'app.alerte_provider',
        \App\Extension\PerimetreGlobalInterface::class => 'app.perimetre_global',
        \App\Recherche\RechercheFournisseurInterface::class => 'app.recherche_fournisseur',
    ];

    /** Application servie : « intranet » (tous les packages) ou un fichier de config/distributions/. */
    public function getDistribution(): string
    {
        $distribution = $_SERVER['APP_DISTRIBUTION'] ?? $_ENV['APP_DISTRIBUTION'] ?? self::DISTRIBUTION_COMPLETE;

        return $distribution === '' ? self::DISTRIBUTION_COMPLETE : $distribution;
    }

    public function getCacheDir(): string
    {
        $dossier = $this->getProjectDir().'/var/cache/';
        if ($this->getDistribution() !== self::DISTRIBUTION_COMPLETE) {
            $dossier .= $this->getDistribution().'/';
        }

        return $dossier.$this->environment;
    }

    private function getBundlesPath(): string
    {
        if ($this->getDistribution() === self::DISTRIBUTION_COMPLETE) {
            return $this->getConfigDir().'/bundles.php';
        }

        $liste = $this->getConfigDir().'/distributions/'.$this->getDistribution().'.php';
        if (!is_file($liste)) {
            throw new \LogicException(sprintf('Distribution inconnue : « %s » (fichier %s absent).', $this->getDistribution(), $liste));
        }

        return $liste;
    }

    private function configureContainer(ContainerConfigurator $container): void
    {
        $config = $this->getConfigDir();
        $container->import($config.'/{packages}/*.{php,yaml}');
        $container->import($config.'/{packages}/'.$this->environment.'/*.{php,yaml}');
        $container->import($config.'/services.yaml');
        $container->import($config.'/{services}_'.$this->environment.'.yaml');
        // Réglages propres à la distribution, qui l'emportent sur les valeurs communes.
        $container->import($config.'/distributions/{'.$this->getDistribution().'}.yaml');
    }

    private function configureRoutes(RoutingConfigurator $routes): void
    {
        $config = $this->getConfigDir();
        $routes->import($config.'/{routes}/'.$this->environment.'/*.{php,yaml}');
        $routes->import($config.'/{routes}/*.{php,yaml}');
        $routes->import($config.'/routes.yaml');

        // Chaque package enregistré expose ses contrôleurs, dans l'ordre de la liste des bundles.
        $packages = \dirname($this->getProjectDir()).'/packages/';
        foreach ($this->getBundles() as $bundle) {
            $controleurs = $bundle->getPath().'/src/Controller';
            if ($bundle instanceof Bundle && str_starts_with($bundle->getPath(), $packages) && is_dir($controleurs)) {
                $routes->import(['path' => $controleurs, 'namespace' => $bundle->getNamespace().'\\Controller'], 'attribute');
            }
        }
    }

    protected function build(ContainerBuilder $container): void
    {
        foreach (self::EXTENSIONS as $interface => $tag) {
            $container->registerForAutoconfiguration($interface)->addTag($tag);
        }

        // Le SDK MCP installe des lecteurs de PHPDoc que Symfony active de lui-même : les types et descriptions de
        // l'API, et la lecture des écritures, changeraient. Le contrat reste fondé sur les types PHP déclarés.
        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                $lecteurs = [
                    'property_info.phpstan_extractor', 'property_info.php_doc_extractor',
                    'api_platform.property_info.phpstan_extractor', 'api_platform.property_info.php_doc_extractor',
                ];
                foreach ($lecteurs as $id) {
                    if ($container->hasDefinition($id)) {
                        $container->removeDefinition($id);
                    }
                }
            }
        }, PassConfig::TYPE_BEFORE_OPTIMIZATION, 100);

        // La reprise de l'intranet V3 alimente aussi les tables de l'intranet : sans ce package, elle n'est pas chargée.
        $container->addCompilerPass(new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                if (isset($container->getParameter('kernel.bundles')['IntranetBundle'])) {
                    return;
                }
                foreach ($container->getDefinitions() as $id => $definition) {
                    // Les définitions dérivées (« .instanceof.… ») portent le nom de la classe dans leur identifiant.
                    $classe = (string) ($definition->getClass() ?? $id);
                    if (preg_match('~(^|\.)App\\\\(Migration\\\\IntranetV3\\\\|Command\\\\(Migrate|Verify)IntranetV3Command)~', $classe.' '.$id) === 1) {
                        $container->removeDefinition($id);
                    }
                }
            }
        }, PassConfig::TYPE_BEFORE_OPTIMIZATION, 100);
    }
}
