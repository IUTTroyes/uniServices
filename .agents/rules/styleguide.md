# Styleguide & Design System Frontend (UniServices)

Toutes les interfaces Vue 3 doivent respecter le système de design d'UniServices.

## Règle fondamentale : Toujours utiliser `@components`

Avant de concevoir du HTML ou des composants ad-hoc, exploitez les composants partagés dans `@components` (`shared/components/`) :

1. **En-têtes de page** : Utilisez toujours `HeaderComponent` (`:titre`, `:description`, `:icon`, `:color`, `:show-back`, `back-url`, et le slot `#actions`).
2. **Métriques et statistiques** : Utilisez `Kpi` (`:label`, `:value`, `:icon`, `:color`, `:description`, `:to`, `:loading`). Ne fabriquez pas de blocs KPI manuellement.
3. **Cartes conteneurs** : Utilisez `Card` (`:title`, `:subtitle`, `:icon`, `:color`, `:badge`, `#header-actions`).
4. **États vides** : Utilisez `EmptyState` (`:title`, `:description`, `:icon`, `:color`, `:compact`, `:action-label`, `@action`). À utiliser au niveau page et dans le slot `#empty` de DataTable avec `compact`.
5. **Indicateurs de chargement & Squelettes (Loaders)** :
   * **`ListSkeleton` / `SimpleSkeleton`** : À utiliser obligatoirement pour le chargement asynchrone des données de consultation (listes, tableaux, trombinoscopes, grilles de cartes, fiches et sélecteurs). Ils préservent l'empreinte spatiale (zéro Cumulative Layout Shift / saut de page) et améliorent significativement la vitesse perçue.
   * **`GlobalLoader`** : Réservé exclusivement aux opérations de traitement bloquantes (ex: synchronisation externe Apogée, export massif PDF/Excel, initialisation pleine page ou vérification de session).
   * **Règle absolue** : Ne jamais créer de spinner ad-hoc en CSS (`animate-spin`) ou de loader inline non standardisé.
6. **Boutons d'action verticaux** : Utilisez `ActionButtonVertical` dans `#actions` du Header ou les toolbars.
7. **Boutons avec confirmation** : Utilisez `ButtonDelete`, `ButtonSave`, `ButtonDuplicate` pour les actions critiques (intégration `ConfirmDialog`).
   * Ne jamais utiliser `window.confirm`.
8. **Statuts & Badges** : Utilisez le composant PrimeVue `<Tag :value="..." :severity="..." />` avec les sévérités : `'success' | 'warn' | 'info' | 'danger' | 'secondary' | 'primary'`.
9. **Icônes polymorphes** : Les composants acceptent indifféremment les composants Heroicons (`@heroicons/vue/24/outline`) et les classes PrimeIcons (`pi pi-...`).
10. **Formulaires** : Utilisez `ValidatedInput` et `validationRules` pour les champs saisis (types gérés, dont `toggle`, `autocomplete`, `checkbox` et `checkbox-group`, et options `input-attrs`, `compact`, `display`, `rows` : voir `shared/components/components/Forms/README.md`). Les filtres et recherches de liste restent des composants PrimeVue.
11. **Droits** : Conditionnez un affichage aux droits avec `PermissionGuard` (rôle du catalogue ou permission composite de `shared/utils/permissions.js`), jamais avec un test de rôle en dur.
12. **Thème de couleur** : Utilisez les clés de thème : `'blue' | 'emerald' | 'amber' | 'purple' | 'indigo' | 'red' | 'gray' | 'teal' | 'orange'`.
13. **Sélecteur de département** : Utilisez `DepartementSelect` (`@components`) pour tout sélecteur de département (pastille couleur, chargement automatique ou liste fournie, `include-global`, `include-all`).
14. **Affichage d'un département** : Utilisez `DepartementBadge` (`@components`, `:departement`, `empty-label`) pour montrer le département d'une ligne, d'une fiche ou d'une carte (colonne de tableau comprise). Ne pas écrire le libellé seul en texte, ni fabriquer un `Tag` ou une pastille à la main. `DepartementSelect` reste réservé à la saisie et au filtre.
15. **Choix des icônes** : jamais d'emoji comme icône d'interface. PrimeIcons (`pi pi-...`) sur les composants PrimeVue, les lignes et les tuiles ; Heroicons outline pour les en-têtes et les `ActionButtonVertical`. Une action garde la même icône partout (`pi pi-download` télécharger, `pi pi-pencil` modifier, `pi pi-plus` ajouter, `pi pi-search` rechercher). Un bouton sans texte porte un `aria-label`.
16. **Choix d'un personnel** : utilisez `PersonnelSelect` (`@components`, `perimetre`, `categorie`, `multiple`), jamais un `Select` rempli à la main. Composants métier : `/app/auth/configuration/styleguide/composants`.

Pour la documentation complète et les exemples de code, référez-vous à :
[docs/STYLEGUIDE_AI_AGENTS.md](../../docs/STYLEGUIDE_AI_AGENTS.md).
Démonstration interactive en local : `/app/auth/configuration/styleguide`.
