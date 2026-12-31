# Audit d'accessibilité — premier passage (31 décembre 2026)

Ce n'est pas un audit de conformité RGAA : un échantillon de critères a été contrôlé, sans lecteur d'écran. Aucun taux de conformité ne peut en être tiré.

## Méthode

- Contrôle automatique maison dans le navigateur (contraste du texte, noms des boutons, étiquettes des champs, titres, repères) sur une base de test presque vide, avec un compte super administrateur.
- Écrans : connexion, portail, profil, configuration, notifications, établissements, accueils Intranet, Documents, HelpDesk, Stages, Questionnaires et Finances.
- Repérage dans le code (approximatif, à confirmer composant par composant).

## Constats, par priorité

| # | Constat | Étendue | Critère WCAG | Correction proposée | Effort |
|---|---|---|---|---|---|
| 1 | Contraste insuffisant des couleurs de module : texte blanc sur les boutons (1,9 configuration, 2,4 Stages, 2,9 HelpDesk, 3,8 Documents) et titres colorés sur fond clair (1,7 à 4,0). Minimum : 4,5 (3 pour un grand texte). | Presque tous les écrans | 1.4.3 | Foncer les teintes dans les thèmes de module | Moyen, choix graphique à valider |
| 2 | Boutons à icône seule sans nom : bouton du menu (tous les écrans avec barre), et environ 70 repérés dans le code (30 Formation, 15 Intranet, 9 Auth, 8 Stages). Une infobulle ne donne pas de nom. | Large | 4.1.2 | Ajouter `aria-label` | Faible, répétitif |
| 3 | Environ 35 éléments cliquables non atteignables au clavier (`div`, `span`, `i` avec `@click`) : documents, messagerie, adresse, formation. Les liens « Configuration » et « Ma structure » du portail n'ont pas de `href`. | Ciblé | 2.1.1 | Utiliser `button` ou `router-link` | Moyen |
| 4 | Aucun lien d'évitement, et pas de zone `main` sur la plupart des écrans. | Tous | 2.4.1, 1.3.1 | Corriger dans `AppLayout.vue` | Faible |
| 5 | Titre d'onglet « Uniservices » sur presque tous les écrans testés (seul Finances en avait un). | Tous | 2.4.2 | Renseigner `meta.title` sur les routes | Faible |
| 6 | Champ « Recherche » de la barre sans étiquette (le texte indicatif n'en tient pas lieu). | Tous les modules | 3.3.2 | `aria-label` ; vérifier aussi que la recherche fonctionne | Faible |
| 7 | Page de connexion sans titre ni zone `main`, champs sans `autocomplete`, astérisque rouge à 3,8. | Connexion | 1.3.1, 1.3.5, 1.4.3 | Corriger `LoginView.vue` | Faible |
| 8 | Niveaux de titres sautés (h1 puis h3) ; aucun h1 sur la configuration. | Plusieurs | 1.3.1 | Reprendre la hiérarchie | Faible |
| 9 | En texte très grand, des cartes du portail sont rognées et, à 320 px de large, le bouton du menu chevauche le titre. | Portail | 1.4.4, 1.4.10 | Colonnes et cartes à largeur souple | Moyen |
| 10 | Les messages disparaissent après 3 secondes (`shared/helpers/toast.js`). | Tous | 2.2.1 | Durée plus longue ou réglable (lot 2) | Faible |
| 11 | Graphiques (4 composants : EDT, notes, absences, parc automobile) : alternative textuelle à vérifier. | Ciblé | 1.1.1 | Tableau ou résumé associé | Moyen |

## Points satisfaisants

- Contour de focus visible au clavier et préférence système « réduire les animations » prises en compte (`shared/styles/layout/_utils.scss`).
- Aucune image sans attribut `alt` ni `tabindex` positif repéré sur les écrans testés.
- La déconnexion pour inactivité est à 24 heures : aucun réglage à prévoir.

## Non vérifié

Lecteurs d'écran, parcours complet au clavier (menus, fenêtres, tableaux), erreurs de formulaire, écrans avec de vraies données (70 tableaux dans le code), accueils Messagerie, Parc automobile et UniFolio, thème sombre au-delà du portail, documents PDF et e-mails.

## Suite proposée

1. Corrections peu coûteuses et communes : constats 2 (menu), 4, 5, 6, 7.
2. Contrastes : valider les nouvelles teintes (constat 1).
3. Clavier et noms des boutons dans les modules (2, 3).
4. Audit RGAA complet, puis déclaration d'accessibilité.
