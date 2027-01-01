# CLAUDE.md

uniServices est la refonte modulaire (V4) de l'intranet de l'IUT de Troyes : monorepo Symfony 8.1 / PHP 8.4 (`back/`) et Vue 3 / Vite / pnpm (`packages/`, `shared/`). Documentation, commentaires et réponses en français.

Les règles communes à tous les agents sont dans AGENTS.md, les conventions de code dans ruleset.md. Ce fichier n'ajoute que ce qui est propre à Claude Code ou absent de ces deux sources.

@AGENTS.md

@ruleset.md

## Guides locaux

Claude Code ne charge pas automatiquement les `AGENTS.md` des sous-dossiers. Avant de modifier un fichier, lire ceux du chemin concerné, du plus général au plus précis : `back/AGENTS.md`, `shared/AGENTS.md`, `packages/AGENTS.md`, puis `packages/<module>/AGENTS.md` (10 bundles : auth, document, finance, helpdesk, intranet, message, parcauto, questionnaire, stage, unifolio ; plus `shell`).

## Skills

Procédures sous `.claude/skills/uniservices-*/` (création de bundle, audit permissions, revue de code, migration Doctrine, responsive, données de test, vérification de déploiement). Invoquer uniquement celle qui correspond à la tâche. `.agents/skills/` contient des liens vers ces dossiers pour Codex : modifier la version sous `.claude/skills/`, jamais une copie. Détails : `docs/AGENTS_CONFIGURATION.md`.

## Interface : utiliser le design system

Règles obligatoires pour tout écran ou composant Vue :

@.agents/rules/styleguide.md

Avant de créer ou de modifier un écran :

1. Lire la section concernée de `docs/STYLEGUIDE_AI_AGENTS.md` (props et slots des composants, tableaux, palette, anti-patterns).
2. Vérifier les props réelles dans `shared/components/` et reprendre un écran voisin qui suit déjà ces règles. Ne pas recréer en HTML un composant partagé existant.
3. Comparer au rendu de référence : `/app/auth/configuration/styleguide`.
4. Conserver l'accessibilité (`docs/ACCESSIBILITE.md`) : libellés des champs et des boutons à icône, navigation au clavier, contraste.

Un écart nécessaire au styleguide se signale dans la réponse, avec sa raison. Un composant partagé ajouté ou modifié est reporté dans le guide et sur la page de démonstration.

## Compléments non couverts par AGENTS.md

- Bundles : créer, activer, désactiver ou retirer un module via `scripts/{create,activate,deactivate,remove}-bundle.php` (ils mettent à jour `package.json`, les deux `composer.json`, `bundles.php` et `shared/global-data/tools.generated.json`). Ne pas faire ces raccordements à la main.
- `scripts/check-multi-etablissements.php` : contrôle HTTP transactionnel, uniquement en `APP_ENV=dev`, sur base locale et avec `--local-transaction`. Ne pas le lancer sans demande.
- Exemples de ciblage : `vendor/bin/phpunit --testsuite StageBundle`, `vendor/bin/phpunit <dossier> --filter NomDuTest`, `pnpm exec vitest run -t "nom du test"`. Vitest ne collecte que `*.test.js` / `*.spec.js` sous `packages/` et `shared/` (voir `vitest.config.js`).
- Autres références dans `docs/` : `NOTIFICATIONS_SYSTEM.md`, `EMAIL_SYSTEM.md`, `WIDGETS_SYSTEM.md`, `AUTH_SECURE_TOKENS.md`, `ETABLISSEMENT_INTEGRATIONS_SYSTEM.md`, `PARCAUTO.md`. La reprise depuis l'intranet V3 est décrite dans `back/MIGRATION_*.md`.
- Commits et titres de PR au format Conventional Commits (commitlint en CI). La portée est facultative et limitée à la liste de `commitlint.config.mjs` (ni `formation`, ni `finance`, ni `parcauto`, ni `message`). Versions et CHANGELOG gérés par release-please : ne pas modifier `CHANGELOG.md` ni `.release-please-manifest.json` à la main. CI sous Node 22.
- `docker/Dockerfile` n'est pas à jour avec l'architecture du shell : ne pas le considérer comme un moyen de déploiement. La production se met à jour avec `update.sh`.

## Limites connues de la CI et des outils

- CI-back lance les tests de reprise V3, les contrôles statiques (sans `make check`), les tests d'architecture et, dans le job « Tests PHP avec base », toute la suite (`--fail-on-skipped`). En local : `vendor/bin/phpunit` depuis la racine.
- La CI ne tourne que sur les PR qui visent `main` : une PR empilée sur une autre branche n'est pas vérifiée.
- `make check-front` (lancé par CI-Packages) installe, exécute Vitest et compile le shell.
- PHPStan (`back/phpstan.neon`) n'analyse ni Finance, ni Formation, ni Message, ni Parcauto.
- Les tests de bout en bout (`cypress/`) sont des parcours de fumée : voir `docs/TESTS_E2E.md`. Ils ne valident pas les écritures métier. Ils cherchent des libellés du portail : un renommage d'application les casse.
