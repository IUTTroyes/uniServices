# Frontend partagé

- Lire `ruleset.md`, `.agents/rules/styleguide.md` et, pour les formulaires, `shared/components/components/Forms/README.md`. Réutiliser les composants de `@components` et leurs props réelles, avec skeletons pour les lectures et `GlobalLoader` pour les opérations bloquantes.
- Une modification ici peut affecter tous les bundles : rechercher les consommateurs avant de changer une signature, un alias, un style ou un comportement de store.
- Toute requête HTTP est une fonction de `shared/requests/` (modèle `apiCall` décrit dans `ruleset.md`), exportée par `shared/requests/index.ts`. `shared/helpers/axios.js` centralise session, rafraîchissement et contextes ; `shared/helpers/contexteEtablissement.js`, `shared/stores/securityStore.ts` et `shared/stores/user_stores/userStore.js` participent au changement de périmètre. Ne pas conserver les données/autorisations d'un ancien contexte après changement.
- Les permissions frontend pilotent l'interface, pas l'autorisation serveur. Préserver les états sans département accessible et avec établissement unique.
- `shared/global-data/tools.generated.json` est généré depuis les métadonnées des bundles : modifier la source puis régénérer, pas le catalogue seul.
- Vérifier les tests des consommateurs concernés et le build shell si le contrat ou les styles communs changent. Une suite jsdom ne valide pas le rendu responsive : utiliser le skill dédié.
