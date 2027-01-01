# Rôles et accès

Ce document décrit le système de droits tel qu'il est implémenté aujourd'hui : où les rôles sont enregistrés, comment le serveur calcule les droits d'une personne, quels rôles existent et comment en ajouter un. Il s'adresse aux développeurs.

Documents liés :

- [VOTERS.md](VOTERS.md) : écriture des règles d'autorisation (voters, périmètres, tests à prévoir) ;
- [architecture/multi-etablissements.md](architecture/multi-etablissements.md) : instance, établissements, services, contexte de requête et super-administration ;
- [shared/utils/PERMISSIONS.md](../shared/utils/PERMISSIONS.md) : côté Vue (contexte de sécurité, catalogue des propriétés, responsable de parcours) ;
- [ANNEES_UNIVERSITAIRES.md](ANNEES_UNIVERSITAIRES.md) : le contexte annuel, qui s'ajoute aux droits sans les remplacer.

Les utilisateurs disposent d'une version simplifiée dans l'application : **Profil → Comprendre mes accès** (`/auth/profil/acces`) et, pour le super administrateur et l'administrateur d'établissement, **Configuration → Rôles et accès** (`aide-acces`). Leur contenu vient de `shared/utils/aideAcces.js`.

## 1. Vue d'ensemble

| Notion | Ce qu'il faut savoir |
| --- | --- |
| Comptes | `Personnel` et `Etudiant`. Seul le personnel porte des rôles métier : pour un étudiant, `getEffectivePermissions()` renvoie toujours une liste vide. Les droits d'un étudiant sont écrits dans les voters (ses propres données, ses groupes, les questionnaires où il est invité, son dossier de stage…). |
| Rôle | Une chaîne `ROLE_*` (ou `SUPER_ADMIN`) déclarée par une `PermissionDefinition` dans le provider d'un bundle. Un rôle peut en hériter d'autres. |
| Module (package) | Chaque rôle appartient à un module (`intranet`, `finance`, `stages`, `helpdesk`, `questionnaire`, `unifolio`, `documents`, `parcauto`, `auth`). Un rôle attribué n'a d'effet que si son module est actif sur l'attribution concernée et pour l'établissement (§3.2). `auth` est toujours actif. |
| Habilitation | Un ensemble `permissions` (rôles) + `packages` (modules) enregistré à l'un des quatre niveaux d'attribution (§2). |
| Rôle calculé | `ROLE_TEACHER` et `ROLE_BIATSS` ne s'attribuent pas : ils sont déduits de la personne (§3.5). |
| Autorisation | Toujours décidée par le serveur : voters, extensions de requête, contrôles dans les contrôleurs et processors. L'interface masque ce qui est refusé, mais ce masquage n'a aucune valeur de sécurité. |

## 2. Les quatre niveaux d'attribution

| Niveau | Stockage | Portée réelle |
| --- | --- | --- |
| Instance | `Personnel.instancePermissions` et `Personnel.instancePackages` | Toute l'installation. Seul `SUPER_ADMIN` s'y attribue. Un personnel qui a au moins une permission d'instance peut sélectionner n'importe quel établissement actif. |
| Établissement | `PersonnelEtablissement` (`permissions`, `packages`), rattachement d'un personnel à un établissement | Tout l'établissement, donc tous ses départements et services. Seul niveau des rôles de direction de l'établissement (`ROLE_ETAB_ADMIN`, `ROLE_DIRECTEUR_IUT`, `ROLE_CHEF_SERVICES_ADMINISTRATIFS`, §2.2) et des rôles transverses (`ROLE_SCOLARITE`, `ROLE_RELAI_COMM`, `ROLE_PREVISIONNEL_HRS`, `ROLE_DOCUMENT_MANAGER`, parc automobile). Les rôles de la direction pédagogique d'un département n'y sont pas attribuables. |
| Service | `PersonnelService` (`permissions`, `packages`), rattaché à un `PersonnelEtablissement` et à un `StructureService` | Uniquement les contrôles qui interrogent explicitement le service (§3.6). L'affectation n'est prise en compte que si le service appartient au même établissement que le rattachement (`PersonnelService::coherent()`). |
| Département | `StructureDepartementPersonnel` (`permissions`, `packages`, `responsableParcoursDiplomes`, `defaut`) | Le département de l'affectation. C'est le niveau lu par la plupart des voters. |

### 2.1 Qui attribue, et par quel écran

| Attribution | Écran / endpoint | Qui |
| --- | --- | --- |
| Instance | Configuration → Configuration commune → Habilitations d'instance ; `PUT` et `DELETE /api/organisation/personnels/{id}/habilitations` sans établissement (`OrganisationController`) | Super administrateur |
| Établissement, service, département | Configuration → Établissements → fiche → onglet Personnels ; même endpoint avec `etablissement` | Super administrateur, ou `ROLE_ETAB_ADMIN` de cet établissement (§2.2) |
| Affectation de département (rôles, modules, diplômes du responsable de parcours) | Configuration → Gestion des accès ; `PATCH /api/structure_departement_personnels/{id}` | Super administrateur, ou `ROLE_ETAB_ADMIN` de l'établissement du département, avant et après modification (`ETABLISSEMENT_CONFIGURER`, `AffectationDepartementWriteProcessor`) |
| Direction d'une structure (`ROLE_CHEF_DEPARTEMENT` pour un département, `ROLE_RESP_SERVICE` pour un service) | Fiche établissement → Structures (`PUT /api/organisation/structures/{type}/{id}/direction`), ou membres de la structure en cochant le rôle de direction | Super administrateur, ou `ROLE_ETAB_ADMIN` de l'établissement de la structure (personnels déjà rattachés). Plusieurs personnels peuvent former la direction |
| Membres d'une structure (rôles, modules et, pour le responsable de parcours, diplômes d'une affectation de département ou de service) | Écran « Ma structure » ou fiche établissement → Structures ; `/api/organisation/structures/{type}/{id}/membres` (`StructureMembresController`, voter `STRUCTURE_GERER_MEMBRES`) | Super administrateur, `ROLE_ETAB_ADMIN` de l'établissement (dont `ROLE_DIRECTEUR_IUT` et `ROLE_CHEF_SERVICES_ADMINISTRATIFS`, qui en héritent), direction de la structure, ou pour un département, chef, directeur des études ou assistant de ce département |
| Catégorie du personnel (Enseignant / BIATSS) | Création du personnel, dialogue « Droits et affectations » de la gestion des accès ; `PATCH /api/personnels/{id}` | Voir §3.5 |

Règles appliquées à chaque enregistrement :

- chaque `PermissionDefinition` déclare les niveaux où elle s'attribue (`niveaux` : `instance`, `etablissement`, `service`, `departement`, colonne « Attribution » du §5). `PermissionRegistry::rolesAttribuables()` refuse (400) un rôle inconnu ou attribué à un niveau qu'il ne déclare pas, et retire les rôles calculés. Ce contrôle est appliqué par `OrganisationController` (habilitations), `StructureMembres` (membres d'une structure) et `AffectationDepartementWriteProcessor` (Gestion des accès, `StructureDepartementPersonnel`). À la lecture, `PermissionResolver::resolve()` ignore un rôle enregistré à un niveau qu'il ne déclare pas ;
- `ROLE_RESP_PARCOURS` ne s'attribue que sur une affectation de département avec au moins un diplôme de ce département (Gestion des accès, ou membres de la structure avec `responsableParcoursDiplomes`), par le super administrateur ou le `ROLE_ETAB_ADMIN` de l'établissement ; les habilitations d'établissement le refusent ;
- dans les membres d'une structure, le super administrateur et le `ROLE_ETAB_ADMIN` attribuent tous les rôles du niveau : y cocher ou décocher le rôle de direction désigne ou retire la direction, avec les mêmes effets que la désignation (module `intranet` ajouté au chef de département) ;
- un administrateur d'établissement n'attribue, ne retire et ne modifie aucun des rôles de `UserEffectivePermissionService::ROLES_SUPER_ADMIN_SEUL` (`SUPER_ADMIN`, `ROLE_ETAB_ADMIN`, `ROLE_DIRECTEUR_IUT`, `ROLE_CHEF_SERVICES_ADMINISTRATIFS`), et ne touche pas une habilitation qui en porte déjà un ; il ne travaille que sur des personnels déjà rattachés à son établissement ;
- pour un département, `ROLE_CHEF_DEPARTEMENT`, `ROLE_ADMIN_DEPARTEMENT`, `ROLE_DIRECTEUR_ETUDES` ou `ROLE_ASSISTANT` portés sur l'affectation directe à ce département (`StructureMembres::ROLES_GESTION_DEPARTEMENT`, `gereDepartement()`) donnent les mêmes droits sur ses membres que `ROLE_ETAB_ADMIN` : tous les rôles de niveau département, direction et responsable de parcours (avec ses diplômes) compris, y compris sur sa propre affectation, sans les rôles du super administrateur ni ceux d'un autre niveau ou d'un autre département. Choix assumé du 16/12 : un assistant ou un directeur des études peut ainsi se nommer chef de département. Ils voient ces départements dans « Ma structure » et y retirent tout membre, direction et eux-mêmes compris (`DELETE …/membres/{personnel}`). Le retrait supprime seulement l'affectation au département : ni le compte ni le rattachement à l'établissement. Aucun contrôle n'empêche de retirer le dernier chef du département ;
- pour un département, `ROLE_INTRANET_ADMIN` porté sur l'affectation directe (`StructureMembres::gereIntranetDepartement()`) ouvre « Ma structure » de ce département, limitée aux rôles de l'intranet (`StructureMembres::rolesIntranet()` : rôles de département du module `intranet`, sauf `ROLE_CHEF_DEPARTEMENT` et `ROLE_ADMIN_DEPARTEMENT`). Les autres rôles d'un membre restent tels quels (403 s'ils changent) ; il ne modifie ni la direction ni un administrateur de département, et ne retire qu'un membre qui n'a que des rôles de l'intranet. C'est la seule différence avec `ROLE_ASSISTANT` (décision du 16/12/2026) ;
- la direction d'un service (`ROLE_RESP_SERVICE`) ne peut ni attribuer ni retirer les rôles de `StructureMembres::ROLES_RESERVES` (les précédents, `ROLE_RESP_PARCOURS`, `ROLE_CHEF_DEPARTEMENT`, `ROLE_RESP_SERVICE`), ni modifier un membre de la direction ou un membre qui porte un rôle réservé. Elle n'ajoute que des personnels déjà rattachés à l'établissement.

La direction d'une structure se lit sur l'affectation directe : un rôle hérité (`ROLE_CHEF_DEPARTEMENT` par `ROLE_ETAB_ADMIN`) ou porté au niveau de l'établissement ne fait pas d'une personne la direction (`StructureMembres::estDirection()`).

### 2.2 Administrateur d'établissement (`ROLE_ETAB_ADMIN`)

Attribué par le super administrateur sur le rattachement d'un personnel à un établissement (`PersonnelEtablissement`). Il hérite de `ROLE_CHEF_DEPARTEMENT` et de `ROLE_DOCUMENT_MANAGER`, qui valent alors sur tous les départements de cet établissement si le module `intranet` figure dans les modules du rattachement (§3.1, §3.6). Hors de cet établissement, il ne donne rien ; un établissement désactivé n'est plus administré.

Le contrôle serveur commun est `EtablissementVoter` :

| Attribut | Accordé à |
| --- | --- |
| `CONFIGURATION_ACCES` (sans sujet) | super administrateur, ou administrateur d'au moins un établissement (`UserEffectivePermissionService::accedeConfiguration()`) |
| `ETABLISSEMENT_CONFIGURER` (établissement de la ressource) | super administrateur, ou `ROLE_ETAB_ADMIN` sur le rattachement à **cet** établissement (`administreEtablissement()`). Sans établissement : super administrateur seul. L'en-tête `X-Etablissement` n'intervient jamais. |
| `CAN_EDIT_ETABLISSEMENT` | modification de l'identité d'un établissement existant : super administrateur ou son administrateur ; création : super administrateur seul |

Écrans de Configuration (route front → contrôle serveur) :

| Écran | Portée | Accès |
| --- | --- | --- |
| Accueil Configuration, menu, lien du portail | — | `canAccessConfiguration` (super admin ou admin d'établissement) |
| Établissements : liste | établissement | Liste filtrée par le serveur (`GET /api/organisation/administration` ne renvoie à l'administrateur que ses établissements ; la configuration commune n'y figure qu'en lecture, pour afficher les valeurs héritées, secrets masqués). Création : super admin. |
| Fiche : identité, coordonnées, logo | établissement | `CAN_EDIT_ETABLISSEMENT`. Statut actif, type d'établissement et suppression : super admin (`ApiProperty` et `ETABLISSEMENT_SUPPRIMER`). |
| Fiche : structures (départements, services, direction, membres) | établissement | `ETABLISSEMENT_CONFIGURER` sur l'établissement de la structure (opérations API Platform de `StructureDepartement` et `StructureService`, `OrganisationStructuresController`, `StructureMembresController`) |
| Fiche : personnels et habilitations | établissement | `ETABLISSEMENT_CONFIGURER` ; recherche de personnels limitée aux rattachés de ses établissements |
| Fiche : applications, intégrations, paramètres avancés | établissement | `ETABLISSEMENT_CONFIGURER` sur les propriétés `settings` et `bundles`, puis `EtablissementProcessor` pour l'administrateur : il active ou désactive modules et intégrations et règle les options non sensibles, mais ne modifie, n'ajoute ni ne retire (retour à la valeur commune) aucun champ sensible (403), et n'active pas un module désactivé pour toute l'installation (403). Super admin : tout. |
| Configuration commune, habilitations d'instance | instance | Super admin |
| Années universitaires | instance (`StructureAnneeUniversitaire` n'a pas d'établissement) | Super admin (`CAN_EDIT_ANNEE_UNIV`) |
| Gestion des accès personnels | établissement du contexte (`GET /api/config/personnels`, `OrganisationQueryExtension`) ; filtre `departement` (identifiant ou `aucun`) | `CONFIGURATION_ACCES` ; hors super administrateur, `ROLE_ETAB_ADMIN` de l'établissement du contexte, et seules ses affectations de département sont exposées (`PersonnelConfigProvider`) |
| Gestion des accès étudiants | département | `canAccessConfiguration` ; chaque modification passe par `CAN_EDIT_ETUDIANT` sur l'étudiant |
| Modèles de mails et habillage | instance ou département (`EmailTemplate.departement`), pas d'établissement | Super admin (`EmailTemplateController`) |
| Planificateur de tâches | instance | Super admin |
| Aide « Rôles et accès », documentation des composants | statique | `canAccessConfiguration` |

Champs sensibles : ceux dont le type figure dans `IntegrationCatalog::TYPES_SENSIBLES` (`url`, `secret`), soit aujourd'hui `edusign.apiUrl`, `edusign.apiKey`, `orebut.apiUrl`, `orebut.apiKey`, `edt.apiUrl` et `maquette.apiUrl` (`IntegrationCatalog::cheminsSensibles()`). Une URL d'intégration est sensible parce qu'elle reçoit les appels, avec une clé éventuellement héritée de la configuration commune. Les secrets ne sortent jamais en clair (`IntegrationCatalog::masquer()`, valeur `__secret_defini__`). Une nouvelle intégration déclarée avec ces types est protégée sans autre modification. Les réglages `emails` (dont `reply_to`) et `stage` ne sont pas considérés comme sensibles.

`ROLE_DIRECTEUR_IUT` et `ROLE_CHEF_SERVICES_ADMINISTRATIFS` héritent de `ROLE_ETAB_ADMIN` : ils administrent l'établissement et ajoutent leurs droits propres au parc automobile.

## 3. Calcul des droits effectifs

Les classes centrales sont dans `back/src/Security/` :

| Classe | Rôle |
| --- | --- |
| `PermissionDefinition` | Définition d'un rôle : code, rôle, libellé, module, rôles hérités, accès par défaut avec le module (`defaultAccess`), rôle calculé (`calcule`), niveaux d'attribution (`niveaux`). |
| `PermissionProviderInterface` | Implémentée par un provider par bundle, enregistrée automatiquement (tag `app.permission_provider`, `back/config/services.yaml`). |
| `PermissionRegistry` | Agrège les définitions de tous les providers. |
| `PermissionResolver` | Transforme une liste de rôles attribués + modules en liste de rôles résolus. |
| `UserEffectivePermissionService` | Combine les niveaux d'attribution, le contexte de la requête et les rôles calculés. Point d'entrée de tous les voters. |
| `UserPackageResolver` | Calcule les modules dont dispose une personne (navigation, notifications). |

### 3.1 Résolution d'une liste de rôles (`PermissionResolver::resolve`)

Pour une liste de rôles attribués et une liste de modules :

1. `auth` est ajouté aux modules ; `stage` est lu comme `stages`.
2. `ROLE_RESP_PARCOURS` et les rôles calculés sont retirés de la liste attribuée, ainsi que, si le niveau est indiqué, les rôles qui ne s'attribuent pas à ce niveau. Aucun ancien nom n'est converti : les données sont migrées par `app:roles:migrer` (§10).
3. Les rôles `defaultAccess` des modules actifs sont accordés (`ROLE_FINANCE_VIEW`, `ROLE_STAGE_VIEW`, `ROLE_PARCAUTO_VIEW`). Ils ne s'attribuent à aucun niveau (décision du 17/12/2026) : l'accès de base se donne par les modules (`packages`) de l'habilitation, et `PermissionRegistry::rolesAttribuables()` les retire d'une liste enregistrée.
4. Chaque rôle attribué est accordé si son module est actif.
5. L'héritage est déroulé récursivement. Un rôle hérité n'est accordé que si son module est actif ; il n'est jamais `ROLE_RESP_PARCOURS` ni un rôle calculé.

`resolveForEtablissement()` applique en plus l'état de l'établissement : un établissement inactif ne donne aucun rôle, et seuls les modules actifs pour l'établissement sont conservés. `resolveForDepartment()` résout l'affectation dans l'établissement de son département et ajoute `ROLE_RESP_PARCOURS` uniquement si un diplôme est fourni et couvert par l'affectation (§3.7).

### 3.2 Modules actifs pour un établissement

`EtablissementSettingsService::bundleActif()` : `auth` et `core` sont toujours actifs ; un module désactivé dans `InstanceConfiguration` l'est partout ; sinon la valeur explicite de `Etablissement.bundles` s'applique ; à défaut, un module pédagogique n'est actif que dans un établissement pédagogique. Indépendamment des droits, `ContexteEtablissementListener` refuse toute route d'un module désactivé pour l'établissement courant (« Application désactivée pour cet établissement »). Le super administrateur accède à tous les modules, même désactivés pour l'établissement ou pour toute l'installation : `UserPackageResolver` les lui donne tous et le listener ne le limite pas (décision du 17/12/2026). Côté front, chaque route d'un module porte son package (`packages/shell/assets/router/index.js`) et le garde refuse à un personnel un module absent de ses packages ; la topbar et le Portail n'affichent que ces packages.

**Module Formations (`formation`).** Il ne s'attribue à personne : `UserPackageResolver` le donne au super administrateur et aux fonctions qui consultent les formations (`ROLE_ADMIN_DEPARTEMENT` et qui en hérite, `ROLE_ASSISTANT`, `ROLE_INTRANET_ADMIN`, `ROLE_DIRECTEUR_ETUDES`, `ROLE_NOTES_MANAGER`, `ROLE_SCOLARITE`, responsable de parcours avec un diplôme), dans le contexte courant. Il n'ouvre que la consultation : les écritures restent jugées par les voters.

### 3.3 Contexte de la requête : établissement et département actifs

| Élément | Source | Contrôle |
| --- | --- | --- |
| Établissement courant | En-tête `X-Etablissement` ; à défaut, le premier établissement actif des rattachements, puis des affectations de département (`getDefaultEtablissement()`) | `ContexteEtablissement::courant()` vérifie que l'établissement fait partie des établissements accessibles, sinon 403. Accessibles : tous les établissements actifs pour le super administrateur et pour un personnel qui a une permission d'instance ; sinon ceux de ses rattachements et de ses affectations. |
| Département actif | En-tête `X-Departement` ; à défaut, l'affectation `defaut` de l'établissement courant, sinon la première (`getActiveDepartementPersonnel()`) | `getActiveDepartment()` exige un département de l'établissement courant et accessible à la personne, sinon 400 ou 403. |

Un en-tête choisit un contexte parmi ceux auxquels la personne a déjà accès ; il ne donne jamais de droit. Les rôles ne viennent que des habilitations de la personne.

### 3.4 Droits effectifs : `getEffectivePermissions()`

```
rôles d'instance          resolve(instancePermissions, instancePackages)
+ département actif       resolveForDepartment(affectation active)
+ établissement courant   resolveForEtablissement(rattachement à cet établissement)   – SUPER_ADMIN retiré
+ SUPER_ADMIN             si isSuperAdmin() (appel sans sujet)
+ rôles calculés          ROLE_TEACHER / ROLE_BIATSS (§3.5)
= liste plate utilisée par hasPermission(), hasAnyPermission(), /api/me/security-context
```

Les affectations de service n'entrent pas dans cette liste. Les affectations des autres départements non plus : la liste plate dépend du département actif. C'est pourquoi une écriture sur une ressource départementale ne doit pas s'appuyer sur `hasPermission()` mais sur les variantes ciblées (§3.6).

`isSuperAdmin()` est vrai si et seulement si `SUPER_ADMIN` figure dans les permissions d'instance. Il ne dépend pas du département actif.

### 3.5 Catégorie du personnel et rôles calculés

La catégorie statutaire (`Personnel.categorie`, `App\Enum\CategoriePersonnelEnum` : `ENSEIGNANT`, `BIATSS` ou vide = à renseigner) est un attribut de la personne, pas une habilitation. `UserEffectivePermissionService::getRolesCalcules()` en déduit :

- `ROLE_BIATSS` : catégorie BIATSS ;
- `ROLE_TEACHER` : catégorie Enseignant, ou au moins un prévisionnel de la personne sur l'année universitaire active (`PersonnelRepository::aActiviteEnseignement()`, une requête au plus par personne et par requête HTTP). Un BIATSS qui enseigne a donc les deux rôles.

Conséquences :

- ces rôles ne dépendent ni du département actif, ni des modules, ni de l'établissement ;
- ils sont déclarés avec `calcule: true` dans `CorePermissionProvider` : le catalogue `GET /api/security/permissions` les marque ainsi, la gestion des accès ne les propose pas, `PermissionResolver` les ignore s'ils figurent encore dans une habilitation historique, et ils sont retirés à chaque nouvel enregistrement. Les anciennes valeurs restent dans les colonnes JSON ;
- ils figurent dans les permissions effectives, mais pas dans les contrôles ciblés (`hasAnyPermissionInDepartment()`…), qui ne lisent que les habilitations. Un contrôle sur `ROLE_TEACHER` doit donc passer par `hasPermission()` ou `isTeacher()` ;
- usages serveur actuels : section « Mon activité » du tableau de bord (`IntranetDashboardService`), avancement des enseignements (`AvancementEnseignementService`), accès et correction Portfolio (`UnifolioVoter`, `EvaluateurAcces`), circuit de validation du parc automobile (`ParcautoVoter` : la demande d'un enseignant non BIATSS est décidée par le directeur de l'IUT, les autres par le chef des services administratifs) ;
- la saisie des notes, les plans de cours et le prévisionnel ne dépendent pas de `ROLE_TEACHER` : ils reposent sur la désignation de la personne (`ScolEvaluation.personnelAutorise`, intervenants du prévisionnel, responsables du plan de cours).

Modification de la catégorie : `ApiProperty(securityPostDenormalize: CAN_EDIT_PERSONNEL_CATEGORIE)` sur le champ. Le voter (`PersonnelVoter`) l'accorde au super administrateur et à un personnel qui a `ROLE_CHEF_DEPARTEMENT` dans **chacun** des départements du personnel concerné. Contrairement au reste de la fiche (`CAN_EDIT_PERSONNEL`, qui autorise aussi la personne elle-même), un personnel sans ces rôles ne modifie pas sa propre catégorie ; un chef de département remplit la condition pour lui-même. Un personnel enregistré sans affectation de département n'est modifiable que par le super administrateur ; à la création, le rôle est vérifié sur le département actif.

Filtres de `GET /api/personnels` (`PersonnelFilter`) : `enseignant=true` applique la règle de `ROLE_TEACHER` (catégorie Enseignant ou prévisionnel sur l'année active, quel que soit le département du prévisionnel), `biatss=true` la catégorie BIATSS. Combinés à `departement`, ils ne gardent que les personnels affectés à ce département.

Reprise des données (`back/migrations/Version20261210150000.php`) : la catégorie est d'abord déduite du statut lorsqu'il est univoque (MCF, PU, PR, ATER, PRAG, PRCE, ENSAM, DO, vacataire, PRO, Profession, PEPS, PRCACDD → Enseignant ; BIATSS, IE, TEC, ADM → BIATSS). Si le statut est ambigu (ASS, contractuel, CONTRAC, Autre) ou absent, un seul des anciens rôles sur les habilitations (instance, établissement, départements) décide : `ROLE_TEACHER` seul → Enseignant, `ROLE_BIATSS` seul → BIATSS. Sinon la catégorie reste vide. `php bin/console app:personnel:categorie-rapport` (lecture seule) liste les catégories à renseigner et, pour information, les statuts contredits par les anciens rôles. La reprise Intranet V3 (`PersonnelMigrator`) déduit aussi la catégorie du statut si elle est vide.

### 3.6 Contrôles ciblés sur une ressource

| Méthode | Accorde si l'un des rôles demandés est résolu… |
| --- | --- |
| `hasAnyInstancePermission($user, $roles)` | dans les permissions d'instance |
| `hasAnyPermissionInEtablissement($user, $roles, $etablissement)` | dans les permissions d'instance (filtrées par les modules de l'établissement) ou dans le rattachement à cet établissement |
| `hasAnyPermissionInDepartment($user, $roles, $departement, $sujet)` | au niveau établissement du département (donc aussi instance), ou dans l'affectation à ce département ; pour un département sans établissement, au niveau instance. Le sujet sert à évaluer `ROLE_RESP_PARCOURS`. |
| `hasAnyPermissionForResource($user, $roles, $sujet)` | comme ci-dessus, sur le département déduit du sujet par `DepartmentScope`. Une nouvelle entité sans rattachement utilise le département actif ; une entité enregistrée sans département ne donne aucun droit local. |
| `hasAnyPermissionForTeaching($user, $enseignement, $roles)` | sur **chacune** des UE de l'enseignement (un enseignement partagé exige le droit dans tous ses départements) |
| `hasAnyPermissionInService($user, $roles, $service)` | au niveau établissement du service, ou dans l'affectation à ce service |
| `etablissementIdsAvecRoles($user, $roles, $inclureDepartements)` | renvoie les établissements où la personne a ces rôles, pour filtrer une requête de collection |

Les rôles d'un service ne servent aujourd'hui qu'à deux usages :

- `ROLE_RESP_SERVICE` : direction du service (gestion de ses membres, `StructureMembresVoter`) et métadonnée de navigation (`servicesDiriges()`) ;
- `ROLE_HELPDESK_AGENT` / `ROLE_HELPDESK_ADMIN` : traitement des tickets des catégories rattachées au service (`TicketVoter`, filtre des tickets dans `DepartmentCollectionAccessExtension`).

Tout autre rôle posé sur un service est enregistré mais n'a pas d'effet. Les modules d'une affectation de service sont en revanche ajoutés aux modules de la personne par `UserPackageResolver` (affichage des applications).

### 3.7 Responsabilités à périmètre : `getScopedPermissions()`

- `ROLE_RESP_PARCOURS` : jamais présent dans la liste plate ni obtenu par héritage. Il n'est accordé que pour un sujet dont `DiplomeScope` identifie un diplôme couvert par `responsableParcoursDiplomes` de l'affectation, du même département, avec le module `intranet`. `getScopedPermissions()` transmet au front la liste des diplômes de l'affectation active (`diplomeIds`).
- `ROLE_RESP_SERVICE` : `getScopedPermissions()` transmet les services actifs dirigés (`serviceIds`).

Ces métadonnées servent à la navigation ; l'autorisation reste décidée par les voters.

## 4. Filtrage des collections et visibilité

Un vote sur un objet ne filtre pas une liste. Trois mécanismes complètent les voters :

| Mécanisme | Effet |
| --- | --- |
| `App\Organisation\OrganisationQueryExtension` (collections et items API Platform) | Limite les ressources inscrites dans `PerimetreOrganisationRegistry` à l'**établissement courant**. Sans établissement courant, rien n'est renvoyé (sauf sa propre fiche personnel et ses événements EDT personnels). S'applique à tous, super administrateur compris. |
| `App\Doctrine\DepartmentCollectionAccessExtension` | Filtre selon les rôles et les départements : étudiants, dossiers et notes de scolarité, stages, périodes de stage, questionnaires et invitations, tickets helpdesk. Le super administrateur n'est pas filtré. |
| `FinanceBundle\Doctrine\FinanceVisibiliteExtension` | Visibilité des demandes d'achat et réceptions (§6). |

Les contrôleurs, providers, exports, widgets, comptages et notifications personnalisés appliquent leur propre périmètre : ces extensions ne les couvrent pas.

Super administrateur : les voters du noyau lui accordent tout, il peut sélectionner n'importe quel établissement actif et il voit donc les données métier de tous les établissements, un établissement à la fois. Les écrans `/api/organisation/*` lui sont réservés, sauf ceux qui portent sur un établissement, ouverts à son administrateur (§2.2).

## 5. Catalogue des rôles

Ce catalogue reprend une à une les `PermissionDefinition` des providers : 34 rôles. Un code n'a qu'un sens : aucun alias ni nom historique n'est converti à la lecture. Le libellé est celui du registre, affiché dans les écrans d'attribution. `tests/Security/CatalogueRolesDocumentationTest.php` vérifie que chaque rôle défini y figure avec son libellé, son module et ses héritages, et qu'aucun rôle cité dans ce document, dans `aideAcces.js`, dans `roleCatalog.js` ou dans `PERMISSIONS.md` n'est inconnu du registre.

- « Attribution » : niveaux déclarés par le rôle (`niveaux`), seuls acceptés par le serveur (§2.1). L'écran des membres ne couvre que département et service, et la direction d'une structure n'y attribue pas les rôles réservés.
- « Portée lue par le serveur » : où le rôle produit son effet. « Dépt » = département de la ressource ; les rôles de la direction pédagogique (chef, directeur des études, assistant, notes, absences, EDT, Edusign) ne s'attribuent qu'à un département ; pour agir sur tous les départements d'un établissement, `ROLE_ETAB_ADMIN` en hérite (§2.2). Un rôle de module accordé au niveau établissement vaut pour tous les départements de l'établissement (§3.4, §3.6). « Liste plate » = `getEffectivePermissions()` (§3.4).
- Chaque rôle attribuable déclare aussi sa fonction métier (`PermissionDefinition::GROUPES` : Direction, Pédagogie et scolarité, Communication, puis un groupe par module). Les écrans d'attribution regroupent les rôles par niveau, puis par fonction ; `/api/security/permissions` expose `groupe`, `groupeLibelle`, `groupeOrdre` et les indicateurs `reserveSuperAdmin` / `reserveDirection`, qui guident l'interface sans remplacer les contrôles serveur.
- Un rôle n'existe que si un contrôle serveur le lit. Seule exception : `ROLE_EDUSIGN`, conservé sans effet jusqu'à la fonctionnalité Edusign.

### 5.1 Noyau (`back/src/Security/CorePermissionProvider.php`)

| Rôle | Libellé (registre) | Module | Hérite de | Attribution | Portée lue par le serveur | Effet serveur |
| --- | --- | --- | --- | --- | --- | --- |
| `SUPER_ADMIN` | Super administrateur | intranet | — | Instance | Toute l'installation | Tout. |
| `ROLE_ETAB_ADMIN` | Administrateur de l’établissement | auth | `ROLE_CHEF_DEPARTEMENT`, `ROLE_DOCUMENT_MANAGER` | Établissement | Établissement | Configuration de son établissement (§2.2) ; par héritage, chef de département sur tous ses départements et gestion des documents d'établissement. |
| `ROLE_DIRECTEUR_IUT` | Directeur de l’IUT | intranet | `ROLE_ETAB_ADMIN` | Établissement | Établissement ; liste plate pour le parc automobile | Administration de l'établissement ; `isDirectionIut()`, section « IUT » du tableau de bord ; parc automobile : arbitrage des demandes des enseignants, validation automatique de ses demandes. |
| `ROLE_CHEF_SERVICES_ADMINISTRATIFS` | Chef des services administratifs | intranet | `ROLE_ETAB_ADMIN` | Établissement | Établissement ; liste plate pour le parc automobile | Administration de l'établissement ; `isDirectionIut()` ; parc automobile : gestion, entretien, arbitrage des demandes des BIATSS. |
| `ROLE_CHEF_DEPARTEMENT` | Chef de département | intranet | `ROLE_ADMIN_DEPARTEMENT` | Département | Dépt | Direction du département (gestion des membres, `StructureMembres::estDirection()`) ; tous les droits de l'administrateur de département ; résultats des questionnaires (direction : chef et directeur des études). N'hérite pas de `ROLE_SCOLARITE`. |
| `ROLE_ADMIN_DEPARTEMENT` | Administrateur de département | intranet | `ROLE_DIRECTEUR_ETUDES`, `ROLE_ASSISTANT`, `ROLE_NOTES_MANAGER`, `ROLE_ABSENCE`, `ROLE_EDT` | Département | Dépt | Administration du département déléguée par le chef (décision du 16/12/2026), sans être la direction : gestion complète du département, suppressions comprises (structure, personnel, étudiants, scolarité, absences, justificatifs, évaluations, APC…), nommé dans chaque voter ; sous-commissions et export des listings (`CAN_EDIT_SEMESTRE`) ; documents, stages et actualités du département ; gestion des membres dans « Ma structure ». |
| `ROLE_DIRECTEUR_ETUDES` | Directeur des études | intranet | — | Département | Dépt | Scolarité, absences, justificatifs, structure (années, semestres, groupes), enseignements, prévisionnel, plans de cours, progression EDT, résultats des questionnaires ; lecture des évaluations et des notes (reprise de l'ancien rôle « Personnel permanent », §5.3). |
| `ROLE_RESP_PARCOURS` | Responsable de parcours | intranet | — | Département, avec au moins un diplôme du département (Gestion des accès ou membres de la structure) | Dépt, diplômes désignés | Comme le directeur des études et la gestion des notes, limité aux ressources de ses diplômes (§3.7). |
| `ROLE_SCOLARITE` | Scolarité | intranet | — | Établissement | Tous les départements de l'établissement | Lecture seule des dossiers étudiants : fiche, scolarité, inscriptions (qui exposent moyenne et décision), groupes, absences, justificatifs ; export des listings et émargements ; section « Formations » du tableau de bord. Ni notes, ni sous-commissions, ni stages, ni écriture. |
| `ROLE_ASSISTANT` | Assistant de formation | intranet | `ROLE_NOTES_MANAGER`, `ROLE_ABSENCE`, `ROLE_EDT` | Département | Dépt | Poste BIATSS du département. Administration de l'intranet du département (`CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET`, décision du 16/12/2026) : maquette, configuration et actualités du département, fiches étudiants, fiche des personnels du département (ni catégorie ni suppression du compte), scolarité, groupes, enseignements, plans de cours, APC, notes, absences, EDT, prévisionnel et heures de tout le département, suppressions de l'intranet hors contenu synchronisé ; lance les synchronisations ORéOF. Attribue tous les rôles du département dans « Ma structure ». Ni stages, ni documents, ni résultats des questionnaires. |
| `ROLE_INTRANET_ADMIN` | Administrateur de l’intranet | intranet | `ROLE_NOTES_MANAGER`, `ROLE_ABSENCE`, `ROLE_EDT` | Département | Dépt | Fonction facultative d'un enseignant (décision du 16/12/2026). Mêmes droits que `ROLE_ASSISTANT`, déclarés à part pour évoluer indépendamment, sauf le prévisionnel et les heures (HRS), auxquels il n'a pas accès (décision du 16/12/2026), et dans « Ma structure » : n'attribue que les rôles de l'intranet, ni la direction, ni l'administrateur de département, ni les rôles des autres modules (§2.1). |
| `ROLE_NOTES_MANAGER` | Responsable des notes | intranet | — | Département | Dépt | Toutes les évaluations et notes du département ; suppression des évaluations et notes. |
| `ROLE_ABSENCE` | Responsable des absences | intranet | — | Département | Dépt de la ressource | Absences et justificatifs : lecture, saisie et modification, sans suppression (`PostVoter`). |
| `ROLE_EDT` | Responsable des emplois du temps | intranet | — | Département | Dépt | Crée, modifie et supprime les cours de l'EDT ; progression. |
| `ROLE_RELAI_COMM` | Référent communication | intranet | — | Établissement | Tous les départements de l'établissement | Actualités des départements (`StructureVoter::CAN_MANAGE_DEPARTEMENT_ACTUALITE`). |
| `ROLE_EDUSIGN` | Référent Edusign | intranet | — | Département | — | Aucun aujourd'hui (conservé pour la fonctionnalité Edusign). |
| `ROLE_PREVISIONNEL_HRS` | Heures du prévisionnel (HRS) | intranet | — | Établissement | Établissement | Lecture du prévisionnel et lecture, création et modification des heures (HRS) de l'établissement, sans suppression ni modification du prévisionnel (`PrevisionnelVoter`, décision du 16/12/2026). Distinct du service financier. |
| `ROLE_DOCUMENT_MANAGER` | Gestion des documents | documents | — | Établissement | Établissement | Gestion des documents d'établissement (`DocumentVoter`). |
| `ROLE_RESP_SERVICE` | Responsable de service | auth | — | Service ; désigné comme direction d'un service (§2.1) | Service | Direction du service (§3.6). Désigné par le super administrateur ou l'administrateur d'établissement. |
| `ROLE_PARCAUTO_VIEW` | Accès au parc automobile | parcauto | — | Accordé par défaut avec le module, non attribuable | Liste plate | Accès au parc automobile. |
| `ROLE_PARCAUTO_MANAGER` | Gestionnaire du parc automobile | parcauto | `ROLE_PARCAUTO_VIEW` | Établissement | Liste plate | Gestion complète du parc. |
| `ROLE_PARCAUTO_ENTRETIEN` | Entretien du parc automobile | parcauto | `ROLE_PARCAUTO_VIEW` | Établissement | Liste plate | Entretien des véhicules. |
| `ROLE_TEACHER` | Enseignant | intranet | — | Calculé, jamais attribué | Personnel | §3.5 |
| `ROLE_BIATSS` | BIATSS | intranet | — | Calculé, jamais attribué | Personnel | §3.5 |

### 5.2 Modules (`packages/<module>/src/Security/*PermissionProvider.php`)

| Rôle | Libellé (registre) | Module | Hérite de | Attribution | Portée lue par le serveur | Effet serveur |
| --- | --- | --- | --- | --- | --- | --- |
| `ROLE_FINANCE_VIEW` | Accéder aux finances et suivre ses demandes | finance | — | Accordé par défaut avec le module, non attribuable | — | Accès au module, suivi de ses demandes. |
| `ROLE_FINANCE_DEMANDEUR` | Créer des demandes d’achat | finance | `ROLE_FINANCE_VIEW` | Département, service, établissement | Dépt (service : tous) | Crée des demandes dans ses départements (ou pour un service, dans n'importe lequel). |
| `ROLE_FINANCE_VALIDEUR` | Donner un avis sur les demandes d’achat du département | finance | `ROLE_FINANCE_VIEW` | Département, établissement | Dépt | Voit les demandes de ses départements et rend l'avis de l'étape 1. |
| `ROLE_FINANCE_MANAGER` | Gestionnaire financier (établissement ou service : toutes les demandes de l’établissement ; département : celles du département) | finance | `ROLE_FINANCE_VIEW`, `ROLE_FINANCE_DEMANDEUR` | Département, service, établissement | Selon affectation | Service financier (§6). |
| `ROLE_STAGE_VIEW` | Voir les stages | stages | — | Accordé par défaut avec le module, non attribuable | Dépt | Lecture des stages du département. |
| `ROLE_STAGE_MANAGER` | Responsable des stages | stages | `ROLE_STAGE_VIEW` | Département, établissement | Dépt de la ressource | Périodes, dossiers, avenants, soutenances du département. |
| `ROLE_HELPDESK_AGENT` | Agent de support | helpdesk | — | Département, service, établissement | Établissement, service ou dépt | Traite les tickets de son périmètre. |
| `ROLE_HELPDESK_ADMIN` | Administrateur Helpdesk | helpdesk | `ROLE_HELPDESK_AGENT` | Département, service, établissement | Idem | Administration du helpdesk. |
| `ROLE_QUESTIONNAIRE_MANAGER` | Administrateur Questionnaires | questionnaire | — | Département, établissement | Dépt | Seul rôle qui crée, modifie, publie et supprime les questionnaires du département ; consulte les résultats. |
| `ROLE_REFERENT_PORTFOLIO` | Référent Portfolio | unifolio | — | Département, établissement | Dépt | Campagnes, modèles, grilles, évaluations. |
| `ROLE_PORTFOLIO_CORRECTOR` | Correcteur de portfolios | unifolio | — | Département, établissement | Dépt | Évalue les portfolios. |
| `ROLE_PORTFOLIO_PUBLISHER` | Responsable publication | unifolio | — | Département, établissement | Dépt | Publie les portfolios. |

Aucun rôle de module ne s'attribue au niveau de l'instance : les chemins de code qui lisent encore des permissions d'instance pour un module (documents, finances, helpdesk, parc automobile) ne servent plus qu'au super administrateur.

### 5.3 Anciens rôles

Supprimés le 14/12/2026 et repris par `app:roles:migrer` (§10) : `ROLE_ADMIN` et `ROLE_CHEF_DEPT` → `ROLE_CHEF_DEPARTEMENT` ; `ROLE_COMPTA` et `ROLE_COMPTABILITE` → `ROLE_PREVISIONNEL_HRS` ; `ROLE_QUALITE` → `ROLE_QUESTIONNAIRE_MANAGER` ; `ROLE_CHEF_SERVICE_GENERAL` → `ROLE_PARCAUTO_ENTRETIEN` ; `ROLE_NOTE` et `ROLE_RESP_NOTES` → `ROLE_NOTES_MANAGER` ; `ROLE_STAGE` → `ROLE_STAGE_MANAGER` ; `ROLE_SUPER_ADMIN` → `SUPER_ADMIN` d'instance. `ROLE_SCOLARITE` et `ROLE_RELAI_COMM` posés sur un département passent au rattachement d'établissement (rapport « élargis »). Retirés sans équivalent : `ROLE_PERMANENT` (ses lectures sont reprises par `ROLE_DIRECTEUR_ETUDES`), `ROLE_DIRECTION`, `ROLE_DIRECTEUR_ADJOINT_IUT`, `ROLE_INFORMATIQUE`, `ROLE_REFERENT`, `ROLE_REFERENT_INTRANET`, `ROLE_REFERENT_PROJET`, `ROLE_EMAIL_ADMIN`, `ROLE_PERSONNEL`, `ROLE_ETUDIANT`. La table de correspondance est `App\Security\MigrationRoles::CORRESPONDANCES`.

Règles communes hors rôles : tout compte connecté peut créer un ticket, modifié par son auteur ou un agent ; un étudiant crée et modifie son dossier de stage et ses avenants ; les étudiants répondent aux questionnaires où ils sont invités.

## 6. Module Finances

### Qui est le service financier ?

Selon FinanceVoter::rolePourCommande, un gestionnaire financier affecté à un département gère les demandes de ce département. Une affectation à un établissement ou à l’un de ses services couvre toutes les demandes de cet établissement.

| Action | Demandeur | Valideur | Service financier | Super admin |
| --- | :-: | :-: | :-: | :-: |
| Créer une demande (département) | dans ses départements | non | seulement s'il a aussi le rôle demandeur du département | oui |
| Créer une demande (service) | rôle demandeur quelque part | non | oui | oui |
| Voir une demande | les siennes | celles de ses départements | **toutes** | toutes |
| Modifier / déposer le PDF signé | brouillon, soumise | non | jusqu'à la clôture | oui |
| Avis de l'étape 1 | non | département | demandes de service | oui |
| Constater le service fait (bons de livraison) | oui | non | oui | oui |
| Viser chaque réception, code MIGO | non | non | oui | oui |
| Vérification, engagement, transmission, certification, facture, paiement, clôture | non | non | oui | oui |
| Supprimer | son brouillon | non | à tout statut | oui |
| Fournisseurs, TVA | non | non | oui | oui |
| Notifications et récapitulatif | les siennes | département | **toutes les demandes en cours** | oui |

Attention : un rôle gestionnaire donné par erreur dans un seul département ouvre toutes les demandes. À réserver à l'équipe financière.

Imputation : une demande est imputée à un **département** (rempli d'après la personne connectée) **ou** à un **service** (jamais les deux). Une demande de service est déposée par une personne autorisée de l'établissement et instruite par le service financier.

## 7. Matrice par domaine

`●` écriture · `○` lecture · `—` aucun accès au titre de ce rôle. Le super administrateur a tout. Les droits valent dans le département de la ressource ; « Resp. parcours » se limite aux ressources de ses diplômes. `ROLE_CHEF_DEPARTEMENT` cumule en plus les droits des rôles qu'il hérite (administrateur de département, directeur des études, assistant, notes, absences, emplois du temps) ; la colonne « Chef dépt » vaut aussi pour `ROLE_ADMIN_DEPARTEMENT`, hors qualité de direction et résultats des questionnaires. La colonne « Assistant » vaut aussi pour `ROLE_INTRANET_ADMIN`. Suppression du contenu alimenté par la synchronisation avec les outils externes (diplômes, PN, années, semestres, UE, enseignements, groupes, référentiels de compétences APC) : super administrateur seulement (décision du 16/12/2026). « Scolarité » est attribuée à l'établissement et vaut dans tous ses départements, en lecture seule.

| Domaine | Chef dépt | Dir. études | Resp. parcours | Scolarité (étab.) | Assistant (admin. intranet sauf prévisionnel et HRS) | Notes |
| --- | :-: | :-: | :-: | :-: | :-: | :-: |
| Structure (diplômes, PN, années, semestres, UE, groupes) — lecture ouverte ; suppression : super admin | ● | ● années, semestres, groupes | ● diplômes, semestres, UE | — | ● | — |
| Fiche d'un personnel (catégorie et suppression du compte : chef dépt seul) | ● | — | — | — | ● | — |
| Étudiants (fiche) — lecture : tout personnel | ● | — | — | ○ | ● | — |
| Scolarité (dossiers, inscriptions) | ● | ● | ● | ○ | ● | — |
| Évaluations | ● | ○ | ● | — | ● | ● |
| Notes | ● | ○ | ● | — | ● | ● |
| Absences | ● | ● | — | ○ | ● | — |
| Justificatifs | ● | ● | — | ○ | ● | — |
| Enseignements — lecture ouverte ; suppression : super admin | ● | ● | ● | — | ● | — |
| APC (référentiels) — lecture ouverte ; suppression (hors parcours) : super admin | ● | — | ● | — | ● | — |
| Prévisionnel | ● | ● | ● | — | ● | — |
| Heures (HRS) | ● | ● | ○ | — | ● | — |
| Plans de cours | ● | ● | ● | — | ● | — |
| Progression EDT | ● | ● | — | — | ● | — |
| Questionnaires (résultats) | ○ | ○ | ○ ses diplômes | — | — | — |
| Stages | ● | — | — | — | — | — |
| Documents du département | ● | — | — | — | — | — |
| Actualités du département | ● | — | — | — | ● | — |

Droits portés par un autre rôle ou par une désignation :

- cours de l'EDT : `ROLE_EDT` (hérité par `ROLE_CHEF_DEPARTEMENT`, `ROLE_ASSISTANT` et `ROLE_INTRANET_ADMIN`) en écriture ; tout personnel les lit, un étudiant ceux de ses groupes ;
- questionnaires : création, modification, publication et suppression par `ROLE_QUESTIONNAIRE_MANAGER` ; l'auteur lit le sien ;
- absences et justificatifs : `ROLE_ABSENCE` les lit, les saisit et les modifie dans son département, sans les supprimer ;
- stages : `ROLE_STAGE_MANAGER` gère (périodes comprises : modification et suppression dans le département de la période), `ROLE_STAGE_VIEW` lit ;
- heures (HRS) : `ROLE_PREVISIONNEL_HRS` lit le prévisionnel et gère les heures dans son établissement ; création et modification par la direction du département et l'assistant, suppression par l'administrateur de département et l'assistant, toujours dans le département du diplôme de la ligne (`CAN_EDIT_HRS`, `CAN_DELETE_HRS`) ;
- actualités : `ROLE_RELAI_COMM` (établissement) gère celles de tous les départements de son établissement ;
- affectations et rôles : super administrateur, administrateur d'établissement dans son établissement, ou direction de la structure pour ses membres (§2.1, §2.2) ; l'administrateur de l'intranet pour les seuls rôles de l'intranet ;
- synchronisations ORéOF (programme et référentiel de compétences, `/api/oreof/*/synchronisation`) : `CAN_EDIT_DIPLOME`, donc administration de l'intranet du département et responsable de parcours pour ses diplômes ;
- évaluations et notes : le personnel désigné sur l'évaluation (`personnelAutorise`, intervenants) la lit, la modifie et saisit ses notes ; la modification d'une évaluation par un rôle de gestion exige en plus que le département actif soit celui de l'évaluation ;
- prévisionnel et heures (HRS) : chaque personnel lit les siens ; la direction du département (chef, administrateur de département, directeur des études) et l'assistant lisent ceux de tous les enseignants du département, le responsable de parcours ceux de ses diplômes, `ROLE_PREVISIONNEL_HRS` ceux de son établissement ; l'administrateur de l'intranet n'y a pas accès (décision du 16/12/2026, `PrevisionnelVoter`, `PrevisionnelCollectionAccessExtension`) ; plans de cours : responsables du plan et intervenants du prévisionnel écrivent.

La matrice résume les voters ; pour une décision précise, lire le voter du domaine (§8).

## 8. Voters

Les voters se trouvent dans `back/src/Security/` pour le noyau et dans `packages/*/src/Security/` (ou `Security/Voter/`) pour les modules.

| Domaine | Voters |
| --- | --- |
| Établissements, structures, membres | `EtablissementVoter` (lecture, Configuration, modification, suppression), `StructureVoter` (départements, diplômes, PN, années, semestres, UE, groupes, actualités), `StructureMembresVoter` |
| Personnel | `PersonnelVoter` (fiche, catégorie, suppression) |
| Étudiants, scolarité, évaluations, notes, absences | `PostVoter` |
| Enseignements et APC | `ScolariteVoter`, `ApcVoter` |
| EDT et salles | `EdtVoter`, `SalleVoter` |
| Transversal | `UserTypeVoter`, `GlobalVoter`, `DepartmentPermissionVoter`, `DiplomePermissionVoter`, `DashboardLayoutVoter` |
| Intranet | `PrevisionnelVoter`, `PlanCoursVoter` (`packages/intranet-bundle/src/Security/Voter/`) |
| Modules | `FinanceVoter`, `DocumentVoter`, `TicketVoter`, `QuestionnaireVoter`, `StageVoter`, `ParcautoVoter` |
| Portfolio | `UnifolioVoter`, `CampagneVoter`, `ModeleVoter`, `GrilleVoter`, `PortfolioVoter`, `TraceVoter`, `AutoEvaluationVoter`, `EvaluationVoter`, `PublicationVoter` |

Conventions (détail dans [VOTERS.md](VOTERS.md)) :

- passer au voter l'objet métier ; déduire le département par `DepartmentScope::fromSubject()` et le diplôme par `DiplomeScope::fromSubject()`, à partir des relations propriétaires ;
- vérifier une écriture avec `hasAnyPermissionForResource()` / `hasAnyPermissionInDepartment()`, jamais avec la seule liste plate ; contrôler l'objet avant et après dénormalisation si son rattachement peut changer ;
- pour une ressource d'établissement ou de service, utiliser `hasAnyPermissionInEtablissement()` / `hasAnyPermissionInService()` ;
- filtrer les collections en requête, avant pagination.

## 9. Côté front

| Élément | Rôle |
| --- | --- |
| `GET /api/me/security-context` (`SecurityController`) | Renvoie `permissions` (= `getEffectivePermissions()`), `packages`, `currentDepartment`, `departments`, `instancePermissions`, `scopedPermissions` et `etablissementsAdministres` (identifiants des établissements où la personne a `ROLE_ETAB_ADMIN`). |
| `useUsersStore` (`shared/stores/user_stores/userStore.js`) | `rolesActifs` : permissions résolues, seulement si le contexte chargé correspond au département sélectionné. `hasRole(role)` : faux pour un étudiant ; `ROLE_RESP_PARCOURS` et `ROLE_RESP_SERVICE` sont lus dans `scopedPermissions`. Propriétés `isXxx` (`isChefDepartement`, `isEnseignant`…). |
| Simulation de rôles | Menu « Rôles » du bandeau, affiché au super administrateur (`AppTopbar.vue`) ; `temporaryRoles` remplace les rôles pour l'affichage uniquement, le serveur applique toujours les droits réels. |
| `shared/utils/roleCatalog.js` | Correspondance propriété Vue ↔ rôle serveur, liste des rôles simulables. |
| `shared/utils/permissions.js` | Permissions composites (`canManageStructureMembers`, `canAccessConfiguration`…) : une liste de propriétés ou de rôles. `isEtabAdmin` vient de `etablissementsAdministres` (ou de la simulation de `ROLE_ETAB_ADMIN`). |
| `PermissionGuard` (`shared/components/components/Permission/`) et `meta.permission` des routes | Conditionnent l'affichage et la navigation (vérification dans `packages/shell/assets/router/index.js`). |
| `GET /api/security/permissions` | Catalogue attribuable par module (avec `calcule`) pour les écrans de gestion des accès. |
| `shared/utils/aideAcces.js` | Contenu des pages d'aide aux accès. |

Détails : [shared/utils/PERMISSIONS.md](../shared/utils/PERMISSIONS.md).

## 10. Ajouter ou modifier un rôle

1. **Définition** : ajouter une `PermissionDefinition` dans le provider du bundle (`CorePermissionProvider` ou `packages/<module>/src/Security/*PermissionProvider.php`) : code, rôle, libellé, module, rôles hérités, `defaultAccess` si le rôle est accordé à tous ceux qui ont le module (il ne déclare alors aucun niveau d'attribution), `calcule` si le rôle se déduit de la personne. Un rôle calculé se calcule dans `UserEffectivePermissionService::getRolesCalcules()` ; il n'est alors ni attribuable ni lu dans les habilitations.
2. **Niveau** : déclarer dans `niveaux` où le rôle s'attribue (instance, établissement, service, département) et prévoir le contrôle qui le lira (§3.6) ; un rôle qu'aucun contrôle serveur ne lit ne doit pas être créé. Un rôle de service n'aura d'effet que si un contrôle appelle `hasAnyPermissionInService()`.
3. **Attribution** : si une direction de structure ne doit pas pouvoir le donner, l'ajouter à `StructureMembres::ROLES_RESERVES`. Les niveaux non déclarés sont refusés partout par `PermissionRegistry::rolesAttribuables()`.
4. **Décision** : ajouter l'attribut ou le rôle dans le voter du domaine, avec le contrôle ciblé adapté ; appliquer le même périmètre aux collections, comptages, exports et notifications concernés.
5. **Tests back** : `tests/Security/` ou les tests du bundle : compte sans droit, compte autorisé sur le département de la ressource, même rôle dans un autre département, rôle au niveau établissement, super administrateur. Lancer `vendor/bin/phpunit <chemin>`.
6. **Front** : propriété dans `roleCatalog.js` et `userStore`, permission composite dans `permissions.js` si plusieurs rôles ouvrent la même action, `PermissionGuard` et `meta.permission`.
7. **Aide** : mettre à jour `shared/utils/aideAcces.js` et lancer `pnpm exec vitest run packages/auth-bundle/assets/tests/aideAcces.test.js`.
8. **Documentation** : mettre à jour ce document (catalogue §5, matrice §7 si besoin) dans la même modification. `vendor/bin/phpunit tests/Security/CatalogueRolesDocumentationTest.php` échoue si un rôle du registre manque au catalogue ou à `aideAcces.js`, si son libellé, son module ou ses héritages diffèrent, ou si un rôle cité n'existe pas.

Renommer ou supprimer un rôle impose de reprendre les valeurs enregistrées dans les colonnes JSON des quatre niveaux : ajouter la correspondance dans `MigrationRoles::CORRESPONDANCES` et lancer `php bin/console app:roles:migrer` (simulation par défaut, rapport par personne et par niveau), puis `--execute`. La commande déplace un rôle d'établissement de la liste `MigrationRoles::DEPLACES_VERS_ETABLISSEMENT` (`ROLE_ETAB_ADMIN`, `ROLE_DIRECTEUR_IUT`, `ROLE_CHEF_SERVICES_ADMINISTRATIFS`, `ROLE_SCOLARITE`, `ROLE_RELAI_COMM`) trouvé sur un département ou un service vers le rattachement d'établissement (créé si besoin). Pour `ROLE_SCOLARITE` et `ROLE_RELAI_COMM`, ce déplacement étend le rôle à tous les départements de l'établissement : la commande compte à part les personnes concernées. Un autre rôle placé à un niveau qu'il ne déclare pas est retiré et signalé, pour ne pas étendre d'office son périmètre. C'est le cas d'un rôle de la direction pédagogique (chef, directeur des études, assistant, notes, absences, EDT, Edusign) enregistré sur un rattachement d'établissement : il n'est pas éclaté sur chaque département, il est retiré et compté dans le rapport. Elle place `SUPER_ADMIN` au niveau instance, retire les rôles calculés et liste les rôles retirés sans équivalent. Elle est idempotente. Aucun alias n'est ajouté au résolveur.

## 11. Évolutions en cours

Le lot 1 (catégorie du personnel et rôles calculés, §3.5) et le lot 3 (catalogue strict des rôles, niveaux d'attribution, suppression des alias, §5) sont implémentés. Les lots suivants prévoient notamment la prise en compte des rôles de service dans les droits effectifs, avec des rôles par défaut. Tant qu'ils ne sont pas livrés, ce document décrit le comportement actuel.
