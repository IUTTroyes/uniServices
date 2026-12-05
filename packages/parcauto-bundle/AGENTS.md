# Parc automobile

- Lire `docs/PARCAUTO.md`, `src/Service/PerimetreParcauto.php`, `GestionParcauto.php` et `src/Security/ParcautoVoter.php`.
- Distinguer propriétaire du véhicule (nullable), établissements autorisés et établissement demandeur de la réservation. La visibilité d’un véhicule mutualisé n’autorise pas sa gestion locale par un non-propriétaire.
- La vue `perimetre=instance` est contrôlée côté serveur et nécessite l’habilitation correspondante. Conserver l’imputation des trajets/kilomètres au demandeur et de l’entretien au propriétaire ; examiner séparément planning, réservations, journal et statistiques.
- Préserver disponibilité, statuts et cohérence kilométrique dans les services existants. La concurrence des réservations reste un scénario à vérifier, pas une garantie déduite des contrôles unitaires. Les tests organisation transverses sont dans `tests/Security/OrganisationBundlesTest.php`.
