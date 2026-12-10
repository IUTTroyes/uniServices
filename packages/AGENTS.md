# Modules et application hôte

- Lire le `AGENTS.md` du module touché. Les bundles associent PHP et Vue ; le shell est une application hôte, pas un bundle Symfony.
- Vérifier ensemble les contrats API, services de requêtes, manifest, routes, menus et permissions lorsqu'une fonctionnalité traverse ces couches. L'enregistrement Symfony et la disponibilité d'un module par établissement sont deux mécanismes distincts.
- Appliquer `ruleset.md` (section Frontend) et `.agents/rules/styleguide.md` : requêtes par les fonctions `xxxService` de `shared/requests` ou `assets/service` avec `apiCall`, jamais d’appel `api` dans un composant ; `PermissionGuard` pour un affichage conditionné aux droits ; `ValidatedInput` pour les formulaires ; stores et composants partagés. `@/` dépend du bundle appelant ; examiner la résolution dans Vite et Vitest.
- Ne pas recopier une entité transverse dans un bundle. Ne pas renommer `Service` en `Services` ou convertir tout un module en TypeScript pour homogénéiser.
- Pour un nouveau bundle, utiliser le skill `uniservices-creation-bundle`, qui vérifie les effets du générateur et les raccordements manquants.
- Pour les tests PHP, consulter `phpunit.xml.dist` : seuls certains modules ont une suite déclarée. Pour Vue, utiliser `pnpm exec vitest run packages/<module>/...` sur les tests réellement présents.
