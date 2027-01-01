# Questionnaires — fonctionnement et règles

## Droits (`Security/QuestionnaireAccess`)

| Profil | Droits |
|---|---|
| Super administrateur | Tout, y compris les questionnaires sans département (établissement) |
| Gestionnaire (`ROLE_QUESTIONNAIRE_MANAGER`) | Création, paramètres, structure, publication, relances, suppression des questionnaires **des départements où il a ce rôle** ; consultation et réutilisation des modèles d'établissement |
| Direction du département (chef de département, directeur des études) | Consultation des questionnaires et résultats du département ; pas de gestion |
| Auteur | Consultation de ses questionnaires et de leurs résultats ; les modifier demande le rôle de gestionnaire dans le département |
| Responsable de parcours | Résultats des sections qui évaluent un enseignement de ses diplômes |
| Référent qualité du département (réglages) | Consultation des questionnaires et résultats du département, bilans ; pas de gestion |
| Destinataire des résultats (diffusion validée) | Après publication, résultats agrégés des seules sections qui le concernent ; retour (commentaire, plan d'action) |
| Répondant | Accès par le **jeton** de son invitation uniquement (route publique `/app/questionnaire-reponse/<jeton>`) |

- Voter : `QUESTIONNAIRE_VIEW`, `QUESTIONNAIRE_MANAGE`, `QUESTIONNAIRE_DELETE`, `QUESTIONNAIRE_CREATE`, `QUESTIONNAIRE_SYNTHESE`.
- Listes réservées aux personnels et filtrées par `back/src/Doctrine/DepartmentCollectionAccessExtension.php`
  (questionnaires, sections et questions suivent leur questionnaire ; invitations : gestionnaires) ; le contexte
  d'établissement s'y ajoute (`OrganisationQueryExtension`), les questionnaires sans département y restent visibles.
- Les réponses enregistrées par jeton sont contrôlées selon le type de question (`Domain/Questionnaire/Runtime/ReponseValidator`) :
  choix proposés, bornes de l'échelle, lignes et colonnes de la grille, longueur des textes (422 sinon).
- Échelles : bornes `opt.min` / `opt.max` (défaut 1 à 5, raccourcis 1–5, 1–10, 0–10, 0–100 dans l'éditeur). Jusqu'à
  11 valeurs, le répondant clique sur une valeur ; au-delà, il utilise un curseur. Les statistiques utilisent les mêmes
  bornes (`QuestionRuntimeMapper::bornesEchelle`).
- La consultation (`QUESTIONNAIRE_VIEW`) est réservée aux personnels : un étudiant n'accède qu'à ses invitations.
- `mes-invitations` et les notifications ne rattachent une invitation à un compte que par l'adresse universitaire.
  L'adresse personnelle, saisie librement, ne donne aucun accès : la personne invitée à cette adresse répond par le lien
  reçu par e-mail.
- Export Excel : toute cellule textuelle porte `data-xls-type="string"` (sinon « = » devient une formule).
- Le jeton ne figure dans aucune liste. Un gestionnaire peut demander le lien de réponse d'une invitation à la fois
  (`GET /api/questionnaires/{uuid}/invitations/{id}/lien`, bouton « Lien » du suivi des réponses) pour le transmettre
  par un autre moyen : questionnaire publié, réponses pas encore envoyées, consultation journalisée. Ce lien permet de
  répondre à la place de la personne et de relire ses réponses en cours.
- L'équipe n'a pas d'autre accès au jeton ; pour un questionnaire anonyme, l'API ne livre pas les réponses individuelles.
- Champs tenus par le serveur (statut, publication, auteur…) refusés en 422 (`State/QuestionnaireProcessor`) ;
  structure (sections, questions) figée après publication (409, `State/QuestionnaireStructureProcessor`) ;
  anonymat et seuil figés après publication.

## Confirmation des matières à évaluer (`Services/Confirmation`)

Avant de publier un questionnaire à sections répétées, le gestionnaire peut faire confirmer les enseignements évalués
(depuis l'éditeur ou la liste : *Matières à confirmer*), avec une échéance. Une demande par semestre.

| Semestre | Confirme | En copie (lecture) |
|---|---|---|
| Diplôme avec parcours | Responsable du parcours (rôle sur le diplôme, à défaut responsable du diplôme) | Chef de département, assistants |
| Sans parcours | Chef de département | Assistants |

- Le chef de département et le super administrateur peuvent toujours confirmer. La confirmation ne donne aucun droit sur le questionnaire.
- Page *Matières à évaluer* (`/app/questionnaire/qualite/enquetes/matieres`) : liste pré-cochée, intervenants du
  prévisionnel, enseignements écartés à la confirmation précédente décochés et signalés, ajout possible, commentaire.
- Notifications et e-mails : `questionnaire.confirmation_demande` (demande, copie et relance) et
  `questionnaire.confirmation_validee` (référent qualité, à défaut l'auteur).
- Relance manuelle, ou automatique par `app:questionnaire:send-reminders` à partir de 3 jours avant l'échéance.
- Publication : dès qu'une demande existe, tant qu'un semestre n'est pas confirmé (ou que des enseignements ont été
  ajoutés depuis la demande), elle est refusée (409), sauf choix explicite « publier sans attendre » (tracé :
  `forceeLe`). La sélection confirmée remplace celle des sections. Sans demande, rien ne change.
- Après publication, la sélection ne change plus.

## Vous avez dit, nous avons fait (`Controller/QuestionnaireRestitutionController`)

Retour aux répondants d'un questionnaire **clôturé** : jusqu'à 20 points « vous avez dit / nous avons fait », rédigés
depuis le tableau de bord par les personnes qui peuvent publier le questionnaire. Brouillon tant qu'il n'est pas publié ;
publié, il est lisible dans *Mes questionnaires* par les personnes invitées (adresse universitaire), qu'elles aient
répondu ou non. Il ne donne accès à aucun résultat et n'envoie pas de notification.

## Modération des commentaires (`Services/Moderation`)

Sur un questionnaire **clôturé**, les réponses libres (texte court ou long) envoyées sont analysées par un modèle de
langage, puis jugées : conserver, masquer (texte proposé avec `***`, modifiable) ou retirer. Le **responsable qualité**
du département décide (ou un super administrateur) ; sans responsable désigné, les personnes qui peuvent publier le
questionnaire.

- L'original est conservé (`value`) ; résultats, exports, diffusion et liste des réponses montrent `valeurMasquee`.
- Questionnaires anonymes et sections sous le seuil compris. Seuls le texte et un numéro d'ordre partent vers le
  service ; l'écran de modération n'affiche rien sur l'auteur (ordre alphabétique, identifiants opaques).
- Service : API compatible OpenAI, variables `QUESTIONNAIRE_IA_URL` (jusqu'à `/v1`), `QUESTIONNAIRE_IA_CLE` (dans
  `.env.local`) et `QUESTIONNAIRE_IA_MODELE`. Vides : pas d'analyse ni de blocage, relecture manuelle possible.
- Service configuré : la publication des résultats (manuelle ou automatique) attend que tout soit analysé et traité.
- Limites : l'analyse peut manquer des propos, y compris si un commentaire cherche à la tromper.

## Publication aux départements (`Services/Analytics/AccesReponses`)

Tant que le référent qualité n'a pas publié (`publieDepartementsLe`), statistiques, textes, réponses individuelles et
exports lui sont réservés ; la participation reste visible. Référent : responsable qualité du département ou super
administrateur ; sans responsable désigné, les personnes qui peuvent publier le questionnaire.

- Bascule depuis la page des résultats d'un questionnaire clôturé (`PUT /api/questionnaires/{uuid}/publication-departements`),
  réversible ; bloquée tant que la modération configurée n'est pas traitée.
- La diffusion aux intervenants (manuelle ou automatique) et la rédaction de « Vous avez dit, nous avons fait »
  supposent cette publication. Dépublier suspend l'accès des destinataires ; republier le rétablit.

## Réglages du département (`Services/QuestionnaireReglages`)

Stockés dans les options du département (`structure_departement.opt`, clé `questionnaire`), modifiables par les
gestionnaires du département (écran *Configuration*, API `GET|PUT /api/questionnaire/reglages/{département}`).
Ce qui vaut pour une enquête est **recopié sur le questionnaire** à sa création ou à sa publication.

| Réglage | Défaut | Effet |
|---|---|---|
| `anonymat` | oui | `opt.anonymous` des nouveaux questionnaires (si l'éditeur ne le fixe pas) |
| `modification_reponses` | oui | `opt.modificationReponses` : modifier ses réponses envoyées tant que c'est ouvert |
| `duree_jours` | 14 | À la publication sans date de clôture : ouverture + N jours |
| `cloture_auto` | oui | Clôture automatique (date atteinte ou tous répondus) ; sinon action « Clôturer » |
| `responsable_qualite` | — | Personnel du département : consultation et bilans |
| `seuil_min_reponses` | 5 | `opt.seuilMinReponses` : questionnaire anonyme, détail et exports masqués sous le seuil (questionnaire et section) |
| `publication_auto` | oui | Résultats publiés à la fin de la relecture (diffusion validée) |
| `delai_relecture_jours` | 7 | Durée entre la clôture et la publication automatique |
| `conservation_annees` | 5 | Purge des réponses après la clôture (statistiques archivées) |

## Notifications et e-mails

Types (`Enum/TypeNotificationEnum`, source `questionnaire`), envoyés par `Services/Notification/QuestionnaireNotifier`
(seul point d'envoi) :

| Clé | Public | Mode par défaut | Modes permis |
|---|---|---|---|
| `questionnaire.invitation_etudiant` / `_personnel` | étudiant / personnel | tout de suite | tout de suite, résumé |
| `questionnaire.relance_etudiant` / `_personnel` | étudiant / personnel | tout de suite | tout de suite, jamais |
| `questionnaire.completed` (bilan) | personnel | tout de suite | tous |
| `questionnaire.resultats` | personnel | tout de suite | tous |
| `questionnaire.retour` | personnel | résumé | tous |

- Une adresse qui correspond à un compte (adresse universitaire seule) est **notifiée** (cloche + e-mail
  selon ses préférences) ; une adresse extérieure reçoit un **e-mail direct** (`questionnaire.invitation`,
  `questionnaire.reminder`, catégorie transactionnelle).
- Chaque type a un e-mail dédié de même clé ; les variantes par public héritent (`getParentKey()`) du modèle de base.
- Contexte des e-mails en valeurs simples (`Services/QuestionnaireMailer`), liens absolus vers `URL_FRONTEND`.

## Diffusion ciblée des résultats (`Services/Diffusion/DiffusionService`)

Les sections répétées (une par matière, ressource, SAÉ ou ligne de prévisionnel) gardent l'enseignement évalué et, pour
le prévisionnel, l'intervenant (`QuestionnaireSectionInstance::enseignement`, `personnelCible`).

1. **Collecte** : questionnaire publié.
2. **Relecture** : à la clôture (automatique ou manuelle), la diffusion est pré-remplie : intervenant évalué, sinon
   intervenants de l'enseignement d'après le prévisionnel de l'année (package intranet, lu s'il est installé), sinon
   d'après l'emploi du temps ; les sections générales sont à compléter. L'équipe ajuste puis valide
   (page *Diffusion des résultats*, API `GET|PUT /api/questionnaires/{uuid}/diffusion`, `POST …/diffusion/preremplir`).
3. **Publication** : manuelle (`POST …/resultats/publier`) ou automatique à la fin de la relecture (réglages
   `publication_auto`, `delai_relecture_jours`), seulement si la diffusion est validée. Chaque destinataire est notifié
   une fois (`questionnaire.resultats`) ; un destinataire ajouté après la publication est prévenu aussitôt.

Un destinataire ne voit que **ses** sections (`QuestionnaireAccess::sectionsVisibles`) : page web accessible
*Mes résultats* (`/app/questionnaire/qualite/enquetes/resultats/{uuid}`, tableaux sans graphique), exports PDF / Excel par
section (`?sections=…`), commentaire et plan d'action (`GET|PUT …/retours`, notification `questionnaire.retour` à
l'auteur et au référent qualité). Le seuil d'anonymat s'applique au questionnaire **et à chaque section**.

## Modèles et comparaison d'une année sur l'autre

- Un **modèle** (`estModele`) ne se publie pas ; il sert à créer les campagnes (`POST …/instancier`), qui gardent le lien
  `modeleOrigine`. Modèles de département (gestionnaires du département) ou d'établissement (super administrateur ;
  consultables et réutilisables par tout gestionnaire). Un questionnaire s'enregistre comme modèle (`POST …/modele`).
- Chaque question garde sa **question d'origine** (`origine`) au fil des copies : `GET …/comparaison` compare les campagnes
  d'un même modèle (participation, moyennes des échelles, répartition des choix), campagne par campagne (année
  universitaire). Une campagne sous le seuil d'anonymat ne contribue qu'à la participation.
- *Enregistrer comme modèle* rattache le questionnaire d'origine au nouveau modèle, s'il n'en avait pas et que la
  personne peut le gérer. La comparaison indique pourquoi une campagne n'a pas de résultats (non publiée, ouverte, sous
  le seuil). La bibliothèque affiche le nombre de campagnes de chaque modèle (`GET /api/questionnaire/modeles/usages`).

## Durée de conservation (`questionnaire:purger`)

Au-delà de `conservation_annees` (5 ans par défaut) après la clôture, les statistiques agrégées sont archivées
(`resultatsArchives`, `purgeLe`), puis les réponses sont supprimées et les invitations anonymisées (adresse, lien,
historique des relances). Les statistiques, exports et comparaisons restent disponibles à partir de l'archive.

## Tâches planifiées

```bash
php bin/console questionnaire:taches:installer   # une fois par environnement (--inactives pour les créer désactivées)
php bin/console app:questionnaire:send-reminders [--days=3] [--dry-run]
php bin/console app:questionnaire:check-completed [--dry-run]   # clôture, bilans, pré-remplissage, publication automatique
php bin/console questionnaire:purger [--dry-run]                # durée de conservation
```

## Tests

Mise en place (une fois) : base `<base>_test` accessible (`back/.env.test.local`), puis `make test-db` (à relancer après
chaque changement de schéma). Sans base de test, les tests d'API sont ignorés.

```bash
vendor/bin/phpunit --testsuite QuestionnaireBundle      # depuis la racine du dépôt
npx vitest run packages/questionnaire-bundle            # tests de rendu des composants
```

| Dossier | Contenu |
|---|---|
| `tests/Security` | `QuestionnaireAccess` : rôle limité au département, établissement, auteur, référent qualité, destinataires de synthèse |
| `tests/Service` | `QuestionnaireReglages` : valeurs par défaut, validation, recopie à la création et à la publication |
| `tests/Domain` | Ouverture, seuil d'anonymat, adresses d'invitation, réponse vide |
| `tests/Notification` | Types (définitions, publics, modes, e-mails dédiés) et `QuestionnaireNotifier` (compte notifié / adresse extérieure) |
| `tests/Api` | De bout en bout (noyau de test, JWT réel, transaction annulée) : droits par profil et département, champs refusés, structure figée, réponses par jeton, invitations et relances avec e-mails capturés, réglages, notifications, tâches, diffusion ciblée et retours, modèles et comparaison, purge |
| `assets/tests` | Vitest : extraction des adresses, fenêtres de relance et d'invitation, widget, tableau de bord, restitution accessible, modèles, comparaison |

Les e-mails sont capturés par un écouteur `MessageEvent` (`QuestionnaireApiTestCase::capturerEmails()`) avec
`MAILER_DSN=null://null` : rien ne part réellement.

## Anonymat d'un questionnaire anonyme

- Détail des résultats et exports disponibles **après la clôture** seulement. Avant, seuls le super administrateur et le référent qualité du département y accèdent.
- Au moins 3 réponses, quel que soit le réglage.
- Les réponses libres sont triées par ordre alphabétique, pas par ordre d'arrivée.
- La liste des invitations donne le statut, sans les heures de début ni d'envoi.

## Enquêtes aux tuteurs d'entreprise

Un questionnaire par semestre, toujours **nominatif**. Menu d'un questionnaire → « Tuteurs d'entreprise » : import CSV
`tuteur_email;tuteur_nom;tuteur_prenom;etudiant_nom;etudiant_prenom;entreprise` (l'entreprise est facultative).

- Une invitation (et des réponses) par couple tuteur/étudiant ; un tuteur reçoit un seul e-mail par questionnaire, avec le
  lien vers `/app/questionnaire-tuteur/{jeton}` qui liste tous ses étudiants, tous questionnaires confondus (90 jours).
- Les réponses du même tuteur sur le même questionnaire (donc le même semestre) sont proposées pour l'étudiant suivant,
  modifiables avant envoi.
- Brouillon : un nouvel import remplace la liste. Questionnaire ouvert : les nouveaux couples sont ajoutés et invités.
- La purge des réponses supprime aussi les couples et les liens des tuteurs.

## Pages ouvertes par un lien

Les pages de réponse et de tuteur affichent l'établissement, le pied de page et un lien « Contacter le responsable
qualité » : le référent qualité du département (configuration des questionnaires), à défaut l'auteur du questionnaire.
