<?php

namespace App\Bundle;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Base des modules UniServices (packages/*-bundle).
 *
 * Un module déclare lui-même tout ce dont il a besoin : services, mapping Doctrine, templates et routes. Le noyau
 * (back/config) ne contient plus aucun chemin vers packages/ : retirer un module de bundles.php suffit pour que
 * le noyau démarre sans lui.
 *
 * Conventions (racine du module = dossier qui contient src/) :
 * - services : src/Resources/config/services.yaml ;
 * - entités : src/Entity (mapping par attributs, nom de mapping = nom du bundle) ;
 * - templates : templates/, accessibles via @<Nom> (enregistrement automatique de TwigBundle), et en plus dans
 *   l'espace de noms principal si $templatesGlobaux vaut true ;
 * - routes : contrôleurs à attributs de src/Controller, chargés par App\Routing\ModuleRouteLoader.
 *   API Platform découvre seul les ressources de src/Entity.
 */
abstract class ModuleBundle extends AbstractBundle
{
    /** Ajoute templates/ à l'espace de noms Twig principal (templates appelés sans @Module). */
    protected bool $templatesGlobaux = false;

    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $services = $this->getPath().'/src/Resources/config/services.yaml';
        if (is_file($services)) {
            $container->import($services);
        }
    }

    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $entites = $this->getPath().'/src/Entity';
        if (is_dir($entites)) {
            $builder->prependExtensionConfig('doctrine', ['orm' => ['entity_managers' => ['default' => ['mappings' => [
                $this->getName() => [
                    'type' => 'attribute',
                    'is_bundle' => false,
                    'dir' => $entites,
                    'prefix' => $this->getNamespace().'\\Entity',
                    'alias' => preg_replace('/Bundle$/', '', $this->getName()),
                ],
            ]]]]]);
        }

        $templates = $this->getPath().'/templates';
        if ($this->templatesGlobaux && is_dir($templates)) {
            $builder->prependExtensionConfig('twig', ['paths' => [$templates => null]]);
        }
    }

    /**
     * Ressources de routes du module, importées avec le type « attribute ».
     *
     * @return list<string|array{path: string, namespace: string}>
     */
    public function routes(): array
    {
        $controleurs = $this->getPath().'/src/Controller';

        return is_dir($controleurs) ? [['path' => $controleurs, 'namespace' => $this->getNamespace().'\\Controller']] : [];
    }
}
