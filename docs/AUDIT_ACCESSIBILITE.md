# Audit d'accessibilité — RGAA 4.1.2 (31 décembre 2026)

Audit **partiel** : les 106 critères ont un statut, mais une partie reste à vérifier par une personne. Détail : [grille](accessibilite/grille-2026-12-31.md). Méthode reproductible : skill `uniservices-audit-rgaa`.

**Déclaration : « non conforme ».** Le taux de la grille porte sur les seuls critères tranchés et ne doit pas être publié.

## Méthode et échantillon

- Base jetable remplie avec les données de démonstration, compte fictif super administrateur et administrateur de département ; module Formation activé dans le seul navigateur d'audit.
- 48 pages passées au contrôle automatique (portail, profil, pages légales, Intranet, Stages, HelpDesk, Finances, Messagerie, Questionnaires, UniFolio, Parc auto, Configuration), plus la connexion et la liste des établissements.
- Clavier, fenêtre modale et erreur de formulaire : sur quelques écrans seulement. Largeur 320 px : 10 pages. Texte à 200 % avec espacement : 5 pages. Thème sombre : 7 pages.
- Non couverts : lecteur d'écran, compte étudiant, parcours en plusieurs étapes, documents PDF produits, super administration des départements (accès refusé au compte fictif).

## Points vérifiés comme corrects

Fenêtre de création d'un établissement : rôle et nom annoncés, focus placé dedans, Échap la ferme et le focus revient au bouton. Langue et titre de page présents partout, une zone principale par page, pas de défilement horizontal à 320 px sur les pages testées, pas de défaut de contraste de texte en thème sombre hors la date du portail.

## Corrections après l'audit (31 décembre 2026)

Priorités 1 à 5 traitées. La grille passe à 13 conformes, 9 non conformes, 19 non applicables et 65 à vérifier : un défaut corrigé reste « à vérifier » tant que tout l'échantillon n'a pas été retesté. Le taux reste provisoire.

| Priorité | Correction | Vérification |
|---|---|---|
| 1 | Menu de la barre du haut fermé au chargement, état annoncé, fermeture par Échap | Largeur mobile |
| 2 | Contour sur le menu latéral et les sélecteurs de l'en-tête | Accueil Intranet, au clavier |
| 3 | Listes de `ValidatedInput` reliées à leur étiquette, filtres et boutons à icône nommés | Parcours des pages sans paramètre, hors super administration |
| 4 | Message d'erreur relié au champ (`FormValidator`) | Un champ (année universitaire) |
| 5 | Titres d'accueil, `<footer>`, `lang`, logos, identifiants en double | Pages signalées |

Restent non conformes : graphiques (1.1, 1.6), couleurs (3.2, 3.3), éléments cliquables et actions au survol (7.3, 10.14), niveaux de titres (9.1), navigation (12.1, 12.6). À traiter avec la priorité 6 : boutons imbriqués dans des liens (liste des années universitaires).

## Priorités (constat initial)

| Ordre | Action | Critères | Effort |
|---|---|---|---|
| 1 | Menu de la barre du haut ouvert au chargement sur petit écran (classe `hidden` absente, `AppTopbar.vue`, déjà sur `main`) | 10.11, 7.1 | Faible |
| 2 | Focus visible sur le menu latéral et les sélecteurs de contexte | 10.7 | Faible |
| 3 | Étiquettes des filtres, noms des boutons et liens à icône seule | 11.1, 11.9, 7.1, 6.2 | Faible |
| 4 | Relier les erreurs aux champs dans `ValidatedInput` | 11.10 | Faible |
| 5 | Titres « Dashboard », `<footer>`, `lang`, alternatives des logos, identifiants en double | 8.x, 9.2, 12.6, 1.2, 1.3 | Faible |
| 6 | Éléments cliquables remplacés par des boutons, actions au survol visibles au focus | 7.3, 10.14 | Moyen |
| 7 | Couleurs : texte secondaire, bordures des champs, thèmes de module (**choix graphique à valider**) | 3.2, 3.3 | Moyen |
| 8 | Niveaux de titres | 9.1 | Moyen |
| 9 | Alternative textuelle ou tableau pour les graphiques | 1.1, 1.6 | Moyen |
| 10 | Second système de navigation : brancher la recherche ou créer un plan du site | 12.1 | Moyen à élevé |

## Tests à faire par une personne

| Test | Où | Résultat attendu |
|---|---|---|
| NVDA ou VoiceOver : connexion | `/auth/login` | Champs, erreurs et bouton annoncés ; échec de connexion vocalisé |
| NVDA ou VoiceOver : tableau | Liste des étudiants | En-têtes de colonne annoncés à chaque cellule, tri et filtres nommés |
| Lecteur d'écran : notification | Enregistrement d'un formulaire | Message lu sans déplacer le focus |
| Clavier seul : parcours complet | Demande d'achat, demande de stage, envoi d'un message | Terminé sans souris, sans piège, focus toujours visible |
| Zoom 200 % du navigateur | Mêmes parcours | Aucun texte ni bouton perdu |
| Documents PDF | Convention, bon de commande, exports | Texte sélectionnable, titres et ordre de lecture corrects |
| Vidéo | Trace UniFolio avec vidéo | Sous-titres ou transcription possibles |

---

# Premier passage (historique)

Ce n'est pas un audit de conformité RGAA : un échantillon de critères a été contrôlé, sans lecteur d'écran. Aucun taux de conformité ne peut en être tiré.

### Méthode

- Contrôle automatique maison dans le navigateur (contraste du texte, noms des boutons, étiquettes des champs, titres, repères) sur une base de test presque vide, avec un compte super administrateur.
- Écrans : connexion, portail, profil, configuration, notifications, établissements, accueils Intranet, Documents, HelpDesk, Stages, Questionnaires et Finances.
- Repérage dans le code (approximatif, à confirmer composant par composant).

### Constats, par priorité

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

### Corrections apportées le 31 décembre 2026

| Constat | État | Détail |
|---|---|---|
| 2 | Partiel | Boutons de la barre du haut nommés (menu, autres actions, compte). Les boutons à icône des modules restent à traiter. |
| 4 | Corrigé | Lien « Aller au contenu » (`LienEvitement.vue`) et zone `main` sur la mise en page commune et les pages publiques. |
| 5 | Corrigé | Titre tiré de `meta.title`, du fil d'Ariane ou du module (`shared/utils/titrePage.js`). |
| 6 | Corrigé | Recherche globale branchée le 1er janvier 2027 ([RECHERCHE.md](RECHERCHE.md)) : déclencheur nommé, palette au clavier, nombre de résultats annoncé. Critère 12.1 à réévaluer ; non testé avec un lecteur d'écran. |
| 7 | Corrigé | Page de connexion : `h1`, zone `main`, `autocomplete`, astérisque plus contrasté. |

Vérifié à l'écran sur la page de connexion seulement ; les écrans connectés sont couverts par les tests et la compilation, sans contrôle visuel après correction.

### Points satisfaisants

- Contour de focus visible au clavier et préférence système « réduire les animations » prises en compte (`shared/styles/layout/_utils.scss`).
- Aucune image sans attribut `alt` ni `tabindex` positif repéré sur les écrans testés.
- La déconnexion pour inactivité est à 24 heures : aucun réglage à prévoir.

### Non vérifié

Lecteurs d'écran, parcours complet au clavier (menus, fenêtres, tableaux), erreurs de formulaire, écrans avec de vraies données (70 tableaux dans le code), accueils Messagerie, Parc automobile et UniFolio, thème sombre au-delà du portail, documents PDF et e-mails.

### Suite proposée

1. Corrections peu coûteuses et communes : constats 2 (menu), 4, 5, 6, 7.
2. Contrastes : valider les nouvelles teintes (constat 1).
3. Clavier et noms des boutons dans les modules (2, 3).
4. Audit RGAA complet, puis déclaration d'accessibilité.
