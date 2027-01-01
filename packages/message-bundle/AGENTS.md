# Messagerie

- Le contrôle repose notamment sur `src/Controller/MessageController.php`, `src/Repository/MessageRepository.php` et `MessageDestinataireRepository.php` ; ne pas inventer un voter obligatoire absent du flux existant.
- Préserver la confidentialité expéditeur/destinataire, les états lu/archivé par destinataire et les droits sur les pièces jointes. Un rôle administratif ou l’appartenance au même établissement n’implique pas l’accès au contenu de toutes les conversations.
- Le contrôleur déclare un contexte annuel transversal. Examiner séparément le périmètre des annuaires/suggestions ; ne pas appliquer aveuglément le filtre annuel pédagogique aux historiques de messages.
- Tests : `vendor/bin/phpunit --testsuite MessageBundle` et `pnpm exec vitest run packages/message-bundle`. Vérifier les effets de copie email sans envoyer de messages réels pendant les tests.
- Règle confirmée le 01/01/2027 : tout personnel peut écrire à tout un département de son établissement. Les copies sont limitées au même périmètre que les destinataires principaux.
- Le contenu HTML ne s'affiche (écran, e-mail) qu'après `Services/ContenuMessage`, qui le reconstruit par liste blanche ; jamais de `v-html` sur `contenu`.
- Les copies e-mail sont mises en file (`emailAEnvoyer`) puis expédiées par `app:message:envoyer-emails`, tâche du planificateur créée par la migration : sans worker `scheduler_default`, rien ne part.
