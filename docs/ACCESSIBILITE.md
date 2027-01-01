# Accessibilité : réglages d'affichage

Un panneau « Accessibilité » (barre du haut, bouton flottant sur les pages sans barre) règle la taille du texte, le thème sombre, le soulignement des liens, l'espacement du texte et la réduction des animations, pour toutes les applications.

## Données

- On enregistre des réglages, jamais un handicap ni le profil choisi (donnée de santé, article 9 du RGPD). Les boutons « Vision », « Lecture » et « Attention » cochent seulement des réglages.
- Hors connexion : `localStorage` du navigateur. Connecté : table `preference_affichage`, lue et modifiée par sa seule propriétaire via `GET` / `PATCH /api/preference_affichage/moi`.
- Sur un poste partagé, l'affichage d'un compte n'est pas recopié sur le compte suivant.

## Code

- Valeurs, profils et classes posées sur `<html>` : `shared/utils/affichage.js`.
- Mémorisation : `shared/stores/accessibiliteStore.js`.
- Styles : `shared/styles/layout/_accessibilite.scss`. Dimensionner en `rem` pour que la taille du texte s'applique.
- Ajouter un réglage : `affichage.js`, le panneau, l'entité `PreferenceAffichage` et une migration.

Ces réglages ne rendent pas l'application conforme au RGAA : voir [l'audit](AUDIT_ACCESSIBILITE.md).
