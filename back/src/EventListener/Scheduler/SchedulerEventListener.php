<?php

namespace App\EventListener\Scheduler;

use App\Entity\Scheduler\SchedulerTask;
use App\Repository\Scheduler\SchedulerTaskRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Messenger\RunCommandMessage;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Scheduler\Event\FailureEvent;
use Symfony\Component\Scheduler\Event\PostRunEvent;
use Symfony\Component\Scheduler\Generator\MessageContext;
use Symfony\Component\Scheduler\Trigger\CronExpressionTrigger;

class SchedulerEventListener
{
    public function __construct(
        private readonly EntityManagerInterface   $em,
        private readonly SchedulerTaskRepository $taskRepository
    ) {}

    #[AsEventListener(event: PostRunEvent::class)]
    public function onPostRun(PostRunEvent $event): void
    {
        $this->enregistrer($event->getMessage(), $event->getMessageContext(), true);
    }

    #[AsEventListener(event: FailureEvent::class)]
    public function onFailure(FailureEvent $event): void
    {
        $this->enregistrer($event->getMessage(), $event->getMessageContext(), false);
    }

    /**
     * Plusieurs tâches peuvent partager une commande (récapitulatifs du matin et de l'après-midi) : la tâche exécutée
     * est celle dont la ligne de commande complète et la récurrence correspondent.
     */
    private function enregistrer(object $message, MessageContext $contexte, bool $succes): void
    {
        if (!$message instanceof RunCommandMessage) {
            return;
        }

        $recurrence = (string) $contexte->trigger;
        foreach ($this->taskRepository->findBy(['active' => true]) as $task) {
            /** @var SchedulerTask $task */
            if ($task->getLigneCommande() !== $message->input || !$this->memeRecurrence($task, $recurrence)) {
                continue;
            }
            $task->enregistrerExecution($contexte->triggeredAt, $contexte->nextTriggerAt, $succes);
        }
        $this->em->flush();
    }

    private function memeRecurrence(SchedulerTask $task, string $recurrence): bool
    {
        try {
            return (string) CronExpressionTrigger::fromSpec($task->getCronExpression()) === $recurrence;
        } catch (\InvalidArgumentException) {
            return false;
        }
    }
}
