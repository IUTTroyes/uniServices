# CLAUDE.md

uniServices est la refonte modulaire (V4) de l'intranet de l'IUT de Troyes : monorepo Symfony 8.1 / PHP 8.4 (`back/`) et Vue 3 / Vite / pnpm (`packages/`, `shared/`). Documentation, commentaires et réponses en français.

Les règles communes à tous les agents sont dans AGENTS.md, les conventions de code dans ruleset.md. Ce fichier n'ajoute que ce qui est propre à Claude Code ou absent de ces deux sources.

@AGENTS.md

@ruleset.md

## Guides locaux

Claude Code ne charge pas automatiquement les `AGENTS.md` des sous-dossiers. Avant de modifier un fichier, lire ceux du chemin concerné, du plus général au plus précis : `back/AGENTS.md`, `shared/AGENTS.md`, `packages/AGENTS.md`, puis `packages/<module>/AGENTS.md` (10 bundles : auth, document, finance, helpdesk, intranet, message, parcauto, questionnaire, stage, unifolio ; plus `shell`).

## Skills

Procédures sous `.claude/skills/uniservices-*/` (création de bundle, audit permissions, revue de code, migration Doctrine, responsive, données de test, vérification de déploiement). Invoquer uniquement celle qui correspond à la tâche. `.agents/skills/` contient des liens vers ces dossiers pour Codex : modifier la version sous `.claude/skills/`, jamais une copie. Détails : `docs/AGENTS_CONFIGURATION.md`.

## Compléments non couverts par AGENTS.md

- Bundles : créer, activer, désactiver ou retirer un module via `scripts/{create,activate,deactivate,remove}-bundle.php` (ils mettent à jour `package.json`, les deux `composer.json`, `bundles.php` et `shared/global-data/tools.generated.json`). Ne pas faire ces raccordements à la main.
- `scripts/check-multi-etablissements.php` : contrôle HTTP transactionnel, uniquement en `APP_ENV=dev`, sur base locale et avec `--local-transaction`. Ne pas le lancer sans demande.
- Exemples de ciblage : `vendor/bin/phpunit --testsuite StageBundle`, `vendor/bin/phpunit <dossier> --filter NomDuTest`, `pnpm exec vitest run -t "nom du test"`. Vitest ne collecte que `*.test.js` / `*.spec.js` sous `packages/` et `shared/` (voir `vitest.config.js`).
- Autres références dans `docs/` : `NOTIFICATIONS_SYSTEM.md`, `EMAIL_SYSTEM.md`, `WIDGETS_SYSTEM.md`, `AUTH_SECURE_TOKENS.md`, `ETABLISSEMENT_INTEGRATIONS_SYSTEM.md`, `PARCAUTO.md`. La reprise depuis l'intranet V3 est décrite dans `back/MIGRATION_*.md`.
- Commits au format Conventional Commits (commitlint en CI), versions et CHANGELOG gérés par release-please : ne pas modifier `CHANGELOG.md` ni `.release-please-manifest.json` à la main. CI sous Node 22.
- Le README est partiellement obsolète (Symfony 7, PHP 8.2, `edt-bundle`, `cd back && php bin/phpunit`) : ne pas s'y fier pour les versions ni les commandes.

## Limites connues de la CI et des outils

État constaté le 4 décembre 2026 à la lecture de la configuration, sans exécution :

- `make check` / `make check-back` (lancé dans `back/` par CI-back) ne trouve pas PHPUnit dans `back/` et affiche « skipping » : ce job-là ne lance pas la suite. Elle tourne avec une base dans le job « Tests PHP avec base » de CI-back ; en local, depuis la racine : `vendor/bin/phpunit`.
- `make check-front` exécute `pnpm -r --if-present test`, mais aucun package ne déclare de script `test` : Vitest ne tourne pas en CI. Le lancer avec `pnpm exec vitest run`.
- Un « check » CI vert ne prouve donc pas que les tests frontend passent.
- PHPStan (`back/phpstan.neon`) n'analyse ni Finance, ni Message, ni Parcauto.
- Les tests de bout en bout (`cypress/`) sont des parcours de fumée : voir `docs/TESTS_E2E.md`. Ils ne valident pas les écritures métier.
