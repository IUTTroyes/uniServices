# Instructions et skills des agents UniServices

État préparé le 3 décembre 2026 à partir du dépôt de travail, y compris les évolutions multi-établissements non encore commitées. Ce document décrit l'installation des instructions, pas une validation de l'application.

## Fichiers et source unique

| Emplacement | Rôle |
| --- | --- |
| `AGENTS.md` | Instructions communes, carte du dépôt, périmètres et commandes vérifiées dans les sources |
| `back/AGENTS.md` | Noyau, organisation, API Platform et Doctrine |
| `shared/AGENTS.md` | Composants communs, Axios, stores et contextes |
| `packages/AGENTS.md` | Conventions communes des modules |
| `packages/shell/AGENTS.md` | Application hôte Vue et intégration |
| `packages/{auth,document,finance,helpdesk,intranet,message,parcauto,questionnaire,stage,unifolio}-bundle/AGENTS.md` | Particularités métier et points d'entrée propres aux dix bundles |
| `CLAUDE.md` | Contenu historique conservé, ajout de `@AGENTS.md` et consigne de lecture des guides locaux |
| `.claude/skills/uniservices-*/SKILL.md` | Sept procédures canoniques |
| `.agents/skills/uniservices-*` | Sept liens symboliques relatifs vers les dossiers canoniques, sans copie de contenu |

Les conventions détaillées restent dans `ruleset.md` et le styleguide existant `.agents/rules/styleguide.md`. Les guides locaux contiennent les différences de domaine ; les skills décrivent les procédures ponctuelles. Modifier le skill canonique sous `.claude/skills/`, jamais créer une copie divergente côté Codex. Aucun hook, accès outil préautorisé ou réglage global d'agent n'a été ajouté.

## Skills disponibles

| Nom | Exemple de demande |
| --- | --- |
| `uniservices-creation-bundle` | Créer et raccorder un module, avec son périmètre et ses permissions |
| `uniservices-audit-permissions` | Auditer les accès croisés et les relations reçues en écriture |
| `uniservices-revue-code` | Relire les changements locaux sans les modifier |
| `uniservices-migration-doctrine` | Préparer une migration et sa reprise, sans application implicite |
| `uniservices-responsive` | Adapter et vérifier un écran sur plusieurs largeurs |
| `uniservices-audit-rgaa` | Auditer l'accessibilité selon le RGAA 4.1.2 et produire la grille |
| `uniservices-donnees-test` | Préparer des données fictives isolées et des scénarios de refus |
| `uniservices-verification-deploiement` | Vérifier les prérequis, builds et risques sans déployer |

Chaque SKILL.md possède un frontmatter YAML `name`/`description`, puis une procédure en français. Aucune dépendance à un outil propre à une application d'agent n'est imposée. Les commandes et chemins dans les procédures partent de la racine UniServices.

## Compatibilité et utilisation

- **Codex** : les skills de dépôt sont découverts dans `.agents/skills/`, avec prise en charge des liens de dossiers. Les instructions utilisent les AGENTS.md racine et imbriqués. Ouvrir le dépôt comme espace de travail et sélectionner le skill par son nom, par exemple `$uniservices-revue-code`. [Documentation officielle des skills](https://developers.openai.com/codex/skills).
- **Claude Code / Claude Agent** : emplacement projet `.claude/skills/`. Les skills peuvent être invoqués par `/uniservices-revue-code` dans Claude Code. La passerelle `@AGENTS.md` évite de recopier les instructions communes ; elle demande aussi de lire les guides locaux, sans dépendre de l'activation d'une découverte native d'AGENTS.md dans une version donnée. [Skills](https://code.claude.com/docs/en/skills) et [instructions/imports](https://code.claude.com/docs/en/memory).
- **JetBrains Air** : les instructions du checkout et la configuration de l'agent choisi sont utilisées, sans format Air supplémentaire. Les fichiers doivent donc être présents dans le checkout réel de la tâche ; les fichiers non commités de ce travail ne seront pas automatiquement présents dans un checkout distant. [Instructions de projet Air](https://www.jetbrains.com/help/air/project-instructions.html).
- **PhpStorm / AI Assistant** : la documentation décrit les sources locales de skills, le niveau Project dans `.agents/skills` et Claude Agent (Project) dans `.claude/skills`. Si la version installée ne les expose pas automatiquement, vérifier Settings → Tools → AI Assistant → Skills, ajouter le dossier canonique comme source locale du projet et utiliser « Try in chat ». Éviter d'installer une seconde copie du même skill ; ne pas créer systématiquement un miroir `.codex/skills`. [Documentation JetBrains](https://www.jetbrains.com/help/ai-assistant/agent-skills.html).

Ces formats et emplacements ont été confrontés à la documentation officielle. La version installée de Claude/Air/PhpStorm et le chargement effectif dans leurs interfaces n'ont pas été testés. Les liens ont été vérifiés sur ce poste macOS ; un checkout qui ne préserve pas les liens symboliques nécessite une vérification spécifique. Aucune synchronisation avec la mémoire de l'application Claude ou avec un projet de chat distant n'est supposée.

## Décisions, observations et écarts

- Les décisions de périmètre proviennent de `docs/architecture/multi-etablissements.md`, recoupées avec les services de permissions, contexte, voters et requêtes du dépôt courant. Ce document signale lui-même des parcours restant à valider.
- Le README contient encore des références Symfony 7/PHP 8.2 et un ancien edt-bundle. Les manifestes actuels demandent Symfony 8.1/PHP 8.4 ; les lockfiles précisent les versions installables. Le shell actuel est unique, contrairement au passage historique du CLAUDE.md sur les proxies frontend par bundle.
- Le CLAUDE.md historique présente PHPStan comme limité au noyau/Auth ; `back/phpstan.neon` inclut désormais aussi Document, Intranet, Unifolio, Helpdesk, Questionnaire et Stage. Finance, Message et Parcauto n'y figurent pas dans la liste actuelle. Les nouvelles instructions renvoient à la configuration réelle plutôt que figer une couverture obsolète.
- Pour Document, le code courant ajoute établissement obligatoire et partage d'instance explicite ; le tableau de la documentation multi-établissements reste plus sommaire. Le guide local pointe cet écart au lieu d'inventer une portée globale pour les objets sans département.
- Les workflows CI-back, CI-front et CI-cypress sont suivis par Git malgré leurs motifs d'exclusion. Les procédures demandent d'inventorier les fichiers suivis plutôt que déduire leur absence depuis `.gitignore`.
- `make test-db` détruit le schéma cible ; l'entrypoint Docker applique des migrations de production au démarrage. Aucun de ces mécanismes n'a été exécuté. Les anciennes autorisations de migration locale ne sont pas transformées en autorisation permanente.

## Vérifications et limites de cette livraison

- 15 AGENTS.md, 7 SKILL.md et leurs 7 liens de découverte contrôlés ; noms de skills uniques et chemins de référence explicites vérifiés.
- Frontmatter des sept skills analysé avec le parseur YAML Symfony déjà installé, avec contrôle des champs requis, noms et correspondance des dossiers. Le validateur Python fourni avec l'outil de création a été tenté mais ne peut pas démarrer : PyYAML n'est pas installé. Aucune dépendance n'a été ajoutée pour cette vérification.
- Contrôle des espaces/diffs, des liens et comparaison SHA-256 des fichiers préexistants au relevé initial. Seul CLAUDE.md doit changer parmi ces fichiers, par ajout ; les modifications applicatives et suppressions de migrations déjà présentes sont conservées.
- Pas de test applicatif, build, migration, chargement de fixtures, Docker, commit ou push exécuté pour cette livraison documentaire. Les succès/échecs historiques de la documentation ne sont pas présentés comme des résultats de cette session.
- L'inspection porte sur architecture, instructions, configurations, points d'entrée métier et exemples de tests : elle ne constitue pas un audit exhaustif de sécurité, un test comportemental des agents ni une validation de production.
