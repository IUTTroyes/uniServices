# Questionnaires

- Lire `packages/questionnaire-bundle/docs/README.md`, `src/Security/QuestionnaireAccess.php`, `QuestionnaireVoter.php` et `QuestionnaireResolver.php` ; le questionnaire reste départemental, même dans une installation avec établissements administratifs.
- Pour section/question/invitation, remonter au questionnaire parent et vérifier les relations proposées. Préserver les restrictions selon auteur, gestionnaire, destinataire, sections visibles et synthèse ; un UUID connu ne constitue pas un droit.
- La structure, publication et duplication sont dans `src/Domain/Questionnaire/`. Les DTO runtime et liens d’invitation nécessitent leur propre contrôle ; ne pas supposer que le filtrage ORM des entités couvre ces opérations.
- Tests : `vendor/bin/phpunit --testsuite QuestionnaireBundle`. Examiner `tests/Api/QuestionnaireApiTestCase.php` avant les tests API ; vérifier que ceux-ci ont été exécutés, pas ignorés.
