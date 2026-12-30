<?php

namespace App\Pilotage;

use App\Entity\Scheduler\SchedulerTask;
use App\Repository\Scheduler\SchedulerTaskRepository;
use Symfony\Component\Scheduler\Trigger\CronExpressionTrigger;

/**
 * Situation de chaque tâche planifiée. Le worker ne signale pas sa présence : un retard sur l'échéance qui suit la
 * dernière exécution est le seul indice d'un arrêt.
 */
class EtatDesTaches
{
    private const TOLERANCE = '+15 minutes';

    public function __construct(private readonly SchedulerTaskRepository $taches)
    {
    }

    /** @return list<array{id: ?int, nom: string, etat: string, derniereExecution: ?string, dernierEchec: ?string}> */
    public function lister(?\DateTimeImmutable $maintenant = null): array
    {
        $maintenant ??= new \DateTimeImmutable();

        return array_map(fn (SchedulerTask $tache) => [
            'id' => $tache->getId(),
            'nom' => $tache->getName(),
            'etat' => $this->etat($tache, $maintenant),
            'derniereExecution' => $tache->getLastRun()?->format(\DATE_ATOM),
            'dernierEchec' => $tache->getLastFailure()?->format(\DATE_ATOM),
        ], $this->taches->findBy([], ['name' => 'ASC']));
    }

    /** @return 'inactive'|'invalide'|'jamais'|'retard'|'echec'|'succes'|'inconnu' */
    public function etat(SchedulerTask $tache, \DateTimeImmutable $maintenant): string
    {
        if (!$tache->isActive()) {
            return 'inactive';
        }
        try {
            $declencheur = CronExpressionTrigger::fromSpec($tache->getCronExpression());
        } catch (\InvalidArgumentException) {
            return 'invalide';
        }
        $derniere = $tache->getLastRun();
        if ($derniere === null) {
            return 'jamais';
        }
        $attendue = $declencheur->getNextRunDate($derniere);
        if ($attendue !== null && $attendue->modify(self::TOLERANCE) < $maintenant) {
            return 'retard';
        }

        return match ($tache->getLastStatus()) {
            SchedulerTask::STATUT_ECHEC => 'echec',
            SchedulerTask::STATUT_SUCCES => 'succes',
            default => 'inconnu',
        };
    }
}
