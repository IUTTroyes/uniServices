---
name: uniservices-audit-rgaa
description: Auditer l'accessibilité d'UniServices selon le RGAA 4.1.2 (106 critères), sur un échantillon de pages et une base fictive isolée, et produire la grille et le rapport.
---

# Audit RGAA 4.1.2

Référence : le texte officiel, https://accessibilite.numerique.gouv.fr/methode/criteres-et-tests/. `references/criteres.tsv` n'en donne que des libellés courts : lire le critère officiel et ses tests avant de trancher un cas douteux. Vérifier la version en vigueur au début de chaque audit.

## Honnêteté du résultat

- Statuts : `C`, `NC`, `NA` (aucun contenu concerné sur l'échantillon, vérifié aussi dans le code) et `AV` (à vérifier).
- Un critère est `NC` dès qu'une page de l'échantillon le viole, avec la page ou le fichier en preuve. Il n'est `C` que si ses tests ont été faits sur tout l'échantillon. Sinon `AV`.
- Un contrôle automatique sans alerte ne prouve pas la conformité.
- Tant qu'il reste des `AV`, le taux est provisoire et la déclaration reste « non conforme ».
- Sans essai avec un lecteur d'écran par une personne, les critères de restitution restent `AV`.

## Échantillon

Connexion, portail, profil, notifications, mentions légales, données personnelles, déclaration d'accessibilité, page d'erreur ; une page d'accueil par module actif ; au moins un tableau rempli, un formulaire, une fenêtre modale, un parcours en plusieurs étapes et un téléchargement. Noter les adresses réellement contrôlées.

## Environnement isolé

Ne jamais auditer sur la base de développement ou de production : l'audit demande des données et un compte fictifs.

1. Dans `back/.env.test.local` (le sauvegarder), viser une base `<nom>_a11y` : l'environnement de test ajoute `_test`. Créer cette base (PDO : `doctrine:database:create` échoue sur MariaDB), puis `APP_ENV=test php back/bin/console doctrine:schema:create` et charger des données fictives (skill `uniservices-donnees-test`).
2. Back : `php -S localhost:8765 -t back/public .claude/skills/uniservices-audit-rgaa/scripts/routeur-audit.php`.
3. Front : `VITE_BASE_URL=http://localhost:8765 VITE_API_URL=http://localhost:8765 pnpm --filter @uni-service/shell exec vite --port 5199 --strictPort`. Sans `VITE_API_URL`, le `.env` racine redirige la connexion vers le serveur de développement.
4. Vérifier par une connexion du compte fictif que le front atteint bien le serveur d'audit.
5. À la fin : arrêter les serveurs, supprimer la base jetable, restaurer `.env.test.local` et toute configuration d'aperçu.

## Contrôles par page

1. `scripts/controle-navigateur.js` en thème clair, puis contraste en thème sombre.
2. Clavier : tabulation complète (ordre, focus visible, pièges), ouverture et fermeture des menus et fenêtres, retour du focus.
3. Largeur 320 px et hauteur 256 px ; texte à 200 % ; espacement WCAG (réglage « Espacer les lettres et les lignes »).
4. Formulaire envoyé vide puis avec des erreurs : message, lien avec le champ, suggestion.
5. Code : `rg` sur les motifs répétés (`@click` sur `div`/`span`, boutons à icône seule, `<Chart`, `<iframe`, `<video`, `target="_blank"`).

## À faire par une personne

Restitution NVDA ou JAWS (Windows) et VoiceOver (macOS, iOS) : annonce des composants, des messages de statut et des fenêtres ; pertinence des alternatives, titres, intitulés et étiquettes ; documents PDF produits ; essai par des personnes concernées. Indiquer pour chaque test la page, l'action et la restitution attendue.

## Livrables

- `docs/accessibilite/resultats-AAAA-MM-JJ.tsv` : un statut et un constat pour chacun des 106 critères.
- `docs/accessibilite/grille-AAAA-MM-JJ.md` : `python3 .claude/skills/uniservices-audit-rgaa/scripts/grille.py <tsv> <md>`.
- `docs/AUDIT_ACCESSIBILITE.md` : méthode, échantillon, priorités, tests manuels restants, évolution depuis l'audit précédent.

Ne corriger les défauts que si la demande le prévoit.
