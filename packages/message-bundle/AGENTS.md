# Messagerie

- Le contrôle repose notamment sur `src/Controller/MessageController.php`, `src/Repository/MessageRepository.php` et `MessageDestinataireRepository.php` ; ne pas inventer un voter obligatoire absent du flux existant.
- Préserver la confidentialité expéditeur/destinataire, les états lu/archivé par destinataire et les droits sur les pièces jointes. Un rôle administratif ou l’appartenance au même établissement n’implique pas l’accès au contenu de toutes les conversations.
- Le contrôleur déclare un contexte annuel transversal. Examiner séparément le périmètre des annuaires/suggestions ; ne pas appliquer aveuglément le filtre annuel pédagogique aux historiques de messages.
- Tests : `vendor/bin/phpunit --testsuite MessageBundle` et `pnpm exec vitest run packages/message-bundle`. Vérifier les effets de copie email sans envoyer de messages réels pendant les tests.
