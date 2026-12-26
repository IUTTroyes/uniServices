<?php

declare(strict_types=1);

namespace App\EventListener\Doctrine;

use App\Entity\Users\Personnel;
use App\Repository\PersonnelJetonMcpRepository;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;

/** Un changement de mot de passe, d'où qu'il vienne, révoque les jetons MCP de la personne dans la même transaction. */
#[AsEntityListener(event: Events::preUpdate, entity: Personnel::class)]
final readonly class RevocationJetonsMcpListener
{
    public function __construct(private PersonnelJetonMcpRepository $jetons)
    {
    }

    public function __invoke(Personnel $personnel, PreUpdateEventArgs $event): void
    {
        if ($event->hasChangedField('password')) {
            $this->jetons->revoquerTous($personnel);
        }
    }
}
