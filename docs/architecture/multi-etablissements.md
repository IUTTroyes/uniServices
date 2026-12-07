# UniServices — architecture multi-établissements

Suivi du 2 au 4 décembre 2026, branche `feature/multi-etablissements`. Travail en cours ; aucun push ni déploiement.

## Décisions validées

- Deux installations indépendantes, une base par installation, aucune synchronisation. Aucune identité ni aucun identifiant d’établissement imposé par le code.
- Un établissement peut être pédagogique ou administratif, avec des départements, des services, les deux ou aucun. Aucun département fictif.
- Finances : gestionnaire limité à son établissement ; habilitation d’instance explicite pour les gestionnaires transversaux.
- Helpdesk : catégories et équipes cloisonnées par établissement, sans mutualisation.
- Parc auto : trajets et kilomètres imputés à l’établissement demandeur ; entretien imputé au propriétaire.
- Questionnaire reste départemental, y compris dans une installation comprenant des établissements administratifs.
- Instruction du 2 décembre : ne pas utiliser Docker ; appliquer la migration à la base locale existante. Cette autorisation ne vaut pas pour une base de production.

## Relations et permissions

`StructureDepartement` et `StructureService` référencent un `Etablissement`. Les diplômes, programmes, années et semestres conservent leurs relations pédagogiques.
`PersonnelEtablissement` relie un personnel à un établissement et porte ses modules et habilitations. Un personnel peut avoir plusieurs rattachements directs, sans département.
`PersonnelService` porte les habilitations d’un service et référence son rattachement d’établissement. `StructureDepartementPersonnel` conserve les habilitations départementales et responsabilités par diplôme existantes.
Les affectations incohérentes entre établissements sont rejetées par les validations métier.

Les habilitations utilisent toujours `PermissionRegistry`, `PermissionResolver`, `UserEffectivePermissionService` et les voters existants :

- instance : `Personnel.instancePermissions` / `instancePackages` ;
- établissement : `PersonnelEtablissement.permissions` / `packages` ;
- département : `StructureDepartementPersonnel` ; service : `PersonnelService`.

`ROLE_SUPER_ADMIN` reste global. Les anciens `SUPER_ADMIN` départementaux restent reconnus pour préserver l’installation historique. Un rôle local ne devient pas un super administrateur.
`ROLE_RESP_PARCOURS` conserve son périmètre de diplômes ; il n’est pas transformé en rôle général.
Les nouveaux champs de permissions sont exclus de la désérialisation de l’API Personnel ; leur administration passe par des opérations réservées au super administrateur.

## Contextes et configuration

`ContexteEtablissement` valide `X-Etablissement` contre les établissements accessibles. `X-Departement` est vérifié dans ce contexte. Un en-tête ne constitue jamais une habilitation.
Les collections et items déclarés dans `PerimetreOrganisationRegistry` sont filtrés par `OrganisationQueryExtension`. Les domaines transversaux gardent leurs propres requêtes : aucun filtre Doctrine global.
Les controllers et providers personnalisés doivent aussi appliquer leurs contrôles métier ; le registre seul ne suffit pas pour ces points d’entrée.

`InstanceConfiguration` stocke les paramètres et disponibilités de modules globaux. Les paramètres d’établissement sont des surcharges partielles : fusion des objets, remplacement des listes et respect de `false` et `null`. Sans surcharge, la valeur globale s’applique.
Un module désactivé globalement reste désactivé localement. Les modules pédagogiques sont désactivés par défaut pour un établissement administratif. Les paramètres effectifs passent par `EtablissementSettingsService`.

Le shell sélectionne automatiquement un établissement unique et masque son sélecteur. Avec plusieurs établissements, le contexte est conservé dans la session du navigateur. Le changement recharge les données, menus et permissions. Le département est sélectionnable séparément, y compris pour un agent habilité directement à un établissement. Aucun sélecteur de département n’est nécessaire sans département accessible.
La vue d’instance du parc auto n’est proposée qu’aux gestionnaires transversaux. Le serveur vérifie également `perimetre=instance`.

## Périmètres des domaines

| Domaine | Périmètre et adaptations réalisées | Validation restant à élargir |
| --- | --- | --- |
| Core/Auth | Établissement, instance, départements, services ; contexte, permissions et menus | Parcours navigateur complets et mutations inverses des affectations |
| Intranet | Établissement d’enseignement, département, diplôme, année, personnel ; tableaux de bord adaptés aux rattachements directs | Tous les exports, widgets, imports et providers personnalisés |
| Notes APC, scolarité, sous-commission, EDT | Structure pédagogique et année conservées ; filtrage d’établissement sur les ressources déclarées, voters départementaux | Scénarios HTTP métier de chaque module |
| Unifolio | Campagne/diplôme, département, année, étudiant et évaluateur ; rôles d’établissement, modèles nationaux conservés | Parcours complets campagne, publication, évaluation |
| Stage | Département, année, étudiant ; identité et règles légales issues de l’établissement du stage | Génération de tous les documents et notifications |
| Finances | Demande département/service ; gestionnaire d’établissement ou d’instance ; listes, workflow, PDF, notifications et récapitulatif | Scénarios HTTP complets, référentiels communs, pagination/exports |
| Helpdesk | Établissement du service ; agents locaux ou d’instance, auteur et assigné ; création et listes protégées | Mutations des catégories/équipes et pièces jointes |
| Questionnaire | Département, année, destinataire ; questionnaire/section/question filtrés, contrôles sur le parent | Diffusion, synthèses partagées, tokens et anciens attributs de voter |
| Parc auto | Instance et établissement ; propriétaire nullable, établissements autorisés, demandeur obligatoire ; listes/statistiques/gestion filtrées | Réservations concurrentes, tous les frais et équipements mutualisés |
| Document | Département ou référentiel commun, droits métier existants | Audit complet collections et téléchargements |
| Message | Conversation et participant ; destinataires limités au département actif ou à l’établissement sélectionné | Parcours navigateur de rédaction |

Le parc expose les rôles `ROLE_PARCAUTO_VIEW`, `ROLE_PARCAUTO_MANAGER`, `ROLE_PARCAUTO_ENTRETIEN`. La modification d’un véhicule par un gestionnaire local exige qu’il appartienne à son établissement. Le gestionnaire d’instance peut modifier son propriétaire et les établissements autorisés depuis l’interface. Les contrôles de disponibilité, kilométrage et statuts existants sont conservés.

## Super-administration

Depuis le 7 décembre 2026, une entrée « Établissements » (`/auth/configuration/etablissements`) remplace les anciens écrans `organisation`, `organisation-personnels`, `etablissement`, `services` et `integrations`, qui redirigent vers elle. La fiche d’un établissement regroupe en onglets : identité et statut, structures (libellé, statut, direction), applications (valeur commune, choix local, résultat), intégrations, personnels et paramètres avancés. La configuration commune (`etablissements/commune`) reprend applications, intégrations, habilitations d’instance et paramètres avancés.
**Contrats d’API** (refonte du 7 décembre 2026, sur le modèle des autres écrans : opérations API Platform pour les entités, contrôleur pour les agrégats et actions, une fonction `xxxService` avec `apiCall` par appel côté front) :
- établissement : `POST /api/etablissements` et `PATCH /api/etablissements/{id}` (merge-patch, partiel), sécurité `CAN_EDIT_ETABLISSEMENT` (super administrateur seul) ; `actif`, `pedagogique`, `bundles` et `settings` sont de plus protégés par propriété. `EtablissementProcessor` prépare les secrets et valide réglages et modules via `App\Organisation\SaisieConfiguration` ; la clé `settings` écrite alimente `settingsSaisis`, jamais stockée telle quelle ;
- départements et services : `POST`, `PATCH` et `DELETE` de `/api/structure_departements` et `/api/structure_services`. `StructureWriteProcessor` fixe l’établissement à la création (contexte courant à défaut), refuse tout changement d’établissement ensuite et vérifie l’unicité du libellé dans l’établissement ; `StructureDeleteProcessor` répond 409 tant que la structure est utilisée (la désactiver) ;
- conservés en contrôleur (`/api/organisation`, super administrateur sauf mention) : `GET administration` (catalogues, chiffrement, modules effectifs, comptages), `PUT instance` (configuration commune, partielle : `InstanceConfiguration` n’est pas une ressource API), `GET etablissements/{id}/structures` (direction et nombre de membres), `GET etablissements/{id}/personnels`, `GET etablissements/{id}/suppression`, `GET personnels`, `GET|PUT|DELETE personnels/{id}/habilitations`, `PUT structures/{type}/{id}/direction`, ainsi que `mes-structures` et `structures/{type}/{id}/membres|candidats` (voter `STRUCTURE_GERER_MEMBRES`) ;
- front : `shared/requests/etablissementService.js`, `organisationService.js`, `structure_services/serviceService.js`, `departementService.js` et `structureMembresService.js` ; les composants n’appellent pas `api` directement et affichent le résultat par toast.
La liste des applications suit les bundles installés (`ModuleCatalog`).
**Direction des structures.** Elle est un rôle de l’affectation : `ROLE_CHEF_DEPARTEMENT` (ou l’ancien `ROLE_CHEF_DEPT`) pour un département, `ROLE_RESP_SERVICE` (paquet `auth`, toujours actif) pour un service. Seul le super administrateur la désigne (`PUT /api/organisation/structures/{type}/{id}/direction`, liste complète des personnels), un personnel non rattaché étant rattaché à l’établissement. Un rôle hérité (`ROLE_ADMIN`) ou porté au niveau de l’établissement ne fait pas d’un personnel la direction d’une structure.
**Membres.** `/api/organisation/structures/{type}/{id}/membres` (voter `STRUCTURE_GERER_MEMBRES`) : super administrateur ou direction de la structure. La direction ajoute uniquement des personnels déjà rattachés à l’établissement et ne peut ni attribuer ni modifier les rôles réservés (`StructureMembres::ROLES_RESERVES`) ni les membres de la direction. Écran « Ma structure » (`/auth/configuration/ma-structure`), accessible depuis le portail.
**Départements et services.** Création, libellé, statut et suppression via l’API Platform sont réservés au super administrateur (onglet Structures, suppression confirmée) ; la direction d’un département garde la présentation (logo, couleur, contact, description) et les options.
Les affectations de département et de service peuvent être supprimées ; un rattachement d’établissement ne peut être supprimé qu’après retrait de ses affectations internes. Les structures ne sont pas transférables entre établissements. Les services peuvent être désactivés (`structure_service.actif`, migration `Version20261207100000`).
Sans en-tête d’établissement, le contexte et les permissions utilisent le même établissement accessible par défaut.
**Désactivation et suppression d’un établissement** (décision du 7 décembre 2026). La désactivation coupe l’accès sans rien supprimer, est réversible et est permise même si l’établissement possède des données ; elle est requise avant la suppression. La suppression définitive (voter `ETABLISSEMENT_SUPPRIMER` : super administrateur, établissement désactivé, pas le dernier de l’installation) passe par `App\Organisation\SuppressionEtablissement` :
- `GET /api/organisation/etablissements/{id}/suppression` renvoie l’inventaire (lignes supprimées par table, comptes conservés), le total, le seuil et le motif de refus éventuel ; zone « Supprimer l’établissement » en bas de l’onglet Identité, confirmation par saisie du libellé exact ;
- `DELETE /api/etablissements/{id}?confirmation=<libellé>` refuse (409) au-delà de `SEUIL_API` (20 000 lignes) et renvoie vers `php bin/console app:etablissement:supprimer {id}` (`--dry-run`, `--force`), mêmes règles sans seuil ;
- suppression SQL par lots dans une seule transaction, des feuilles vers la racine (ordre déduit du mapping Doctrine) : départements et chaîne pédagogique (diplômes, PN, années, semestres, UE, enseignements et groupes non partagés, évaluations, EDT, plans de cours, prévisionnel, HRS, sous-commissions, scolarités, inscriptions, notes, moyennes, absences, Unifolio, stages des semestres), référentiels APC du département, actualités, modèles d’e-mails et bons de commande du département ou des services, messages du département, services (catégories et tickets helpdesk), documents et catégories, véhicules possédés (réservations, journal, échéances), réservations demandées, rattachements et affectations ;
- une ligne conservée qui référence une ligne supprimée est détachée (colonne à null) si possible, sinon la transaction est annulée ;
- comptes : un personnel est supprimé s’il n’a plus de rattachement ni d’affectation ailleurs, aucune habilitation d’instance et qu’aucune donnée conservée ne l’exige ; un étudiant s’il n’a plus de scolarité ailleurs ; l’utilisateur courant n’est jamais supprimé ; les autres comptes sont détachés ;
- conservés : années universitaires, référentiels APC sans département, parcours APC, types de diplôme, bacs, salles, fournisseurs, entreprises de stage, modèles d’e-mails sans département, configuration d’instance ; les questionnaires passent sans département. Les fichiers sur disque (documents, logos) ne sont pas effacés.
Tests : `tests/Security/SuppressionEtablissementTest.php` (base de test, transaction annulée) et `EtablissementSuppressionVoterTest.php`.

## Migration et base locale

Le 4 décembre, Cyndel a remplacé les fichiers de migration du chantier par un seul fichier, `Version20261204105400`. Il contient uniquement les renommages d’index et le passage de `structure_annee_universitaire.date_debut_semaine_formation` en `DATE` qui restaient à appliquer sur la base locale. Les migrations précédentes (`20261124*`, `20261202*`, `20261203090000`) restent enregistrées comme exécutées dans la base locale, mais leurs fichiers ne sont plus sur le disque. Historique de ces migrations :

1. `Version20261202090000` : relations d’établissement, rattachements des personnels, habilitations, configuration et parc ; reprise automatique seulement si l’établissement historique est non ambigu.
2. `Version20261202120000` : propriétaire des véhicules et établissement demandeur des réservations, repris vers l’établissement unique.
3. `Version20261202130000` : normalisation des valeurs JSON null.
4. `Version20261203090000` : établissement propriétaire des documents et catégories, déduit du département.

La première migration était **déjà enregistrée** dans la base lorsque la reprise de session a contrôlé son état. Elle n’a pas été rejouée. Les deux migrations complémentaires ont été exécutées sur la base de développement locale `back` (MySQL 8.4.2, 127.0.0.1:3306), après sauvegarde. Aucun Docker ni accès à une base de production.
L’établissement existant porte le libellé « Université de Reims Champagne-Ardenne » : son identité a été conservée, sans renommage arbitraire en IUT de Troyes.

Sauvegarde complète avant les migrations complémentaires :

- `back/var/backups/multi-etablissements-20261202-111017.sql` (ignorée par Git, permissions 0600) ;
- 18 699 697 octets ; SHA-256 `c7b601fcde135418d4729d0998d6ed9c57f7120126d846c27331832286b0cdc2`.

Contrôles après migration : 888 personnels rattachés, 888 rattachements d’établissement, 21 départements, 3 véhicules, 40 réservations. Aucun orphelin sur départements/rattachements/réservations. Les 40 établissements demandeurs invalides du schéma intermédiaire ont été repris vers l’unique établissement existant. Les tables métier conservent leurs effectifs ; seule la table de suivi des migrations augmente.

### Procédure pour une autre installation

1. Vérifier la connexion cible, sauvegarder intégralement et inventorier les migrations déjà appliquées. Vérifier aussi les modifications locales : des suppressions préexistantes de migrations ne doivent pas être écrasées.
2. Tester la reprise sur une copie de la base cible avant déploiement. DDL MySQL non transactionnel : aucun retour arrière destructif n’est fourni ; le retour arrière repose sur la sauvegarde.
3. Pour Troyes, vérifier que l’unique établissement historique a l’identité correcte avant la reprise. La migration n’invente pas cette identité.
4. Exécuter uniquement les versions manquantes et contrôler les rattachements, clés étrangères et effectifs. Ne pas utiliser `doctrine:schema:update --force`.
5. Installation URCA neuve : créer les établissements puis leurs structures et habilitations ; ne pas créer de département fictif pour les structures administratives.
6. Recompiler le front, vider le cache applicatif et contrôler les API et changements de contexte. Le déploiement nécessite un accord distinct.

## Tests et état de validation

État du 4 décembre 2026 (copie de travail non commitée) :

- Base de test locale `back_test` créée vide (`CREATE DATABASE` + `doctrine:schema:create` en `APP_ENV=test`) et `back/.env.test.local` renseigné selon `packages/stage-bundle/docs/tests.md`. Le `vendor/` racine, dont l’autoload ne contenait plus PHPUnit, a été réinstallé depuis `composer.lock` ; le contournement `/tmp/uniservices-phpunit.php` n’est plus nécessaire.
- Les tests API (Finance, Questionnaire, Stage) étaient jusqu’ici ignorés faute de base. Leurs socles créent désormais un établissement unique dans la transaction, comme une installation mono-établissement.
- PHPUnit complet : 474 tests, 18 échecs. Ces 18 échecs (Questionnaire 11, Stage 7) existent à l’identique sur HEAD, rejoué dans une copie isolée avec sa propre base `back_head_test` : ils ne viennent pas du multi-établissements. La copie de travail corrige 27 échecs de HEAD.
- `tests/Security/MultiEtablissementApiTest.php` (9 tests, base de test transactionnelle) reprend les scénarios de `scripts/check-multi-etablissements.php` : contexte limité aux rattachements, absence de promotion de droits, module pédagogique désactivé pour un établissement administratif, départements, helpdesk, documents partagés, événement personnel, parc local/mutualisé/instance, destinataires de messagerie, scolarité d’établissement sur plusieurs départements, écriture refusée depuis un autre établissement.
- Vitest : 222/222. Build du shell réussi (avertissements de taille de chunks). `lint:container` et `doctrine:schema:validate --skip-sync` : OK (le blocage `legacyDiplomes` signalé auparavant n’existe plus).
- PHPStan élargi à Finance, Message et Parcauto : 275 erreurs, toutes présentes sur HEAD sauf 5 avertissements sans effet (propriétés conservées pour la signature testée de `UserPackageResolver`/`StageReglesLegales`, appels nullsafe).

### Anomalies relevées et corrigées le 4 décembre

- Messagerie : les destinataires proposés (`/api/messages/targets`) et l’envoi « tous les enseignants » portaient sur toute l’instance, étudiants et e-mails compris. Ils sont limités au département actif, ou à défaut à l’établissement sélectionné ; les semestres, groupes et étudiants transmis à l’envoi sont filtrés sur le même périmètre.
- Code mort issu des adaptations (dépendances injectées inutilisées, méthodes de voter remplacées) retiré.

### Points ouverts

- `Version20261204105400` est ignorée par Git : la règle `/migrations/*` de `back/.gitignore` s’applique, et les exceptions listent encore les anciens fichiers. Ajouter une exception si cette migration doit être versionnée.
- Aucun fichier de migration ne contient plus la création du schéma multi-établissements ni la reprise des données existantes (établissement des départements, services, personnels, véhicules, réservations et documents). Une installation neuve peut partir de `doctrine:schema:create`. En revanche, l’installation de Troyes en production a besoin d’une migration de reprise avant le déploiement.
- Questionnaire : `ROLE_DIRECTEUR_ETUDES` ne consulte plus les réponses ; un étudiant ne voit que les questionnaires de son département. **Validé par Cyndel le 4 décembre.**
- `scripts/check-multi-etablissements.php` n’a pas été rejoué sur la base de développement ; sa couverture est reprise par le test PHPUnit ci-dessus.

## Travail restant avant validation intégrale

- Terminer la couverture des points d’entrée indiqués dans le tableau, en particulier les requêtes personnalisées et mutations entre structures.
- Valider en base et dans le navigateur les mutations d'affectation et de structure ; définir un éventuel cycle de transfert ou de suppression des structures et d'archivage des établissements.
- Réaliser les scénarios réels multi-établissements, utilisateurs directs, services et habilitations transversales avec données de test isolées/transactionnelles.
- Valider les migrations depuis une installation vierge et une copie de l’historique complet ; les deux compléments sont validés sur la base locale existante, ce qui ne remplace pas ces scénarios.
- Vérifier les parcours navigateur et règles métier de chaque bundle. L’évolution n’est pas encore déclarée prête pour la production.
