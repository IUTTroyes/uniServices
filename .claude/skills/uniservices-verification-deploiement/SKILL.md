---
name: uniservices-verification-deploiement
description: Vérifier la préparation au déploiement UniServices, les builds, migrations et parcours critiques ; ne déploie pas implicitement.
---

# Vérifier un déploiement UniServices

Lire les AGENTS.md applicables, `Makefile`, `back/Makefile`, `docs/releases.md`, `docs/architecture/multi-etablissements.md`, les manifestes/lockfiles et les fichiers de déploiement réellement utilisés. Les chemins partent de la racine. Une vérification n'autorise pas un déploiement, une migration réelle, un push ou un redémarrage.

1. Identifier révision, environnement, architecture d'hébergement et cible de base. Si inconnus, effectuer les vérifications statiques puis expliciter ce qui manque. Ne pas déduire une chaîne CI/CD complète du README : inventorier les workflows suivis avec `git ls-files .github/workflows` ; certains noms CI sont ignorés par `.gitignore`.
2. Comparer les versions requises dans Composer/packageManager/lockfiles au runtime prévu. Vérifier extensions PHP et services utilisés (base, fichiers, emails, Messenger, rendu PDF/renderer selon les modules). Ne pas installer ni mettre à jour des dépendances uniquement pour inspecter les exigences.
3. Examiner scripts et commandes avant exécution. `make check-back`/`check-front` installent des dépendances ; le test backend du Makefile n'est pas nécessairement la suite racine. Exécuter explicitement les suites pertinentes, signaler tests ignorés et périmètre PHPStan réel. Vérifier conteneur/mapping et `pnpm --filter @uni-service/shell build` si l'environnement le permet ; le renderer Unifolio a un build distinct.
4. Vérifier migration versionnée, état cible si accessible, essai sur copie, sauvegarde/restauration et prérequis de données. Lire le skill migration si ce volet est demandé. L'état historique décrit dans la documentation ne valide pas la cible à déployer.
5. Lire les configurations sans afficher les valeurs secrètes. Vérifier besoins JWT, URLs, CORS/cookies, stockage persistant, permissions des répertoires, logs/cache et services externes selon le mode choisi. Les documents multi-établissements rapportent une consigne de travail sans Docker : ne pas démarrer Docker comme méthode de vérification par défaut.
6. Si Docker est la cible explicitement choisie, inspecter `docker/Dockerfile`, compose et `docker/scripts/entrypoint.sh` sans les lancer : l'entrypoint copie les assets, change des permissions, chauffe le cache et exécute automatiquement les migrations en production. Un démarrage n'est donc pas un simple contrôle en lecture seule.
7. Préparer les contrôles fonctionnels après déploiement autorisé : authentification/refresh, changement établissement/département/année, module désactivé, utilisateur sans département, refus d'accès croisé, téléchargements et parcours métier touchés. Pour les notifications, utiliser un transport de test ou une destination explicitement prévue. Ne pas envoyer de message réel pour un smoke test implicite.

Livrer un tableau de contrôles réussis/échoués/non exécutés, les blocages et le plan de retour arrière. Distinguer préparation vérifiée localement et déploiement effectivement validé ; ne pas déclarer prêt pour la production sur le seul build frontend. Préparer un résultat révisable avant toute demande d'autorisation de publication restante.
