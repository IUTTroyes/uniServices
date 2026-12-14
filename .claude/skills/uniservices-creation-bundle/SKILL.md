---
name: uniservices-creation-bundle
description: Créer et raccorder un bundle Symfony/Vue UniServices avec le générateur du dépôt, ses permissions, son manifest et ses tests.
---

# Créer un bundle UniServices

Lire les AGENTS.md racine et packages ainsi que ruleset.md. Tous les chemins ci-dessous partent de la racine du dépôt.

1. Définir le domaine, son périmètre (instance/établissement/service/département/année), les opérations et les profils. Vérifier qu'un bundle existant ne porte pas déjà ce métier. Choisir nom kebab-case, slug unique, libellés, couleur et icône selon les métadonnées existantes ; ne pas inventer une règle d'accès faute de spécification.
2. Lire `scripts/create-bundle.php` et `scripts/utils/regenerate-tools-registry.php` avant exécution. Le script écrit plusieurs fichiers, lance Composer, vide le cache et peut installer les workspaces pnpm : ce n'est pas un générateur sans effets annexes. Examiner l'état Git et préserver les modifications existantes. Ne pas lancer le générateur pour une demande de plan uniquement.
3. Pour une création autorisée, utiliser `php scripts/create-bundle.php nom` avec les options réellement supportées : `--display-name`, `--short-label`, `--description`, `--url-slug`, `--url`, `--color`, `--icon`. Fournir toutes les valeurs en exécution non interactive. Ne pas utiliser `--help` à la place du nom : le script traite son premier argument comme un nom de bundle.
4. Examiner le résultat, y compris les échecs des commandes de finalisation. Vérifier namespace et autoload dans les deux composer.json, `back/config/bundles.php`, classe du bundle étendant `App\Bundle\ModuleBundle` et services dans `src/Resources/config/services.yaml` (routes, mapping Doctrine et templates sont pris en charge par `ModuleBundle`, voir `docs/architecture/modules.md`), `bundle.meta.json`, `assets/manifest.ts`, registre du shell et `shared/global-data/tools.generated.json`. Le catalogue est généré, ne pas maintenir une seconde liste à la main.
5. Compléter uniquement les raccordements nécessaires au métier : relations inverses vers des entités du noyau (écouteur `App\Doctrine\AssociationsModuleListener` dans le bundle, jamais d'attribut ORM vers le module dans `back/`), migrations, permission provider/voters, disponibilité par établissement, contextes annuels et organisationnels. Le squelette ne prouve pas l'isolation des accès. Respecter les variantes locales de structure sans copier un bundle entier.
6. Ajouter les tests du comportement et une entrée de suite PHPUnit si nécessaire ; vérifier que le bootstrap/autoload découvre les tests. Lancer les tests ciblés et le build shell. Vérifier les routes API et l'affichage du module pour un profil autorisé et un profil refusé.

Livrer les fichiers raccordés, le périmètre choisi et sa source, les commandes réellement exécutées et les éventuels raccordements non validés. Ne pas annoncer un bundle opérationnel sur le seul succès du générateur.
