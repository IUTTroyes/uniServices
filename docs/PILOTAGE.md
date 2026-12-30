# Page de pilotage

`/auth/configuration/pilotage`, réservée au super administrateur (`SUPER_ADMIN`, contrôlé par `PilotageController`).
Elle présente les alertes des applications, l'état des services et les tâches planifiées.

## Déclarer une alerte depuis un package

Implémenter `App\Extension\AlerteProviderInterface` : la classe est enregistrée seule.

- `getAlertes()` ne renvoie rien lorsque tout est en ordre.
- Titre, message et éléments sont affichés tels quels : ni secret ni message technique.
- Le lien est une route du frontend.
- Une exception affiche « Contrôle indisponible » avec le libellé, sans interrompre les autres.

Exemple : `packages/stage-bundle/src/Pilotage/ResponsablesSansRoleAlerte.php`.

## Ajouter un contrôle de service

Implémenter `App\Pilotage\Controle\ControleServiceInterface` (priorité d'affichage avec `#[AsTaggedItem]`).
Le contrôle doit répondre en environ 2 secondes et ne rien envoyer ni écrire.
Ses messages ne citent ni hôte, ni chemin, ni exception ; le détail va dans les journaux.

## Tâches planifiées

Le résultat de chaque exécution est enregistré par `SchedulerEventListener` (migration `Version20261230110000`).
Le worker ne signale pas sa présence : une tâche est « en retard » quinze minutes après l'échéance qui suit sa dernière
exécution. Une tâche jamais exécutée ne permet donc pas de détecter un worker arrêté. Après une modification de la
récurrence, un retard peut apparaître jusqu'à l'exécution suivante.
