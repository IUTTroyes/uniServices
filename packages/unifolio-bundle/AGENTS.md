# Portfolios et évaluations

- Examiner les voters dans `src/Security/`, `ReferentContexte.php`, `src/Service/Perimetre/UnifolioPerimetre.php` et les services du flux avant de modifier les accès.
- Conserver les périmètres campagne/diplôme, année, scolarité de l’étudiant et affectation de l’évaluateur. Les modèles nationaux sans département sont une exception explicite ; ne pas les éliminer avec un filtrage local systématique.
- Une publication ou un rendu public ne donne pas les droits d’édition du portfolio. Contrôler les médias/traces et leurs rattachements indépendamment de la visibilité de la page.
- `packages/unifolio-bundle/docs/PLAN_REFONTE.md` est un plan à confronter au code. Le renderer a un build distinct (`build:unifolio-renderer` dans package.json), à vérifier si son contrat change.
- Tests : `vendor/bin/phpunit --testsuite UnifolioBundle` et `pnpm exec vitest run packages/unifolio-bundle`.
