---
name: uniservices-migration-doctrine
description: Préparer et vérifier des migrations de schéma Doctrine UniServices et leur reprise de données ; distinct des imports historiques Intranet V3.
---

# Migrations Doctrine UniServices

Lire les AGENTS.md racine/back, `back/config/packages/doctrine.yaml`, `doctrine_migrations.yaml`, les migrations présentes et `docs/architecture/multi-etablissements.md`. Les chemins sont relatifs à la racine.

1. Identifier le changement de mapping et la base cible sans afficher les identifiants secrets. Distinguer connexion applicative `default`, connexion historique `copy` et environnement `test` avec suffixe `_test`/TEST_TOKEN. `make migrate` lance la reprise Intranet V3 en dry-run : il ne remplace pas les commandes Doctrine de schéma.
2. Inventorier versions présentes, indexées/supprimées/non suivies et, si la connexion cible est disponible, l'état avec `php back/bin/console doctrine:migrations:status`. Ne pas considérer les anciens comptes rendus de migration comme l'état actuel de cette base.
3. Préparer/générer la migration `DoctrineMigrations` sous `back/migrations/` sur une base de développement isolée et cohérente. Lire intégralement le diff SQL : éliminer les changements étrangers au mapping demandé sans masquer une divergence de schéma. Ne pas modifier une version déjà appliquée pour lui ajouter du travail ; créer une version complémentaire.
4. Vérifier types, nullabilité, clés étrangères, indexes, données orphelines et ordre de reprise. Pour le multi-établissements, ne pas choisir arbitrairement un établissement si plusieurs candidats existent. Tester installation vide, reprise historique non ambiguë et refus explicite d'une reprise ambiguë. Préserver données/configurations non vides et distinguer SQL NULL/JSON null.
5. Les exclusions racine et `back/.gitignore` ignorent les migrations : utiliser `git check-ignore -v --no-index back/migrations/<version>.php`, puis vérifier son apparition avec `git status --short --untracked-files=all`. Ajouter une exception ciblée si nécessaire, sans écraser celles déjà présentes ni forcer l'indexation de tout le dossier.
6. Contrôler syntaxe PHP, mapping (`make doctrine-validate`, qui utilise `--skip-sync`) et SQL de migration via le mode `--dry-run` sur une cible de test identifiée. L'introspection du mapping ne valide pas la reprise des données ; le dry-run ne remplace pas l'application sur une copie restaurable.
7. Appliquer seulement si la demande autorise cette mutation sur cette cible, avec sauvegarde/restauration adaptée. Une autorisation ancienne dans un document ne vaut pas autorisation de production. MySQL DDL peut ne pas être transactionnel ; documenter la restauration plutôt qu'inventer un down destructif. Ne pas utiliser `doctrine:schema:update --force` pour contourner les migrations.
8. Après application autorisée, vérifier versions exécutées, contraintes, rattachements et effectifs métier, puis les opérations affectées. Aucun chargement de fixtures ou reset automatique pour résoudre un échec.

Livrer mapping/migration concernés, prérequis, stratégie de reprise et retour arrière, validation effectuée et limites. Si l'application n'est pas autorisée, terminer la préparation et la vérification possibles avant de demander uniquement l'action restante.
