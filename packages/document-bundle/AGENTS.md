# Documents

- Examiner `src/Entity/PerimetreDocumentTrait.php`, `src/Security/DocumentVoter.php`, `src/Doctrine/` et `src/State/` : le code courant porte un établissement obligatoire et un partage d’instance explicite, en plus des droits métier et éventuels départements.
- Le tableau historique de `docs/architecture/multi-etablissements.md` décrit encore sommairement ce domaine ; ne pas en déduire qu’un département absent signifie un document public.
- Contrôler la cohérence catégorie/document/établissement et les changements de `partageInstance` ; vérifier listes, lecture individuelle, dépôt, téléchargement et widgets avec les mêmes restrictions.
- Frontend : `assets/service/documentService.ts` et `assets/components/Documents/DocumentUploadModal.vue`. Tester les refus de lecture/écriture croisés et les téléchargements, pas uniquement la présence des boutons.
