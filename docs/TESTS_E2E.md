# Tests de bout en bout (Cypress)

`scripts/e2e.sh` prépare une base jetable avec les fixtures, compile le shell, lance Symfony (port 8010) et `vite preview` (port 3010) puis exécute Cypress. La CI (`CI-cypress.yml`) lance le même script.

## En local

**La base désignée est vidée.** Le script refuse une base dont le nom ne contient pas `e2e`.

```bash
docker run -d --rm --name uniservices-e2e-mysql -p 127.0.0.1:3399:3306 -e MYSQL_ROOT_PASSWORD=root mysql:8.0
```

Attendre quelques secondes que MySQL démarre, puis :

```bash
DATABASE_URL="mysql://root:root@127.0.0.1:3399/uniservices_e2e?serverVersion=8.0.32" pnpm test:e2e
```

Ajouter `open` (`pnpm test:e2e open`) pour l'interface Cypress ; les serveurs s'arrêtent à sa fermeture. Le script réécrit le build local `back/public/app/`. Les journaux des serveurs sont dans `back/var/e2e/`.

## Contenu

| Fichier | Vérifie |
| --- | --- |
| `authentification.cy.js` | redirection d'un anonyme, mot de passe erroné, connexion et déconnexion |
| `autorisations.cy.js` | refus serveur pour un anonyme et un étudiant |
| `portail.cy.js` | applications proposées selon le compte, page de configuration refusée à un étudiant |
| `parcours.cy.js` | principales pages d'un chef de département sans redirection d'erreur ni réponse 5xx |

`parcours.cy.js` ne contrôle pas le contenu affiché.

## Ajouter un test

Utiliser `cy.connexion('<compte>')` (comptes de `StructureUserFixtures`) et préparer les données nécessaires dans les fixtures. Un test ne doit pas dépendre de l'ordre d'exécution ni d'une base existante.
