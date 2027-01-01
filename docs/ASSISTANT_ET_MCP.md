# Assistant IA et serveur MCP : cadrage de la V1

État au 26 décembre 2026 : le socle d'outils, l'assistant intégré et un serveur MCP avec jetons personnels existent sur `feat/assistant-mcp`. L'assistant n'a pas encore été essayé avec un vrai modèle. **Le MCP est fermé par défaut**, en production comme ailleurs : il ne s'ouvre qu'avec `MCP_ACTIF=1`.

## Deux accès, les mêmes outils

| | Assistant intégré | Serveur MCP |
| --- | --- | --- |
| Où | Intranet → Assistant | Client externe de l'utilisateur |
| Modèle | Local, hébergé par l'établissement | Choisi par l'utilisateur, souvent externe |
| Données | Restent dans l'établissement | Sortent vers le fournisseur du modèle |
| DPO | Non bloquant (décision du 26/12/2026) | Suivi à part par le porteur du projet, non bloquant pour le développement (décision du 26/12/2026) |
| État | Développé, à essayer | Développé, fermé par défaut |

Les outils restent sans donnée nominative, y compris pour l'assistant, tant qu'ils sont partagés avec le MCP.

## Mettre en service l'assistant

1. Démarrer un serveur local compatible « chat completions » (vLLM, Ollama, llama.cpp, LM Studio…), avec un modèle qui sait appeler des outils.
2. Renseigner `ASSISTANT_IA_URL`, `ASSISTANT_IA_MODELE` et, si besoin, `ASSISTANT_IA_CLE` dans `back/.env.local`. Sans ces valeurs, l'assistant est désactivé.
3. Mettre `VITE_ASSISTANT_IA=true` dans le `.env.local` racine, puis relancer ou recompiler le shell pour afficher le menu.

Une question dure au plus `ASSISTANT_IA_DELAI` secondes, 50 par défaut, tous échanges compris. Si le modèle est lent, augmenter cette valeur **et** le délai du serveur web (`fastcgi_read_timeout`), qui doit rester supérieur.

L'application ne peut pas vérifier que l'adresse est bien interne : ne jamais y mettre un service externe.

Fonctionnement : `App\Assistant\AssistantService` transmet la question au modèle, exécute les outils demandés avec les droits de la personne connectée, puis renvoie la réponse et la liste des données consultées. Limites : 6 échanges avec le modèle et 12 appels d'outils par question, 60 questions par heure et par personne. Aucune conversation n'est enregistrée.

Ajouter un outil : implémenter `App\Extension\OutilAssistantInterface` dans le bundle métier. Il est alors détecté automatiquement, **par l'assistant et par le MCP**.

## Mettre en service le serveur MCP

1. Appliquer la migration `Version20261227090000`, qui crée la table `personnel_jeton_mcp`.
2. Dans `back/.env.local`, mettre `MCP_ACTIF=1` et, hors poste local, `MCP_HOTE` : le nom d'hôte public, sans port. Vider ensuite le cache Symfony.
3. Chaque personne ouvre **Profil → Accès MCP**, crée un jeton et le copie. Il n'est affiché qu'une fois.
4. Dans le client MCP, déclarer un serveur HTTP à l'adresse indiquée, avec l'en-tête `Authorization: Bearer <jeton>`.

En développement, si le client utilise un modèle externe, travailler sur une base de données fictives.

Avant d'ouvrir en production :

- HTTPS obligatoire : le jeton circule dans un en-tête. Derrière un proxy, vérifier `trusted_proxies`, sinon l'adresse affichée dans le profil sera fausse.
- Avec plusieurs serveurs, prévoir un stockage partagé des sessions MCP et des limiteurs.
- Régler la rotation et la conservation du journal.

Un client qui n'accepte pas d'en-tête personnalisé, ou qui n'accepte que OAuth, ne peut pas se connecter. C'est aussi le cas d'un client qui tourne dans une page web : son origine est refusée.

## Objectif

Permettre à un responsable d'interroger uniServices en langage courant, en lecture seule, avec exactement ses droits habituels.

La V1 doit répondre à deux questions :

1. « Où le prévisionnel de ce semestre s'écarte-t-il de la maquette ? »
2. « Où en sont les stages de cette période, et qu'est-ce qui bloque ? »

Public : direction des études, responsables de parcours, assistants de département et responsables des stages.

## Outils

Tous sont en lecture seule. Les résultats sont des agrégats : aucun nom d'étudiant ni d'enseignant.

| Outil | Entrée | Sortie | Droit exigé |
| --- | --- | --- | --- |
| `lister_semestres_previsionnel` | `anneeUniversitaireId` (facultatif) | Semestres lisibles, avec diplôme et département | Comme `synthese_previsionnel` ; liste vide sinon |
| `lister_periodes_stage` | `anneeUniversitaireId` (facultatif) | Périodes lisibles, avec diplôme, département et dates | Comme `etat_stages` ; liste vide sinon |
| `synthese_previsionnel` | `semestreId` | Par enseignement et par type (CM, TD, TP) : heures attendues, saisies, écart ; totaux ; enseignements sans intervenant | Un des `PrevisionnelVoter::ROLES_LECTURE` sur le semestre |
| `etat_stages` | `periodeId` | Nombre de dossiers par état, dossiers sans tuteur, soutenances sans jury ou sans salle | `ROLE_STAGE_VIEW` ou `ROLE_ADMIN_DEPARTEMENT` dans le département de la période |

Les listes évitent que le modèle devine un identifiant. Chaque réponse rappelle l'année et la date de calcul, ainsi que l'établissement et le département pour les deux synthèses.

### Précisions métier

- **Prévisionnel** : exiger le rôle de lecture sur le semestre entier. Un enseignant qui ne voit que ses propres lignes obtiendrait des écarts faux, car la maquette complète serait comparée à une saisie partielle. Le contrôle passe le semestre comme sujet, pour conserver le périmètre par diplôme de `ROLE_RESP_PARCOURS`.
- **Stages** : l'outil compte les dossiers existants. Le nombre d'étudiants sans aucun dossier suppose une règle sur l'effectif attendu (`semestresSaisie`), à confirmer avant de l'ajouter.
- **Petits effectifs** : un agrégat portant sur très peu d'étudiants peut rester identifiant. Seuil de masquage à décider avec le DPO.

## Hors V1

| Sujet | Raison |
| --- | --- |
| Avancement des enseignements | `AvancementEnseignementService::contexte()` le réserve aux enseignants ayant un prévisionnel sur l'enseignement. L'ouvrir aux responsables est une décision métier, pas un effet de bord du MCP |
| Préparation des sous-commissions | Notes et résultats individuels ; accès limité à `CAN_EDIT_SEMESTRE` |
| Données nominatives | Avis du DPO nécessaire |
| Toute écriture | À étudier seulement après usage réel de la lecture |
| Accès étudiant | Autre public, autres risques |
| Recherche dans la documentation | Utile, mais ne valide ni les droits ni les périmètres |

## Choix techniques

### MCP : bundle Symfony, sans la couche API Platform

Utiliser directement `symfony/mcp-bundle`, avec un adaptateur qui expose les outils de `RegistreOutils`.

- Le support MCP d'API Platform est marqué `@experimental`.
- `api-platform/mcp` 4.4.6, aligné sur la version installée, demande `mcp/sdk ^0.8`. `symfony/mcp-bundle` 0.15.0 et 1.0.0-BETA1 demandent `^0.9`. Ces versions ne s'installent donc pas ensemble.
- Les outils sont des agrégats, pas des opérations sur une entité.

`api-platform/mcp` 5.1 demande `mcp/sdk ^0.9` : passer à API Platform 5 lèverait ce conflit de version. Ce n'est pas nécessaire ici, et une montée de version majeure mérite sa propre branche.

`symfony/mcp-bundle` n'a pas encore de version 1.0 stable : la version est limitée à `0.15.*` et le code qui en dépend à `App\Mcp`.

**Effet de bord neutralisé.** Le SDK MCP installe des lecteurs de PHPDoc que Symfony et API Platform activent d'eux-mêmes : 615 points du contrat OpenAPI changeaient. `App\Kernel::build()` retire ces lecteurs et `enable_phpdoc_parser` vaut `false`. Le contrat exporté est redevenu identique. Refaire cette comparaison à chaque montée de version de ces paquets.

### Des services communs à l'écran et au MCP

- Le calcul de `PrevisionnelSemestreProvider` est extrait dans `SynthesePrevisionnelSemestre`, commun à l'écran et à l'outil.
- Chaque outil est dans son bundle métier (Intranet, Stage) et construit sa propre réponse, sans exposer d'entité.
- Les contrôles communs sont dans `App\Assistant\AccesOutil`.

### Les périmètres ne s'appliquent pas tout seuls

Les arguments d'un outil viennent du modèle : ils ne sont ni dans l'URL ni dans les en-têtes habituels. Conséquences constatées dans le code :

| Mécanisme actuel | Dans un appel d'outil | Règle pour les outils |
| --- | --- | --- |
| `AnnualRequestSubscriber` | Ne voit pas la ressource demandée | Déduire l'année de la ressource identifiée |
| `AnneeUniversitaireContext::requireId()` | Ne trouve pas l'année dans les arguments, répond 400 | Ne pas l'appeler ; passer l'année au service |
| `ContexteEtablissement::courant()` | Sans en-tête, prend l'établissement par défaut | Partir de l'établissement de la ressource |
| `ContexteEtablissementListener` | Ne reconnaît pas le module, donc ne bloque pas un module désactivé | Vérifier `EtablissementSettingsService::bundleActif()` dans l'outil |

Chaque outil suit donc le même ordre : compte Personnel, ressource, module actif, droit sur la ressource, calcul. Une ressource inexistante et une ressource interdite donnent la même erreur, pour ne pas révéler son existence.

### MCP : point d'accès et authentification

- Transport HTTP sur `/mcp`, avec un pare-feu dédié et sans état, placé **avant** `main`. Celui-ci capture tout ce qui n'est pas `/api` et utilise le formulaire de connexion.
- La route ne répond que si `MCP_ACTIF` vaut 1 ; sinon, aucun jeton ne peut non plus être créé.
- Hôtes limités aux adresses locales et à `MCP_HOTE` (protection du SDK contre le « DNS rebinding »).
- Jeton dans l'en-tête `Authorization` uniquement. Le cookie `BEARER` n'est pas accepté.
- Pas de transport `stdio` : il ne passe pas par le pare-feu et n'identifie pas l'utilisateur.
- Un jeton de session n'ouvre pas le MCP, et un jeton MCP n'ouvre pas l'API.

**Jetons personnels** (`App\Entity\Users\PersonnelJetonMcp`, `/api/jetons_mcp`) :

- créés par la personne connectée, pour elle seule ; elle seule les voit ;
- valables 7, 30 ou 90 jours, 5 valides au plus par personne ;
- 256 bits aléatoires ; seule l'empreinte SHA-256 est conservée ;
- droits relus à chaque appel : le jeton n'en fige aucun ;
- révoqués par suppression, avec effet immédiat, et supprimés avec le compte.

Un jeton est révoqué :

- par son propriétaire, un par un, depuis son profil ;
- automatiquement, avec tous les autres, quand le mot de passe uniServices de la personne change ;
- par un super administrateur, tous ensemble et sans les voir : **Gestion des accès → fiche de la personne → Révoquer les jetons MCP**. C'est la voie à suivre pour un compte CAS compromis, car uniServices n'est pas informé d'un changement de mot de passe universitaire.

**Pourquoi pas OAuth.** La connexion à uniServices suffit pour créer un jeton, donc le CAS n'a pas à parler OAuth. OAuth ne deviendrait nécessaire que pour un client qui l'impose. Deux voies alors : le module OIDC du CAS, s'il s'agit d'Apereo CAS et que la DSI l'active, ou un serveur OAuth dans uniServices (`league/oauth2-server-bundle` est à évaluer).

### Protection et suivi

- Par heure et par personne : 60 questions à l'assistant, 120 appels d'outils par le MCP.
- Journal commun dans `var/log/assistant.<env>.log` : canal, personnel (identifiant interne), outil, arguments, statut, durée. Ni question posée, ni contenu renvoyé. Sans ce fichier, aucun outil ne répond. Prévoir sa rotation et sa durée de conservation.
- En `debug`, le SDK MCP écrit aussi les résultats dans le journal général : ne pas activer ce mode sur des données réelles.
- Activation par la configuration, **désactivée par défaut**.
- Aucun champ de texte libre dans les réponses (commentaires, descriptions), pour limiter l'injection de consignes. Les libellés restent des données saisies, à traiter comme telles.

## Étapes

1. **Fait** : socle d'outils, prévisionnel, stages, API et écran de l'assistant.
2. **Essai de l'assistant** : choisir un modèle local, puis comparer ses réponses aux écrans sur une série de questions réelles.
3. **Fait** : MCP en local, essayé avec le client du SDK. Reste à l'essayer avec le client que les responsables utiliseront.
4. **Fait** : jetons personnels et écran du profil.
5. **Pilote MCP** : mise en service, puis 3 à 5 responsables volontaires.

## Critères de réussite

- `synthese_previsionnel` donne les mêmes totaux que l'écran pour un même semestre.
- La réponse de `/api/previsionnels_semestre` est inchangée après l'extraction.
- Tests automatisés de refus : non connecté, étudiant, enseignant sans rôle, autre département, autre établissement, responsable d'un autre diplôme, module désactivé (`tests/Assistant/`).
- Reste à tester : chaque rôle autorisé, et un responsable rattaché à deux établissements.
- Aucun nom, e-mail ou numéro d'étudiant dans les réponses, vérifié par un test sur le contenu.
- Pendant le pilote : les responsables obtiennent une réponse exacte à leurs questions courantes sans ouvrir l'écran correspondant.

## À décider

| Question | Recommandation | Bloque |
| --- | --- | --- |
| Quel modèle local, sur quel serveur ? | En choisir un qui sait appeler des outils en français | Étape 2 |
| Quel client MCP les responsables utiliseront-ils ? | Vérifier qu'il accepte un serveur HTTP avec un en-tête `Authorization` | Étape 5 |
| Des agrégats peuvent-ils sortir vers un fournisseur externe ? | Suivi avec le DPO par le porteur du projet | Ouverture à de vraies données |
| Le CAS propose-t-il OIDC ? | Poser la question à la DSI seulement si un client impose OAuth | Rien |
| Les responsables doivent-ils voir l'avancement des enseignements ? | Trancher séparément, pour l'interface et le MCP ensemble | Une V2 |

## Références

- Code : `PrevisionnelVoter`, `PrevisionnelSemestreProvider`, `StageVoter`, `StageCollectionAccessExtension`, `AnneeUniversitaireContext`, `ContexteEtablissement`, `back/config/packages/security.yaml`.
- Règles internes : [années universitaires](ANNEES_UNIVERSITAIRES.md), [voters](VOTERS.md), [rôles](ROLES_ET_ACCES.md), [multi-établissements](architecture/multi-etablissements.md), [avancement](AVANCEMENT_ENSEIGNEMENTS.md).
- Externes : [bundle MCP de Symfony](https://symfony.com/doc/current/ai/bundles/mcp-bundle.html), [MCP dans API Platform](https://api-platform.com/docs/core/mcp/), [autorisation MCP](https://modelcontextprotocol.io/docs/2026-07-28/tutorials/security/authorization).
