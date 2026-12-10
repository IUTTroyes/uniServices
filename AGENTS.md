# Instructions communes UniServices

Répondre en français, brièvement et directement. Distinguer faits vérifiés, décisions documentées et hypothèses ; citer le fichier qui fonde une règle métier. Signaler une incertitude plutôt qu'inventer une règle ou une validation.

## Lecture et périmètre

- Lire `ruleset.md` pour les conventions, puis les `AGENTS.md` des répertoires concernés. Les fichiers locaux complètent celui-ci sans recopier les règles communes. Les chemins cités sont relatifs à la racine sauf indication contraire.
- Avant une modification, examiner `git status --short`, les différences indexées/non indexées et les fichiers non suivis utiles. Préserver les travaux existants ; ne pas réinitialiser, nettoyer ou reformater des fichiers étrangers à la demande. Ne pas commit/push sans demande explicite.
- Le code courant décrit le comportement observé ; les documents de décision décrivent l'intention. Si les deux divergent, signaler l'écart, sans transformer un défaut existant en règle à conserver ni réécrire le métier implicitement.
- Les secrets locaux, clés JWT et dumps ne sont pas de la documentation : ne pas les recopier dans les réponses, fixtures ou fichiers versionnés.

## Carte du dépôt

- `back/` : noyau Symfony, API Platform, entités et services transverses ; migrations Doctrine centralisées.
- `packages/*-bundle/` : PHP métier sous `src/`, frontend Vue sous `assets/`. Respecter les namespaces Composer et les variantes existantes `Service`/`Services`, `service`/`requests`, JS/TS ; pas de normalisation globale.
- `packages/shell/` : application hôte unique ; registre des manifests, routeur, Vite et build vers `back/public/app/`.
- `shared/` : frontend commun ; lire son guide pour une modification qui affecte plusieurs modules.
- Versions : consulter les manifestes et lockfiles racine/backend. Les manifestes actuels demandent PHP 8.4 et Symfony 8.1 ; le README contient encore des exemples Symfony 7/PHP 8.2 et `edt-bundle` obsolètes. L'EDT actuel se trouve notamment dans le noyau et Intranet.

## Périmètres métier à préserver

Lire `docs/architecture/multi-etablissements.md`, `docs/ROLES_ET_ACCES.md`, `docs/VOTERS.md` et, pour les ressources annuelles, `docs/ANNEES_UNIVERSITAIRES.md`. Le document multi-établissements décrit un chantier en cours, pas une certification de production ni une autorisation permanente de migrer une base.

- Une installation a sa propre base. Ne pas coder une identité ou un ID d'établissement en dur ni inventer de département pour un établissement administratif.
- Distinguer instance, établissement, service, département, diplôme et année. `X-Etablissement`, `X-Departement` et l'année sélectionnée expriment un contexte, jamais une habilitation.
- Réutiliser `PermissionRegistry`, `PermissionResolver`, `UserEffectivePermissionService` et les voters métier avec la ressource concernée. Préserver le périmètre diplôme de `ROLE_RESP_PARCOURS` et la compatibilité des super-administrateurs historiques sans promouvoir un rôle local en rôle global.
- `OrganisationQueryExtension` couvre les classes inscrites dans `PerimetreOrganisationRegistry`, pas tous les endpoints. Contrôleurs, providers, exports, widgets, comptages et notifications personnalisés doivent appliquer leur périmètre propre ; filtrer avant pagination. Ne pas ajouter un filtre global qui supprimerait les partages métier légitimes.
- Les écritures doivent contrôler les rattachements proposés et existants, pas seulement la visibilité de l'objet initial. La visibilité des menus ne remplace jamais un contrôle serveur.
- Les configurations effectives passent par `EtablissementSettingsService` ; respecter héritage, valeurs explicites `false`/`null`, remplacement des listes et désactivation globale des modules.

## Vérification adaptée

Depuis la racine :

| Besoin | Commande ou référence |
| --- | --- |
| Tests PHP ciblés | `vendor/bin/phpunit <chemin>` ; suites déclarées dans `phpunit.xml.dist` |
| Tests Vue/JS ciblés | `pnpm exec vitest run <chemin>` ; inclusions/alias dans `vitest.config.js` |
| Conteneur / mapping | `make lint-container` / `make doctrine-validate` |
| Analyse PHP | `make phpstan` ; portée réelle dans `back/phpstan.neon` |
| Intégration frontend | `pnpm --filter @uni-service/shell build` |

Inspecter les commandes composites avant exécution : `make check-back` installe des dépendances et sa cible de tests backend ne remplace pas nécessairement la suite PHPUnit racine ; `make check-front` installe également. `make test-db` détruit et recrée le schéma de test. Vérifier la connexion effective et l'autorisation avant toute mutation de base ; ne jamais lancer ces commandes pour une simple inspection. `make migrate` concerne la reprise V3, pas les migrations de schéma Doctrine.

Choisir les vérifications pertinentes et rapporter les succès, échecs, tests ignorés et contrôles non exécutés séparément. Un ancien succès dans la documentation n'est pas un test de la session courante. Ne pas réparer un défaut préexistant hors périmètre pour rendre artificiellement le bilan vert.

## Procédures réutilisables

Les skills canoniques sont sous `.claude/skills/uniservices-*/SKILL.md`, partagés avec Codex via `.agents/skills/`. Charger seulement la procédure pertinente : création de bundle, audit permissions, revue, migration Doctrine, responsive, données de test ou vérification de déploiement. Installation, sources de compatibilité et limites : `docs/AGENTS_CONFIGURATION.md`.
