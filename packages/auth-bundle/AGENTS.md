# Authentification et administration

- Le métier partagé de session et permissions reste dans le noyau ; les écrans de configuration sont dans ce bundle. Examiner `back/src/Controller/SecurityController.php`, `back/src/Controller/OrganisationController.php` et `back/src/Controller/OrganisationStructuresController.php` avec les vues touchées.
- Les pages `assets/views/configuration/Organisation*.vue` administrent des habilitations par périmètre. Conserver les autres affectations lors d’une édition locale ; ne pas exposer les champs sensibles via une écriture générique Personnel.
- Références : `docs/AUTH_SECURE_TOKENS.md`, `docs/ETABLISSEMENT_INTEGRATIONS_SYSTEM.md`. Pour les contextes, vérifier aussi les tests `tests/Security/Organisation*` et les tests frontend de configuration.
