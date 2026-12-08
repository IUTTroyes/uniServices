# Assistance

- Le périmètre suit ticket → catégorie → service → établissement. Les décisions documentées excluent la mutualisation des catégories/équipes entre établissements.
- Lire `src/Security/TicketVoter.php`, `src/State/Processor/TicketProcessor.php`, `MessageProcessor.php` et les opérations de `src/Entity/HelpdeskTicket.php` / `HelpdeskMessage.php` avant une modification.
- Conserver les distinctions auteur, assigné et agent habilité localement ou à l’instance. Contrôler aussi les relations reçues à la création/modification, les messages enfants et les pièces jointes, pas seulement le ticket déjà chargé.
- Vérifier la couverture réellement présente avant de proposer une commande : aucune suite HelpdeskBundle n’est déclarée dans le phpunit.xml.dist racine au moment de rédaction.
