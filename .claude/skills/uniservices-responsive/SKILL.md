---
name: uniservices-responsive
description: Adapter et vérifier les interfaces Vue UniServices sur mobile, tablette et bureau en conservant le design system et les parcours métier.
---

# Responsive UniServices

Lire les AGENTS.md du module/shared, `ruleset.md`, `.agents/rules/styleguide.md`, `docs/STYLEGUIDE_AI_AGENTS.md` et, pour les formulaires, `shared/components/components/Forms/README.md`. Les chemins sont relatifs à la racine.

1. Identifier l'écran, ses composants communs et les usages voisins avant de modifier les styles. Réutiliser HeaderComponent, Card, Kpi, EmptyState et les composants de formulaire existants ; consulter leurs props plutôt qu'en inventer.
2. Examiner shell/topbar/navigation, sélecteurs établissement/département/année, actions, tableaux et dialogues ensemble. Garder les actions métier accessibles ; ne pas cacher simplement les colonnes indispensables sur mobile. Pour les données larges, choisir défilement local ou présentation adaptée au contrat du composant.
3. Conserver couleurs de thème, Tags PrimeVue et skeletons. Vérifier libellés longs, valeurs absentes, erreurs, états vides, chargement, textes multiligne et contenus volumineux. Vérifier clavier, focus, labels et boutons icônes ; éviter débordement horizontal de la page et actions hors dialogue.
4. Tester visuellement plusieurs largeurs (par exemple 375, 768 et 1440 px, repères de test proposés et non breakpoints officiels du projet), ainsi que zoom et navigation clavier. Examiner les breakpoints réellement définis dans les styles/composants. Vérifier un seul établissement et un utilisateur sans département, sans modifier ses autorisations pour rendre l'écran testable.
5. Lancer `pnpm exec vitest run <tests-concernés>` pour la logique touchée et le build shell si nécessaire. Vitest/jsdom ne valide pas la mise en page. Si aucun navigateur/session utilisable n'est disponible, préciser que le rendu reste à vérifier et fournir les scénarios exacts.

Livrer écrans et composants modifiés, largeurs/parcours effectivement observés, vérifications et limites. Ne pas généraliser une correction locale à tout le design system sans examiner ses consommateurs.
