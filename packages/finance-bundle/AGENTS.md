# Finances

- Lire `packages/finance-bundle/docs/README.md` puis `src/Security/FinanceAccess.php`, `FinanceVoter.php` et `src/Doctrine/FinanceVisibiliteExtension.php` pour la politique actuelle.
- Une commande est imputée à un département ou service ; les gestionnaires locaux restent dans leur établissement, les habilitations d’instance sont explicites. Conserver les distinctions demandeur, valideur, gestionnaire et les transitions métier existantes.
- Vérifier le même périmètre sur listes, PDF (`src/Controller/FinancePdfController.php`), notifications et récapitulatifs (`src/Service/Notification/`). Une sélection de destinataires trop large peut divulguer des données même si les listes sont filtrées.
- Tests : `vendor/bin/phpunit --testsuite FinanceBundle`. La suite réussie ne démontre pas à elle seule tous les parcours HTTP ou les exports.
