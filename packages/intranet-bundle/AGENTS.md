# Pédagogie et scolarité

- Le métier est réparti entre ce bundle et `back/src/Entity/{Apc,Edt,Etudiant,Scolarite,Structure}` ; ne pas créer un bundle EDT sur la foi du README historique.
- Lire `docs/STRUCTURE_FORMATION.md`, `docs/STRUCTURE_SCOLARITE.md`, `docs/ANNEES_UNIVERSITAIRES.md` et `packages/intranet-bundle/docs/EVALUATIONS.md` selon la tâche. Conserver les liens diplôme → PN annuel → année de formation → semestre, et dossier annuel → inscription semestrielle.
- Examiner `src/EventListener/ScolariteIntegrityListener.php` et les services concernés avant de changer les cycles de sous-commission ou les résultats. Les historiques importés et résultats figés ne sont pas des données courantes à recalculer arbitrairement.
- Les tableaux de bord et emplois du temps ont des requêtes personnalisées : vérifier `src/Service/Dashboard/` et les contrôles du noyau ; ne pas supposer que le registre ORM les couvre.
