# uniServices

## Auteurs

- [@cyndelherolt](https://www.github.com/cyndelherolt)
- [@dannebicque](https://www.github.com/dannebicque)

# Documentation Technique

## Aperçu du Projet

uniServices est un projet de gestion de services universitaires, conçu comme une refonte de l'intranet V3 pour le rendre plus modulaire et plus facile à maintenir. Le projet met l'accent sur une ergonomie et une expérience utilisateur (UX) repensées.

## Architecture

Le projet est structuré en deux parties principales :

### Backend (Symfony 8.1)

Le backend est développé avec Symfony 8.1 et PHP 8.4. L'architecture a évolué vers une structure modulaire basée sur des **Symfony Bundles** indépendants situés dans le dossier `packages/`.

Le projet `back/` sert de noyau et utilise ces bundles. Les responsabilités sont réparties comme suit :

- **Bundles (`packages/`)** : Contiennent la logique métier spécifique à chaque application (Auth, Intranet, Stage…), incluant leurs propres contrôleurs API et assets Vue.js.
- **Entities (`back/src/Entity`)** : Représentent les modèles de données partagés.
- **Repositories (`back/src/Repository`)** : Accès aux données.
- **ApiResource (`back/src/ApiResource`)** : Définitions API Platform.
- **State (`back/src/State`)** : Providers et Processors pour API Platform.

### Frontend (Vue.js 3 - Architecture Bundles)

Le frontend est intégré au sein des Symfony Bundles dans `packages/{app}-bundle/assets/`. Il utilise une architecture monorepo gérée par `pnpm` et `monorepo-builder`.

#### Bundles Applicatifs (`packages/`)
- **auth-bundle** : Gestion de l'authentification.
- **intranet-bundle** : Application principale de l'intranet.

#### Ressources Partagées (`shared/`)
Les ressources communes sont centralisées dans le dossier `shared/` et importées par les bundles via des alias :
- **components** : Composants PrimeVue réutilisables.
- **stores** : Gestion d'état (Pinia).
- **requests** : Fonctions de requêtes API et services CRUD.
- **styles** : Styles SCSS et Tailwind partagés.
- **helpers** : Fonctions utilitaires transverses.
- **images** : Assets graphiques communs.
- **global-data** : Configuration et données statiques (ex: traductions).
- **types** : Définitions TypeScript.
- **utils** : Utilitaires techniques (directives Vue, etc.).

## Structure des Répertoires

```
uniServices/
├── packages/               # Bundles Symfony indépendants
│   ├── auth-bundle/        # Bundle d'authentification
│   └── intranet-bundle/    # Bundle intranet principal
│       ├── assets/         # Code source Vue.js du bundle
│       ├── src/            # Code PHP (Bundle, DI, Controllers)
│       │   ├── Resources/
│       │   │   ├── config/ # Routes et configuration Symfony
│       │   │   └── public/ # Assets Vue compilés
│       │   └── Controller/ # Contrôleurs API du bundle
│       └── vite.config.js  # Configuration de build du bundle
├── shared/                 # Ressources frontend partagées
│   ├── components/         # Composants UI
│   ├── stores/             # Stores Pinia
│   ├── requests/           # Requêtes API
│   ├── styles/             # SCSS et Tailwind
│   └── ...
├── back/                   # Noyau Backend Symfony
│   ├── config/             # Configuration globale
│   ├── src/                # Entités, Repositories, API Resources
│   └── ...
├── monorepo-builder.php    # Gestion du monorepo PHP
├── package.json            # Configuration monorepo JS (pnpm workspaces)
├── docker-compose.yml      # Infrastructure Docker
└── Makefile                # Commandes de gestion centralisées
```

## Standards de Codage et Conventions

### Backend (Symfony 8.1)

- Suivre les standards PSR-1, PSR-4, PSR-12
- Utiliser les annotations/attributs pour la configuration
- Nommer les classes en PascalCase
- Nommer les méthodes et variables en camelCase
- Documenter les classes et méthodes avec PHPDoc

### Frontend (Vue.js 3)

- Structure des fichiers .vue : script, puis template, puis styles
- Nommer les composants en PascalCase
- Nommer les méthodes en camelCase
- Placer les requêtes API dans des fichiers séparés dans le dossier `common-requests/`
- Utiliser l'intercepteur axios pour chaque requête
- Utiliser les Skeleton de PrimeVue comme loaders
- Ajouter 'Service' à la fin du nom des méthodes qui font les requêtes API
- **Pour les requêtes HTTP simples (GET, POST, PATCH, DELETE) qui ne nécessitent pas de manipulation spécifique, utiliser apiCall.js et apiService.js**:
    - `apiService.js` fournit des méthodes génériques pour les opérations CRUD
    - `apiCall.js` est un wrapper qui gère les messages de succès/erreur et le traitement des réponses
- Récupérer l'année universitaire sélectionnée par l'utilisateur dans le localStorage via : `const selectedAnneeUniversitaire = JSON.parse(localStorage.getItem('selectedAnneeUniv'));`

  #### Gestion des notifications toast

    - Le paramètre `showToast` (par défaut à `true` pour les opérations de modification, `false` pour les récupérations de données) permet de contrôler l'affichage des notifications toast
    - Conventions d'affichage des toasts:
        - Pour les fonctions GET: `showToast = false` par défaut (pas de notification pour la simple récupération de données)
        - Pour les fonctions UPDATE, CREATE, DELETE: `showToast = true` par défaut (notification pour confirmer les modifications)
        - Les messages d'erreur dans les blocs try-catch affichent toujours des notifications

    - Exemple d'utilisation:
      ```javascript
      import createApiService from '@requests/apiService';
      import apiCall from '@helpers/apiCall';
  
      // Créer un service API pour une ressource spécifique
      const userService = createApiService('/api/users');
  
      // Récupération de données (sans toast par défaut)
      const getUsers = async (showToast = false) => {
        try {
          const response = await apiCall(
            userService.getAll, 
            [], 
            'Utilisateurs récupérés avec succès', 
            'Erreur lors de la récupération des utilisateurs',
            showToast
          );
          return response;
        } catch (error) {
          console.error('Erreur dans getUsers:', error);
          throw error;
        }
      };
  
      // Modification de données (avec toast par défaut)
      const createUser = async (userData, showToast = true) => {
        try {
          const response = await apiCall(
            userService.create, 
            [userData], 
            'Utilisateur créé avec succès', 
            'Erreur lors de la création de l\'utilisateur',
            showToast
          );
          return response;
        } catch (error) {
          console.error('Erreur dans createUser:', error);
          throw error;
        }
      };
      ```

### Alias Frontend

Les alias permettent d'accéder aux ressources partagées depuis n'importe quel bundle :

- **@** : Accès au dossier `assets` du bundle courant
- **@components** : Composants partagés (`shared/components`)
- **@styles** : Styles partagés (`shared/styles`)
- **@helpers** : Fonctions utilitaires partagées (`shared/helpers`)
- **@stores** : Gestion d'état partagée (`shared/stores`)
- **@requests** : Requêtes API partagées (`shared/requests`)
- **@images** : Images partagées (`shared/images`)
- **@config** : Données de configuration et traductions (`shared/global-data`)

## Flux de Développement

### Installation

Pré-requis : PHP 8.4, Composer, Node 22, pnpm, MySQL, et la CLI `symfony` pour `make start-back`.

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
2. Suivre les conventions de [ruleset.md](ruleset.md) et [AGENTS.md](AGENTS.md).
3. Écrire les tests et ajouter la migration Doctrine (`back/migrations/`) en cas de changement de mapping.
4. Vérifier en local : tests ciblés (section Tests), `make lint-container`, `make doctrine-validate`, `make phpstan`, `make build-front`.
5. Ouvrir une pull request vers `main`. Elle est fusionnée en **squash** : son **titre** devient le message du commit sur `main`.

### Commits, versions et changelog

- Les commits et surtout les **titres de pull request** suivent les [Conventional Commits](https://www.conventionalcommits.org/fr/) : `<type>(<scope>): <description>`, par exemple `fix(helpdesk): protéger les pièces jointes`. La CI (`CI-commitlint.yml`) vérifie le titre de la PR.
- Un titre non conventionnel (par exemple `Fix/ma branche`) est ignoré par release-please : le changement n'apparaît pas dans le changelog.
- Pour plusieurs entrées dans le changelog à partir d'une seule PR, ajouter un bloc `BEGIN_COMMIT_OVERRIDE` … `END_COMMIT_OVERRIDE` dans sa description.
- **release-please** ouvre et met à jour une PR de release (`chore(main): release x.y.z`) ; sa fusion crée le tag, la release GitHub et met à jour `CHANGELOG.md`. Ne modifier à la main ni `CHANGELOG.md` ni `.release-please-manifest.json`.

Détails : [docs/releases.md](docs/releases.md).

## Création d'un Nouveau Bundle

Pour ajouter un nouveau bundle au projet (ex: `nom` ou `nom-bundle`), utilisez le script d'automatisation :

```bash
php scripts/create-bundle.php nom
```

Le wizard demande le nom, le libellé court, la description, l’identifiant dans l’URL, le lien du portail, la couleur principale et l’icône PrimeIcons. Pour donner à l’application une identité UniService (logo, palette, favicon), remplacez `--color` par `--brand-color="#RRGGBB"` et `--tagline` ([guide](docs/IDENTITE_APPLICATIONS.md)). Il affiche les couleurs Tailwind disponibles. Le lien, la couleur et l’icône proposés par défaut sont `/app/<slug>`, `violet` et `pi pi-box`.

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

Le wizard écrit les métadonnées dans `bundle.meta.json`, source unique de l’identité de l’application, puis régénère le registre et les couleurs. Le portail, les menus, les en-têtes, les badges, le thème du shell et le serveur partagent ces métadonnées.

Après une modification manuelle d’un fichier de métadonnées, régénérez le catalogue depuis la racine du dépôt.

```bash
pnpm registry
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

Si vous souhaitez retirer un bundle du projet (par exemple `nom-bundle`), utilisez le script d'automatisation :

```bash
php scripts/remove-bundle.php nom-bundle
```

### Ce que fait le script :
1. Normalise automatiquement le nom avec le suffixe `-bundle` si nécessaire (ex: `nom` devient `nom-bundle`).
2. Supprime le répertoire du bundle dans `packages/`.
3. Supprime les assets compilés du bundle dans `back/public/<slug>`.
4. Retire les scripts `dev:<slug>` et `build:<slug>` du `package.json` racine.
5. Régénère automatiquement le script global `dev` (`concurrently ...`) en fonction des bundles restants.
6. Retire les configurations d'autoloading dans `composer.json` (racine) et `back/composer.json`.
7. Retire le bundle de `back/config/bundles.php`.
8. Reconstruit automatiquement `shared/global-data/tools.generated.json` (mise à jour de la liste des outils côté front).
9. Lance automatiquement les commandes de finalisation :
    - `composer dump-autoload` (racine)
    - `composer dump-autoload` + `bin/console cache:clear` (dans `back/`)
    - `pnpm install --prefer-offline --ignore-scripts` si `pnpm` est disponible

### Après l'exécution :
1. Vérifiez que l'outil n'apparaît plus dans la navigation.
2. Si nécessaire, redémarrez `make start-front` / `make start-all` pour recharger les scripts npm.

## Technologies Utilisées

### Backend
- PHP 8.4
- Symfony 8.1
- API Platform 4
- Doctrine ORM
- Monorepo Builder (Symplify)

### Frontend
- Vue.js 3
- Vite 6
- Tailwind CSS v4
- Pinia (Gestion d'état)
- PrimeVue v4 (Composants UI)
- pnpm (Gestion des packages)
- Vitest (Tests)

## Tests

Toutes les commandes se lancent depuis la racine du dépôt.

### Backend
- Tous les tests PHP : `vendor/bin/phpunit` (suites déclarées dans `phpunit.xml.dist`).
- Une suite ou un dossier : `vendor/bin/phpunit --testsuite StageBundle`, `vendor/bin/phpunit tests/Security`.
- Les tests d'API utilisent une base `<base>_test` : la créer une fois, puis lancer `make test-db` après chaque changement de schéma (la commande vide et recrée ce schéma de test).

### Frontend
- Tous les tests : `pnpm exec vitest run` (fichiers `*.test.js` / `*.spec.js` sous `packages/` et `shared/`).
- Un fichier ou un test : `pnpm exec vitest run <chemin>`, `pnpm exec vitest run -t "nom du test"`.
- Il n'y a pas de suite E2E Cypress exploitable pour le moment.

À savoir : `make check` reproduit les contrôles de la CI (validation Composer, conteneur, mapping, build), mais n'exécute aujourd'hui ni PHPUnit ni Vitest. Lancer les tests explicitement.

## Déploiement

La mise à jour du serveur de production se fait avec `update.sh`, lancé sur le serveur depuis la racine du dépôt, avec l'utilisateur propriétaire des fichiers :

```bash
./update.sh --dry-run    # ce qui serait déployé
./update.sh              # déploie la dernière version de la branche
./update.sh --ref v0.15.1  # déploie un tag précis (retour arrière)
```

Le script avance le code en fast-forward, installe les dépendances, construit le frontend, sauvegarde la base avant les migrations, les applique, puis recharge les services et vérifie l'application. `./update.sh --help` détaille les options. Le dossier `back/var/` doit être persistant : il contient les fichiers déposés (pièces jointes, rapports, documents).

## Contribution

1. Suivre les standards de codage définis dans `ruleset.md`
2. Documenter les nouvelles fonctionnalités
3. Écrire des tests pour les nouvelles fonctionnalités
4. Mettre à jour la documentation si nécessaire
