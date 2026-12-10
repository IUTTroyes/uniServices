# Shell Vue

- `packages/shell/assets/bundles-registry.js` importe les manifests des modules. Vérifier aussi `packages/shell/assets/router/index.js`, les widgets et `packages/shell/vite.config.js` pour l'intégration.
- Le développement actuel utilise un shell unique (`make start-front`, port 3000) ; ne pas réintroduire le modèle historique de serveurs/proxies frontend par bundle décrit dans l'ancien CLAUDE.md.
- Le build `pnpm --filter @uni-service/shell build` génère `back/public/app/`. Ne pas éditer les fichiers compilés pour corriger les sources.
- Préserver les gardes de navigation et le rechargement menus/permissions/données au changement d'établissement ou de département. Tester un utilisateur sans département et un module désactivé ; les gardes restent complémentaires aux contrôles backend.
