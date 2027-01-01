# Autorisation côté serveur

Les voters sont organisés par famille de règles métier. Le noyau couvre les établissements, la structure, la scolarité, l’APC, le personnel, l’EDT et les règles transversales. Les modules Document, Finance, Helpdesk, Intranet, Parcauto, Questionnaire, Stage et Unifolio gardent leurs propres voters. Les niveaux d’attribution des rôles, le calcul des droits effectifs et le catalogue des rôles sont décrits dans [ROLES_ET_ACCES.md](ROLES_ET_ACCES.md) ; le contexte établissement dans [architecture/multi-etablissements.md](architecture/multi-etablissements.md). Une ressource mérite un voter dédié quand ses règles de propriété ou de périmètre divergent de celles de son domaine.

| Élément | Responsabilité |
| --- | --- |
| `PermissionRegistry` et `PermissionResolver` | Définir les rôles et calculer leurs héritages selon les modules actifs |
| `UserEffectivePermissionService` | Combiner les niveaux d’attribution (instance, établissement, service, département), le contexte de la requête et les rôles calculés ; fournir les contrôles ciblés |
| `DepartmentScope` et `DiplomeScope` | Identifier le rattachement métier utilisé pour le contrôle |
| Voters métier | Décider si le compte peut effectuer l’action demandée |
| Extensions de requête | `OrganisationQueryExtension` (établissement courant), `DepartmentCollectionAccessExtension` (rôles et départements), `FinanceVisibiliteExtension`, filtre EDT des étudiants : limiter les collections avant pagination, agrégation ou sérialisation |

## Où trouver les règles

| Domaine | Voters |
| --- | --- |
| Établissements et membres des structures | [EtablissementVoter](../back/src/Security/EtablissementVoter.php) (dont `CONFIGURATION_ACCES` et `ETABLISSEMENT_CONFIGURER` : super administrateur ou `ROLE_ETAB_ADMIN` de l'établissement de la ressource), [StructureMembresVoter](../back/src/Security/StructureMembresVoter.php) |
| Structure, actualités et personnel | [StructureVoter](../back/src/Security/StructureVoter.php), [PersonnelVoter](../back/src/Security/PersonnelVoter.php) |
| Étudiants, évaluations, notes et absences | [PostVoter](../back/src/Security/PostVoter.php) |
| Enseignements et APC | [ScolariteVoter](../back/src/Security/ScolariteVoter.php), [ApcVoter](../back/src/Security/ApcVoter.php) |
| Emplois du temps et salles | [EdtVoter](../back/src/Security/EdtVoter.php), [SalleVoter](../back/src/Security/SalleVoter.php) |
| Identité et permissions transversales | [UserTypeVoter](../back/src/Security/UserTypeVoter.php), [GlobalVoter](../back/src/Security/GlobalVoter.php), [DepartmentPermissionVoter](../back/src/Security/DepartmentPermissionVoter.php), [DiplomePermissionVoter](../back/src/Security/DiplomePermissionVoter.php), [DashboardLayoutVoter](../back/src/Security/DashboardLayoutVoter.php) |
| Prévisionnels et plans de cours | [PrevisionnelVoter](../packages/intranet-bundle/src/Security/Voter/PrevisionnelVoter.php), [PlanCoursVoter](../packages/intranet-bundle/src/Security/Voter/PlanCoursVoter.php) |
| Modules métier | [FinanceVoter](../packages/finance-bundle/src/Security/FinanceVoter.php), [DocumentVoter](../packages/document-bundle/src/Security/DocumentVoter.php), [TicketVoter](../packages/helpdesk-bundle/src/Security/TicketVoter.php), [QuestionnaireVoter](../packages/questionnaire-bundle/src/Security/QuestionnaireVoter.php), [StageVoter](../packages/stage-bundle/src/Security/StageVoter.php), [ParcautoVoter](../packages/parcauto-bundle/src/Security/ParcautoVoter.php) |
| Portfolio | [UnifolioVoter](../packages/unifolio-bundle/src/Security/UnifolioVoter.php), [CampagneVoter](../packages/unifolio-bundle/src/Security/CampagneVoter.php), [ModeleVoter](../packages/unifolio-bundle/src/Security/ModeleVoter.php), [GrilleVoter](../packages/unifolio-bundle/src/Security/GrilleVoter.php), [PortfolioVoter](../packages/unifolio-bundle/src/Security/PortfolioVoter.php), [TraceVoter](../packages/unifolio-bundle/src/Security/TraceVoter.php), [AutoEvaluationVoter](../packages/unifolio-bundle/src/Security/AutoEvaluationVoter.php), [EvaluationVoter](../packages/unifolio-bundle/src/Security/EvaluationVoter.php), [PublicationVoter](../packages/unifolio-bundle/src/Security/PublicationVoter.php) |

Les définitions de rôles du noyau se trouvent dans [CorePermissionProvider](../back/src/Security/CorePermissionProvider.php). Les modules déclarent leurs propres rôles via `PermissionProviderInterface`. Pour vérifier une habilitation, consulter le voter, la définition du rôle et le point d’appel.

## Périmètres

- `SUPER_ADMIN` est global et ne s’attribue qu’au niveau instance (`isSuperAdmin()`). Chaque rôle déclare ses niveaux d’attribution ; un rôle enregistré à un autre niveau est refusé à l’écriture et ignoré à la lecture.
- Choisir le contrôle selon le rattachement de la ressource : `hasAnyPermissionForResource()` / `hasAnyPermissionInDepartment()` pour une ressource départementale, `hasAnyPermissionForTeaching()` pour un enseignement (chacune de ses UE), `hasAnyPermissionInEtablissement()` pour une ressource d’établissement (documents d’établissement, demandes de service), `hasAnyPermissionInService()` pour une ressource de service (tickets helpdesk). Un rôle donné au niveau établissement vaut pour tous ses départements et services ; un rôle d’instance pour tous les établissements.
- La liste plate (`hasPermission()`, `hasAnyPermission()`) dépend du département actif et ne contient ni les rôles de service ni `ROLE_RESP_PARCOURS`. Elle convient aux rôles transversaux (direction de l’IUT, parc automobile) et aux rôles calculés `ROLE_TEACHER` / `ROLE_BIATSS`, que les contrôles ciblés ne voient pas.
- Pour une écriture départementale, vérifier l’affectation du personnel dans le département propriétaire de la ressource. Le département actif sert aux contrôles généraux et à la navigation.
- Sur les créations locales dont le rattachement est absent, utiliser l’affectation active. Les référentiels institutionnels sans département sont réservés à `SUPER_ADMIN`.
- Pour un groupe rattaché à plusieurs semestres ou un enseignement rattaché à plusieurs UE, vérifier chaque rattachement. La première relation ne représente pas l’ensemble du périmètre.
- `ROLE_RESP_PARCOURS` exige un diplôme identifié et couvert par l’affectation. La liste de diplômes utilisée dans l’interface constitue une indication de navigation.
- La consultation d’un événement EDT requiert un compte connecté. Pour un étudiant, le groupe de l’événement doit appartenir à ses groupes. Les événements sans groupe ne lui sont pas visibles. Le même filtre s’applique aux collections EDT, dont le pointage et les statistiques construites par le fournisseur Doctrine.
- `EdtEvent::typeEvenement` distingue `cours`, `personnel` et `autre`. Le champ historique `type` garde le format CM, TD ou TP. Les cours exigent `ROLE_EDT` sur le périmètre concerné. Un événement personnel est visible par son propriétaire et `SUPER_ADMIN`. Le propriétaire peut créer ou modifier son événement sans rattachement pédagogique.
- Les voters de l’intranet (structure, scolarité, notes, absences, EDT, prévisionnel, plans de cours, APC, fiche d’un personnel) testent `CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET` (`ROLE_ADMIN_DEPARTEMENT`, hérité par le chef, `ROLE_ASSISTANT` et `ROLE_INTRANET_ADMIN`) là où ils accordaient l’administration du département. Les autres modules (stages, documents) testent `ROLE_ADMIN_DEPARTEMENT` seul ; les résultats des questionnaires restent à la direction (`QuestionnaireVoter::ROLES_DIRECTION`). Catégorie et suppression d’un personnel : `ROLE_ADMIN_DEPARTEMENT`.
- La suppression du contenu alimenté par la synchronisation avec les outils externes (diplômes, PN, années, semestres, UE, groupes dans `StructureVoter` ; enseignements et leurs UE dans `ScolariteVoter` ; référentiels, compétences, niveaux et apprentissages critiques dans `ApcVoter`) est réservée à `SUPER_ADMIN` (décision du 16/12/2026).
- Les documents et catégories départementaux exigent `ROLE_ADMIN_DEPARTEMENT` (hérité par `ROLE_CHEF_DEPARTEMENT`) dans le département concerné ; ceux de l’établissement, `ROLE_DOCUMENT_MANAGER` sur l’établissement.
- Les étudiants connectés peuvent consulter les questionnaires sans invitation. Les écritures sur les questions et sections suivent le département du questionnaire parent.
- Finances : une demande est imputée à un département **ou** à un service (jamais les deux). Le gestionnaire (`ROLE_FINANCE_MANAGER` dans au moins un département) est le service financier : il voit et gère toutes les demandes de l’établissement, y compris celles d’un service, et le référentiel. Le valideur lit et donne son avis sur les demandes de ses départements ; le demandeur crée dans ses départements (pour un service, dans n’importe lequel) et suit les siennes, sans le rôle l’auteur n’a aucun droit d’écriture. La suppression est ouverte au demandeur sur son brouillon, au-delà au service financier seul. Le demandeur peut déposer le PDF signé tant que l’avis n’est pas rendu, et constater le service fait en déposant le bon de livraison ; le service financier vise ensuite chaque réception. Les écritures sur les fournisseurs et les réceptions exigent le rôle de gestionnaire. Les nouveaux PDF signés sont écrits sous `var/uploads/finance`. Les configurations web fournies bloquent l’accès statique aux anciens PDF, qui restent lisibles par le contrôleur autorisé.
- Les actualités sont gérées par l’administration de l’intranet du département (`ROLES_ADMINISTRATION_INTRANET`) et les relais communication.
- Un étudiant peut créer et modifier son propre dossier de stage et ses propres avenants. La validation et la gestion des soutenances restent réservées aux gestionnaires autorisés sur le département.
- Les responsables de plan de cours, les enseignants affectés dans le prévisionnel et les gestionnaires de l’enseignement peuvent écrire sur les plans et leurs éléments associés.
- Tout le personnel consulte la liste des étudiants (`CAN_VIEW_ETUDIANT`), mais les coordonnées, la naissance, l’INE, la bourse et les aménagements particuliers sont des propriétés protégées par `CAN_VIEW_ETUDIANT_SENSIBLE` : l’étudiant lui-même, `ROLE_SCOLARITE`, l’administration de l’intranet et le directeur des études d’un département où il est inscrit, et le responsable de parcours d’un de ses diplômes (décision du 01/01/2027). Le trombinoscope (`GET /api/intranet/trombinoscope/{departement}`) ne renvoie aucune de ces propriétés : un étudiant n’y accède que pour son département et n’y reçoit aucune photo d’étudiant. Le mail et l’adresse personnels d’un personnel suivent `CAN_EDIT_PERSONNEL` (la personne et ceux qui gèrent sa fiche).
- Champs qui donnent accès à un compte (décision du 26/12/2026) : le mot de passe n’est ni lu ni écrit par l’API, seule la réinitialisation le modifie. Sur une fiche de personnel existante, le login et le mail universitaire sont réservés à `SUPER_ADMIN` (`CAN_EDIT_PERSONNEL_IDENTIFIANTS`) ; la création reste ouverte à ceux qui créent la fiche. Le mail personnel reçoit le lien de réinitialisation : si le compte a un mot de passe local, seuls son titulaire et `SUPER_ADMIN` le modifient (`CAN_EDIT_PERSONNEL_MAIL_PERSO`, `CAN_EDIT_ETUDIANT_MAIL_PERSO`). Un refus renvoie 403.
- Les fiches n’acceptent en écriture que les champs des groupes `personnel:write` et `etudiant:write`. Ne pas y ajouter une relation ou un champ qui donne des droits (responsabilité de diplôme, évaluations, applications, rôles).
- `ApiProperty(security: …, object)` est aussi évalué en écriture, avec `object` nul : sans `object === null or`, le champ est ignoré en silence. Contrôler alors l’écriture par l’opération ou `securityPostDenormalize`.
- Les lectures des fiches et affectations du personnel, du prévisionnel et des HRS sont réservées au personnel (`CAN_VIEW_PERSONNEL`, `CAN_VIEW_DEPT_PERSONNEL`, `IS_PERSONNEL`) ; le défaut « authentifié » d’API Platform inclut les étudiants. Un étudiant ne liste que les évaluations visibles de ses semestres.
- Les collections d’absences et de justificatifs suivent `canViewAbsence` / `canViewJustificatif` (`DepartmentCollectionAccessExtension`) ; un enseignant sans rôle voit en plus les absences qu’il a saisies et celles de ses cours, jamais les justificatifs.
- Prévisionnel et heures (HRS) : `CAN_VIEW_PREVISIONNEL` accorde sa propre ligne, ou la lecture à la direction du département et à l’assistant (`PrevisionnelVoter::ROLES_LECTURE`, responsable de parcours pour ses diplômes, `ROLE_PREVISIONNEL_HRS` pour son établissement) ; `ROLE_INTRANET_ADMIN` n'y a aucun droit. Les écritures HRS passent par `CAN_EDIT_HRS` / `CAN_DELETE_HRS` sur le département du diplôme de la ligne. Les collections et leurs providers (synthèses, statistiques EDT) passent par `PrevisionnelCollectionAccessExtension` (intranet-bundle), qui applique les mêmes règles avant agrégation.
- Les collections de finance, de stages, de scolarité et d’invitations de questionnaires sont filtrées côté serveur. Pour les moyennes et les rattrapages, le périmètre comprend l’étudiant concerné, les enseignants liés au résultat et les personnels de scolarité ou de gestion des notes habilités dans le département.
- Les opérations globales d’import CSV d’étudiants sont réservées à `SUPER_ADMIN`. Pour un nouvel étudiant, le login et le mail universitaire viennent du LDAP (`CompteEtudiant`, recherche par `supannEtuId` avec le numéro étudiant), et le compte n’a pas de mot de passe local. La ligne est refusée si le numéro manque, est inconnu, ou si ni le nom ni le prénom ne correspondent à l’annuaire. Si l’annuaire est injoignable, ou non configuré en production, rien n’est importé (503). Sans annuaire, seuls les environnements `dev` et `test` créent des comptes fictifs.

## Ajouter une opération

1. Déclarer un attribut d’action dans le voter du domaine et vérifier qu’un seul voter traite ce couple attribut/sujet.
2. Déclarer les attributs fixes dans `supportsAttribute()` pour que Symfony puisse mémoriser les voters à interroger. Contrôler le type du sujet dans `supports()` ou avant d’appliquer une règle dépendante de la ressource.
3. Sur une écriture locale, passer l’objet métier au voter et résoudre son périmètre à partir des relations propriétaires. Sur une modification, contrôler l’objet avant et après dénormalisation si le rattachement ou le propriétaire peut changer.
4. Pour une collection, filtrer la requête serveur. Un vote sur un élément individuel ne filtre pas une liste et un filtre demandé par le client ne définit pas les droits.
5. Vérifier un compte sans droits, un compte autorisé sur le département de la ressource, le même rôle dans un autre département et un super administrateur dont l’affectation active diffère de celle qui donne ce droit. Pour une ressource partagée, vérifier un compte autorisé sur une partie seulement des rattachements.

### Exemple avec API Platform

```php
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Delete;

#[ApiResource(
    operations: [
        new Post(securityPostDenormalize: "is_granted('CAN_EDIT_EXEMPLE', object)"),
        new Patch(
            security: "is_granted('CAN_EDIT_EXEMPLE', object)",
            securityPostDenormalize: "is_granted('CAN_EDIT_EXEMPLE', object)",
        ),
        new Delete(security: "is_granted('CAN_DELETE_EXEMPLE', object)"),
    ]
)]
```

### Exemple dans un contrôleur

```php
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('CAN_EDIT_EVAL', subject: 'evaluation')]
public function editEvaluation(ScolEvaluation $evaluation): Response
{
    // ...
}
```

### Exemple dans un service

```php
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

public function __construct(
    private AuthorizationCheckerInterface $authChecker
) {}

public function someMethod(ScolEvaluation $evaluation): void
{
    if ($this->authChecker->isGranted('CAN_EDIT_EVAL', $evaluation)) {
        // L'utilisateur peut modifier
    }
}
```

## Protection des routes API

Toute route `/api` exige une connexion dans `access_control` (refus par défaut), avant la lecture des ressources, y compris la documentation de l’API. Les routes publiques sont listées explicitement dans `back/config/packages/security.yaml` (connexion, mot de passe, liens à jeton, portfolios publiés, flux RSS…) ; une nouvelle route publique doit y être ajoutée. Les contrôleurs Symfony gardent leurs propres contrôles d’autorisation : le pare-feu ne vérifie que l’authentification.

Les exceptions explicites couvrent la connexion, le renouvellement de session, la déconnexion, la réinitialisation du mot de passe, les flux RSS et les routes d’invitation qui vérifient leur jeton. Conserver ces exceptions avant la règle générale lors du passage à une API authentifiée.

Pour une route de contrôleur qui reçoit un identifiant, autoriser l’accès sur l’objet chargé avant l’export ou la mutation. Une route de lot doit vérifier chaque cible avant d’effectuer la première écriture.

## Intégration des packages (fusion novembre 2026)

Les règles locales des voters restent la référence. Les attributs `FINANCE_BC_*`, `QUESTIONNAIRE_*` et
`STAGE_ETUDIANT_*` sont traduits vers les décisions `CAN_*` correspondantes ; ils ne définissent pas une seconde
politique. Les services `FinanceAccess`, `QuestionnaireAccess` et `StageAccess` appellent directement la même
méthode `allows()` que Symfony. Être auteur, responsable désigné ou tuteur ne donne pas de dérogation aux rôles locaux.

Les expressions de sécurité des opérations existantes, notamment les contrôles avant et après dénormalisation,
sont conservées. Deux adaptations concernent la création : le demandeur d'une commande est imposé par le serveur
(et cette identité est utilisée pour le vote), et le parent d'une question/section est chargé depuis l'URL avant
le contrôle local dans `QuestionnaireStructureProcessor`, avant toute persistance.

Le circuit financier, les notifications, les exports et les nouveaux processeurs restent actifs. Les validations,
réceptions et décisions portées par un document exigent la gestion financière locale. Les contraintes métier
(de statut, contenu, anonymat, dates) s'ajoutent aux permissions sans les remplacer. Les filtres entrants fondés
sur la propriété ont été retirés au profit des règles de collection locales (`StageCollectionAccessExtension` pour les stages, `QuestionnaireCollectionAccessExtension` pour les questionnaires et invitations, `HelpdeskTicketCollectionAccessExtension` pour les tickets) ; les finances ont leur propre `FinanceVisibiliteExtension` (le service financier voit tout l’établissement, les demandes de service n’ont pas de département).

Validation de non-régression : `tests/Security/MergePermissionsTest.php`, tests d'accès Questionnaire/Stage et tests
du processeur Stage. Les tests API nécessitent la base de test configurée ; leur absence ne valide pas les parcours HTTP.
