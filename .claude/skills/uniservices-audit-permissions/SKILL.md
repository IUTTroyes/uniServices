---
name: uniservices-audit-permissions
description: Auditer la sécurité et les permissions UniServices, notamment les accès croisés entre établissements, départements, services, diplômes et années.
---

# Auditer les accès UniServices

Lire les AGENTS.md applicables, `docs/VOTERS.md`, `docs/ROLES_ET_ACCES.md`, `docs/architecture/multi-etablissements.md` et le code actuel. Les chemins partent de la racine. Un audit demandé seul produit des constats ; ne pas corriger le code sans mandat de correction.

1. Délimiter les opérations et canaux : ressources API Platform, contrôleurs personnalisés, DTO/providers/processors, fichiers, exports/PDF, widgets, comptages, notifications et liens publics. Définir attendu documenté, comportement observé et question ouverte séparément.
2. Tracer utilisateur → affectations/packages → `PermissionResolver`/`UserEffectivePermissionService` → voter ou contrôle du contrôleur → requête → sérialisation. Vérifier le subject transmis, notamment pour `ROLE_RESP_PARCOURS`. Examiner `ContexteEtablissement`, `OrganisationQueryExtension` et `PerimetreOrganisationRegistry` sans supposer qu'ils couvrent les requêtes personnalisées.
3. Construire une matrice avec au moins deux établissements, deux départements si pertinents, un service administratif sans département, utilisateur local, rattachement direct, habilitation d'instance et non autorisé. Ajouter étudiant/propriétaire/destinataire/évaluateur selon le domaine. Séparer contexte annuel et permission métier.
4. Examiner les accès directs par ID/IRI, collections avant pagination, totaux, recherche, téléchargements et exports. Tester des en-têtes de contexte absents, invalides, inaccessibles et incohérents. Vérifier également un module désactivé et les effets du changement de contexte sur caches/stores.
5. Pour POST/PATCH et opérations métier, vérifier les objets entrants : changement de parent, établissement, service, département, étudiant, catégorie, privilèges et partage d'instance. Examiner `securityPostDenormalize` ou la validation équivalente, les groupes d'écriture et le maintien du périmètre initial lorsque nécessaire. Ne pas conclure à partir de la seule protection GET.
6. Préserver les exceptions explicites : modèles nationaux Unifolio, véhicules autorisés à plusieurs établissements, partage Document, conversations liées aux participants, liens publics métier. Une donnée sans département n'est pas automatiquement globale. Contrôler expiration/usage/portée des tokens dans le flux réel.
7. Vérifier les tests `tests/Security/` et ceux du bundle. Exécuter uniquement sur données isolées et sans notifications réelles. Un test de voter n'est pas une preuve du câblage HTTP ; un scan textuel (`scripts/check-multi-etablissements.php`) ne prouve pas l'absence de fuite.

Restituer les failles démontrables par priorité avec fichier/ligne, acteur, scénario, résultat attendu/observé et impact. Séparer les pistes à confirmer des failles établies ; lister explicitement les surfaces non auditées. Ne jamais conclure « sécurisé » à partir de tests partiels.
