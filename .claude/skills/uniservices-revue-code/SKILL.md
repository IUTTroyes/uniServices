---
name: uniservices-revue-code
description: Relire un diff UniServices pour détecter régressions métier, défauts de permissions, contrats API ou tests manquants, sans modifier le code.
---

# Revue de code UniServices

Lire les AGENTS.md des fichiers concernés et ruleset.md. Les chemins sont relatifs à la racine.

- Identifier la cible réelle : modifications locales, commit ou comparaison de branches. Pour le travail local, lire séparément `git diff`, `git diff --cached` et les fichiers non suivis pertinents. Ne pas confondre une suppression indexée et une migration de remplacement non suivie. Ne pas modifier le code pendant une revue seule.
- Lire le contexte, les appelants, les contrats et tests autour des lignes modifiées. Rechercher une régression déclenchable plutôt qu'une préférence stylistique. Une décision métier non documentée devient une question, pas un défaut inventé.
- Examiner les dimensions propres au dépôt : niveaux de permissions, année de ressource vs année sélectionnée, rattachements proposés en écriture, filtres avant pagination et cohérence des totaux/exports, héritage de configuration, confidentialité des notifications, transitions métier et exceptions de partage.
- Pour le frontend, vérifier contrats Axios/Pinia, rafraîchissement après changement de contexte, forme des filtres PrimeVue, états de chargement/erreur/vide et impact des composants partagés. Vérifier les manifests et alias si l'intégration change.
- Pour Doctrine, vérifier reprise des données, caractère versionnable de la migration, déploiement sur historique et risques MySQL DDL. Pour les tests API, différencier succès et tests ignorés faute de base.
- Exécuter les vérifications ciblées utiles si disponibles et adaptées au mandat. Rapporter un blocage d'environnement sans modifier les dépendances ou la base pour une revue seule.

Présenter d'abord les constats actionnables, triés par gravité : fichier et petite plage de lignes, scénario déclencheur, impact et correction suggérée. Ne pas traiter les défauts préexistants comme introduits par le diff. Terminer par les incertitudes et vérifications ; s'il n'y a aucun constat, le dire avec les limites de couverture, sans garantie générale.
