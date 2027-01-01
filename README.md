# uniServices

## Auteurs

- [@cyndelherolt](https://www.github.com/cyndelherolt)
- [@dannebicque](https://www.github.com/dannebicque)

# Documentation Technique

## Aperçu du Projet

uniServices est un projet de gestion de services universitaires, conçu comme une refonte de l'intranet V3 pour le rendre plus modulaire et plus facile à maintenir. Le projet met l'accent sur une ergonomie et une expérience utilisateur (UX) repensées.

## Architecture

Un monorepo : un noyau Symfony, des bundles métier et une application Vue unique qui les assemble.

```
uniServices/
├── back/        # Noyau Symfony 8.1 : entités et services transverses, configuration, migrations du cœur
├── packages/
│   ├── shell/   # Application Vue hôte : routeur, registre des bundles, build Vite
│   └── *-bundle/
│       ├── assets/      # Vues, composants et services Vue du module
│       ├── src/         # PHP du module (entités, contrôleurs, providers, processors, voters)
│       └── migrations/  # Migrations Doctrine du module
├── shared/      # Frontend commun : composants, stores, requêtes, styles, utilitaires
├── tests/       # Tests PHP transverses
├── cypress/     # Parcours de bout en bout
├── scripts/     # Gestion des bundles, tests e2e
└── docs/        # Documentation métier et technique
```

### Modules

| Bundle | Rôle |
| --- | --- |
| `auth-bundle` | Connexion, portail, profil, configuration, installation |
| `intranet-bundle` | Scolarité, notes, absences, emploi du temps, prévisionnel |
| `formation-bundle` | Diplômes, maquettes, compétences, étudiants et personnels |
| `unifolio-bundle` | Portfolios |
| `stage-bundle` | Stages et alternances |
| `questionnaire-bundle` | Questionnaires |
| `document-bundle` | Documents |
| `finance-bundle` | Bons de commande et suivi budgétaire |
| `helpdesk-bundle` | Tickets |
| `message-bundle` | Messagerie |
| `parcauto-bundle` | Parc automobile |

Des distributions réduites (`unifolio`, `parcauto`) sont possibles : voir [docs/DISTRIBUTIONS.md](docs/DISTRIBUTIONS.md).

## Conventions

- [ruleset.md](ruleset.md) : conventions de code backend et frontend (droits, API Platform, requêtes, alias Vite).
- [Design system](docs/STYLEGUIDE_AI_AGENTS.md) : à suivre pour tout écran. Utiliser les composants de `shared/components/` avant d'en créer ; démonstration sur `http://localhost:3000/app/auth/configuration/styleguide`.
- [Formulaires](shared/components/components/Forms/README.md) et [accessibilité](docs/ACCESSIBILITE.md).
- [AGENTS.md](AGENTS.md) et [CLAUDE.md](CLAUDE.md) : instructions pour les assistants de code.

## Flux de Développement

### Installation

Pré-requis : PHP 8.4, Composer, Node 22, pnpm (version fixée par `packageManager`, activable avec `corepack enable`), MySQL, et la CLI `symfony` pour `make start-back`.

1. Cloner le dépôt.
2. Installer les dépendances PHP à la racine (outils de test et d'analyse : PHPUnit, monorepo-builder) : `composer install`.
3. Installer les dépendances PHP du noyau : `cd back && composer install`.
4. Installer les dépendances JS du monorepo : `pnpm install`.
5. Créer `back/.env.local` à partir de `back/.env` : base de données (`DATABASE_URL`), `JWT_PASSPHRASE`, `URL_FRONTEND`, `CORS_ALLOW_ORIGIN`, `APP_SETTINGS_KEY` (`openssl rand -base64 32`)… Aucun secret ne doit être versionné.
6. Générer les clés JWT : `php back/bin/console lexik:jwt:generate-keypair`.
7. Créer la base puis appliquer les migrations : `php back/bin/console doctrine:database:create` et `php back/bin/console doctrine:migrations:migrate`.
8. Sur une base vide, définir `INSTALL_TOKEN` et ouvrir l'assistant `/app/auth/installation` (voir [docs/INSTALLATION.md](docs/INSTALLATION.md)).

Les bundles se créent, s'activent, se désactivent et se retirent uniquement avec les scripts `scripts/*-bundle.php` (sections suivantes) : ils mettent à jour `package.json`, les deux `composer.json`, `bundles.php` et le registre des outils.

### Démarrage du Projet

Le `Makefile` à la racine permet de piloter l'ensemble de la structure :

- Démarrer le backend Symfony avec `make start-back`.
- Démarrer le serveur Vite du Shell avec `make start-front` ou `pnpm run dev`.
- Démarrer les deux avec `make start-all`.

Le Shell sert tous les bundles frontend sur le port 3000. Le portail est accessible sur `http://localhost:3000/app/auth/portail`, et chaque bundle a son propre chemin sous `/app/`. Démarrez Vite une seule fois. Si le port 3000 est occupé, Vite affiche une erreur. Les requêtes `/api` passent par le proxy du Shell vers Symfony.

### Build des assets

`make build-front` compile le Shell et les vues des bundles enregistrés. Les fichiers compilés sont générés dans `back/public/app/`.

### Développement

1. Créer une branche depuis `main` pour chaque fonctionnalité ou correction.
2. Suivre les conventions (section ci-dessus).
3. Écrire les tests et ajouter la migration Doctrine (`back/migrations/`) en cas de changement de mapping.
4. Vérifier en local : tests ciblés (section Tests), `make lint-container`, `make doctrine-validate`, `make phpstan`, `make build-front`.
5. Ouvrir une pull request vers `main`. Elle est fusionnée en **squash** : son **titre** devient le message du commit sur `main`.

### Commits, versions et changelog

- Les commits et surtout les **titres de pull request** suivent les [Conventional Commits](https://www.conventionalcommits.org/fr/) : `<type>(<scope>): <description>`, par exemple `fix(helpdesk): protéger les pièces jointes`. La CI (`CI-commitlint.yml`) vérifie le titre de la PR.
- La portée est facultative et limitée à la liste de [commitlint.config.mjs](commitlint.config.mjs).
- Un titre non conventionnel (par exemple `Fix/ma branche`) est ignoré par release-please : le changement n'apparaît pas dans le changelog.
- Pour plusieurs entrées dans le changelog à partir d'une seule PR, ajouter un bloc `BEGIN_COMMIT_OVERRIDE` … `END_COMMIT_OVERRIDE` dans sa description.
- **release-please** ouvre et met à jour une PR de release (`chore(main): release x.y.z`) ; sa fusion crée le tag, la release GitHub et met à jour `CHANGELOG.md`. Ne modifier à la main ni `CHANGELOG.md` ni `.release-please-manifest.json`.

Détails : [docs/releases.md](docs/releases.md).

## Création d'un Nouveau Bundle

Pour ajouter un nouveau bundle au projet (ex: `nom` ou `nom-bundle`), utilisez le script d'automatisation :

```bash
php scripts/create-bundle.php nom
```

Le wizard demande le nom, le libellé court, la description, l’identifiant dans l’URL, le lien du portail, la couleur principale et l’icône PrimeIcons. Il affiche les couleurs Tailwind disponibles. Le lien, la couleur et l’icône proposés par défaut sont `/app/<slug>`, `violet` et `pi pi-box`.

Pour une création sans questions, renseignez tous les champs en arguments.

```bash
php scripts/create-bundle.php nom \
  --display-name="Nom lisible" \
  --short-label="Nom court" \
  --description="Description de l’outil" \
  --url-slug="slug" \
  --url="/app/slug" \
  --color="violet" \
  --icon="pi pi-car"
```

Le wizard écrit les métadonnées dans `bundle.meta.json` et régénère `shared/global-data/tools.generated.json`. Le portail, les badges et le thème du shell partagent ces métadonnées. Le shell utilise le logo de l’IUT par défaut sur le portail.

Après une modification manuelle d’un fichier de métadonnées, régénérez le catalogue depuis la racine du dépôt.

```bash
php -r 'require "scripts/utils/regenerate-tools-registry.php"; regenerate_tools_registry(getcwd());'
```

Démarrez le backend et le frontend avec `make start-all`. La vue s’ouvre sur `http://localhost:3000/app/<slug>` et la commande `make build-front` l’inclut dans le build du Shell.

## Activation et Désactivation d'un Bundle

Si vous souhaitez désactiver temporairement un bundle sans supprimer ses fichiers (pour qu'il ne soit plus chargé par Symfony et n'apparaisse plus dans le registre des outils), utilisez :

```bash
php scripts/deactivate-bundle.php nom-bundle
```

Pour réactiver un bundle précédemment désactivé :

```bash
php scripts/activate-bundle.php nom-bundle
```

### Ce que font ces scripts :
1. **Désactivation** :
    - Retire le bundle de `back/config/bundles.php`.
    - Retire l'autoloading du `composer.json` racine et de `back/composer.json`.
    - Renomme `bundle.meta.json` en `.disabled` pour le masquer du registre.
    - Met à jour automatiquement l'autoloading PHP et vide le cache Symfony.
2. **Activation** :
    - Restaure le bundle dans `back/config/bundles.php`.
    - Restaure l'autoloading dans les fichiers `composer.json`.
    - Réactive le fichier de méta-données.
    - Met à jour l'autoloading PHP et vide le cache Symfony.

## Désinstallation d'un Bundle

```bash
php scripts/remove-bundle.php nom-bundle
```

Le script supprime le dossier du bundle et ses raccordements (`package.json`, les deux `composer.json`, `bundles.php`), régénère le registre des outils et relance les dépendances. Comme la désactivation, il refuse un bundle cité par une autre distribution.

## Technologies

PHP 8.4, Symfony 8.1, API Platform 4, Doctrine ORM · Vue 3, Vite 6, PrimeVue 4, Tailwind CSS 4, Pinia · pnpm, PHPUnit, Vitest, Cypress.

## Tests

Toutes les commandes se lancent depuis la racine du dépôt.

### Backend
- Tous les tests PHP : `vendor/bin/phpunit` (suites déclarées dans `phpunit.xml.dist`).
- Une suite ou un dossier : `vendor/bin/phpunit --testsuite StageBundle`, `vendor/bin/phpunit tests/Security`.
- Les tests d'API utilisent une base `<base>_test` : la créer une fois, puis lancer `make test-db` après chaque changement de schéma (la commande vide et recrée ce schéma de test).

### Frontend
- Tous les tests : `pnpm exec vitest run` (fichiers `*.test.js` / `*.spec.js` sous `packages/` et `shared/`).
- Un fichier ou un test : `pnpm exec vitest run <chemin>`, `pnpm exec vitest run -t "nom du test"`.

### Bout en bout

`pnpm test:e2e`, sur une base jetable dont le nom contient `e2e` : voir [docs/TESTS_E2E.md](docs/TESTS_E2E.md).

À savoir : `make check` ne lance pas PHPUnit (il le cherche dans `back/`) ; lancer `vendor/bin/phpunit` depuis la racine.

## Déploiement

La mise à jour du serveur de production se fait avec `update.sh`, lancé sur le serveur depuis la racine du dépôt, avec l'utilisateur propriétaire des fichiers :

```bash
./update.sh --dry-run    # ce qui serait déployé
./update.sh              # déploie la dernière version de la branche
./update.sh --ref v0.15.1  # déploie un tag précis (retour arrière)
```

Le script avance le code en fast-forward, installe les dépendances, construit le frontend, sauvegarde la base avant les migrations, les applique, puis recharge les services et vérifie l'application. `./update.sh --help` détaille les options. Le dossier `back/var/` doit être persistant : il contient les fichiers déposés (pièces jointes, rapports, documents).

## Licence

uniServices est distribué sous licence [Mozilla Public License 2.0](LICENSE).

## Documentation

| Sujet | Document |
| --- | --- |
| Installation d'une instance | [INSTALLATION](docs/INSTALLATION.md) |
| Rôles, accès et voters | [ROLES_ET_ACCES](docs/ROLES_ET_ACCES.md), [VOTERS](docs/VOTERS.md) |
| Multi-établissements | [architecture/multi-etablissements](docs/architecture/multi-etablissements.md) |
| Formation, scolarité, années | [STRUCTURE_FORMATION](docs/STRUCTURE_FORMATION.md), [STRUCTURE_SCOLARITE](docs/STRUCTURE_SCOLARITE.md), [ANNEES_UNIVERSITAIRES](docs/ANNEES_UNIVERSITAIRES.md) |
| Notifications, e-mails, widgets | [NOTIFICATIONS](docs/NOTIFICATIONS_SYSTEM.md), [EMAIL](docs/EMAIL_SYSTEM.md), [WIDGETS](docs/WIDGETS_SYSTEM.md) |
| Reprise de l'intranet V3 | [MIGRATION_INTRAnet_V3](back/MIGRATION_INTRAnet_V3.md) |

La liste complète est dans [docs/](docs/).
