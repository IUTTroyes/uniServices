# Noyau Symfony

- Lire `ruleset.md` et les guides métier concernés. Entités transverses dans `back/src/Entity`, opérations API Platform dans les ressources/State, requêtes dans les repositories, autorisations dans Security ; suivre la classe voisine plutôt qu'introduire une architecture parallèle.
- Pour l'organisation, examiner `back/src/Organisation/`, `back/src/Security/UserEffectivePermissionService.php` et les tests `tests/Security/Organisation*` / `MultiEtablissementTest.php`. Les établissements accessibles à la navigation ne déterminent pas seuls les droits sur leurs données.
- Pour une ressource annuelle, examiner `back/src/AnneeUniversitaire/PerimetreAnnuelRegistry.php`, l'attribut `ContexteAnnuel` et les requêtes hors API Platform. Distinguer année active, sélectionnée et portée par la ressource.
- Les habilitations sensibles de Personnel ne passent pas par une écriture générique : vérifier les groupes de sérialisation et les opérations dédiées d'Organisation. Conserver les vérifications de cohérence des affectations et les restrictions de cycle de vie des structures.
- Migrations sous `back/migrations/`, namespace `DoctrineMigrations`. Les exclusions Git racine/backend rendent nécessaire `git check-ignore -v <migration>` ; ne pas perdre les exceptions existantes. Utiliser le skill de migration pour un changement de mapping.
- La connexion Doctrine `copy` sert à la reprise V3 ; ne pas la confondre avec la base applicative ni une base de test. Ne pas charger de fixtures dans la base locale existante par défaut.
- Les tests Core se lancent depuis la racine avec `vendor/bin/phpunit --testsuite Core`. Les tests API nécessitent un environnement isolé ; une base absente peut produire des tests ignorés.
