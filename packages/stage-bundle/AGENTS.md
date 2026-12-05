# Stages

- Lire `packages/stage-bundle/docs/tests.md` et les services/voters touchés. Le périmètre suit notamment période → semestre programme → diplôme/département, année et étudiant.
- L’identité des documents et les paramètres des règles légales viennent de l’établissement du stage (`src/Service/StageReglesLegales.php`) ; ne pas généraliser une identité historique à toutes les installations.
- Préserver les transitions, champs maîtrisés par le serveur, dépôts de rapports et liens publics d’évaluation entreprise. Examiner `src/Controller/StageEvaluationEntrepriseController.php`, `StagePdfController.php` et `src/Security/StageVoter.php` selon le flux.
- Tests : `vendor/bin/phpunit --testsuite StageBundle`. Les tests API sont transactionnels et peuvent être ignorés sans base ; les rapports de test utilisent un dossier temporaire. La roadmap décrit aussi du travail futur, pas uniquement des fonctionnalités implémentées.
