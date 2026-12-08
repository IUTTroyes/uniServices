---
name: uniservices-donnees-test
description: Créer des jeux de données fictifs et isolés pour tester UniServices, ses relations pédagogiques et ses périmètres multi-établissements.
---

# Données de test UniServices

Lire les AGENTS.md applicables, `packages/stage-bundle/docs/tests.md`, les helpers `packages/stage-bundle/tests/Api/StageApiTestCase.php` et `packages/questionnaire-bundle/tests/Api/QuestionnaireApiTestCase.php` selon le domaine. Les chemins sont relatifs à la racine.

1. Déterminer si la demande vise un test unitaire en mémoire, un test API transactionnel ou une démonstration persistante. Préférer les builders existants au chargement global de fixtures. Examiner `back/src/DataFixtures/` et leurs dépendances avant toute réutilisation : leur présence ne prouve pas qu'ils modélisent déjà tous les établissements.
2. Créer uniquement les relations requises par le scénario. Pour la pédagogie, respecter établissement → département → diplôme/PN annuel → année/semestre et dossier annuel → inscription semestrielle. Pour un établissement administratif, utiliser services et rattachements directs, sans département fictif.
3. Pour tester l'isolation, créer deux établissements distincts, utilisateur local, utilisateur directement rattaché, habilitation d'instance et utilisateur refusé. Ajouter diplôme restreint, année différente, catégorie/document ou véhicule partagé selon le domaine. Attribuer permissions et packages aux bons niveaux ; ne pas donner SUPER_ADMIN à tous les acteurs.
4. Utiliser des données fictives déterministes et adresses `example.test`, sans recopier de dump ni de données personnelles. Isoler aussi uploads et rapports dans un dossier temporaire ; neutraliser transports email/Messenger et intégrations réelles via la configuration de test adaptée.
5. Avant tout test connecté, vérifier la cible effective en environnement `test`, le suffixe Doctrine et TEST_TOKEN sans exposer de secrets. `make test-db` lance `schema:drop --force --full-database` puis `schema:create` : l'exécuter uniquement sur la base de test jetable identifiée et autorisée. Un suffixe attendu ne suffit pas à prouver la connexion utilisée.
6. Réutiliser transactions et rollback des tests API ; vérifier que le scénario ne sort pas de leur portée. Pour une démonstration persistante autorisée, prévoir marqueur, création répétable et suppression ciblée des seules données créées. `doctrine:fixtures:load` peut purger ; `--append` ne garantit ni idempotence ni sûreté sur données réelles.
7. Exécuter les scénarios et confirmer leurs assertions positives et négatives. Rapporter les tests ignorés faute de base séparément, sans annoncer que les parcours HTTP sont validés.

Livrer acteurs, relations, cas couverts, isolation/nettoyage et vérifications. Aucune base existante ne doit être réinitialisée simplement pour disposer d'un exemple.
