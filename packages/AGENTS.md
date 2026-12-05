# Modules et application hôte

- Lire le `AGENTS.md` du module touché. Les bundles associent PHP et Vue ; le shell est une application hôte, pas un bundle Symfony.
- Vérifier ensemble les contrats API, services de requêtes, manifest, routes, menus et permissions lorsqu'une fonctionnalité traverse ces couches. L'enregistrement Symfony et la disponibilité d'un module par établissement sont deux mécanismes distincts.
- Réutiliser le client `@helpers/axios`, les stores et composants partagés ; appliquer `ruleset.md` et `.agents/rules/styleguide.md` pour le frontend. `@/` dépend du bundle appelant ; examiner la résolution dans Vite et Vitest.
- Ne pas recopier une entité transverse dans un bundle. Ne pas renommer `Service` en `Services` ou convertir tout un module en TypeScript pour homogénéiser.
- Pour un nouveau bundle, utiliser le skill `uniservices-creation-bundle`, qui vérifie les effets du générateur et les raccordements manquants.
- Pour les tests PHP, consulter `phpunit.xml.dist` : seuls certains modules ont une suite déclarée. Pour Vue, utiliser `pnpm exec vitest run packages/<module>/...` sur les tests réellement présents.
