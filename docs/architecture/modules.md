# Modules optionnels (packages/*-bundle)

Le noyau (`back/`, avec Auth et la formation) doit démarrer et fonctionner quand un module n'est pas installé. Un module est actif s'il est déclaré dans `back/config/bundles.php` (scripts `scripts/{activate,deactivate,remove}-bundle.php`).

## Ce que le module déclare lui-même

La classe du bundle étend `App\Bundle\ModuleBundle` (Symfony `AbstractBundle`). Aucun fichier de `back/config/` ne contient de chemin vers `packages/`.

| Besoin | Convention | Prise en charge |
| --- | --- | --- |
| Services | `src/Resources/config/services.yaml` | `ModuleBundle::loadExtension()` |
| Entités Doctrine | `src/Entity`, mapping nommé comme le bundle | `ModuleBundle::prependExtension()` |
| Ressources API Platform | `src/Entity` | découverte automatique d'API Platform |
| Templates | `templates/`, via `@<Module>` | TwigBundle ; `$templatesGlobaux = true` les ajoute aussi à l'espace principal |
| Routes | contrôleurs à attributs de `src/Controller` | `App\Routing\ModuleRouteLoader` (type `modules` dans `config/routes.yaml`) ; surcharger `routes()` pour restreindre |

## Dépendances du noyau vers un module

- **Relations Doctrine** : le noyau garde la propriété (collection nullable, ou objet nullable) et ses accesseurs, sans attribut ORM. Le module déclare le côté inverse dans un écouteur qui étend `App\Doctrine\AssociationsModuleListener` (ex. `IntranetBundle\Doctrine\AssociationsNoyauListener`). Sans le module, la propriété n'est pas mappée et la collection reste vide.
- **Types API Platform / Serializer** : `App\PropertyInfo\TypesModulesAbsentsExtractor` neutralise les types (PHPDoc, adders) qui désignent une classe absente. Sans effet quand le module est installé.
- **Services** : un service du noyau ne reçoit une classe de module qu'en paramètre nullable avec valeur par défaut `null` (ex. `OrganisationController::$parcauto`, `ScolariteMigrator::$resultsWriteContext`). Le reste appartient au module (ex. migrateurs V3 des absences et du prévisionnel).
- **Tests de type** : `instanceof`, `::class` et comparaisons de noms de classe vers un module sont tolérés (pas de chargement de classe).

## Vérification

Contrôle réalisé le 11 décembre 2026 sur une copie du dépôt sans les neuf modules optionnels (Auth seul conservé) : `lint:container`, `doctrine:schema:validate --skip-sync`, `debug:router`, `api:openapi:export`, `cache:warmup` en prod et sérialisation des entités du noyau concernées. À refaire après tout ajout de dépendance du noyau vers un module.
