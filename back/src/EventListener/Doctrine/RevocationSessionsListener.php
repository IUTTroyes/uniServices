<?php

declare(strict_types=1);

namespace App\EventListener\Doctrine;

use App\Entity\RefreshToken;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;

/**
 * Un changement de mot de passe, d'où qu'il vienne, ferme les sessions ouvertes de la personne dans la même transaction.
 * Un jeton d'accès déjà émis reste valable jusqu'à son expiration (15 minutes), sans pouvoir être renouvelé.
 */
#[AsEntityListener(event: Events::preUpdate, entity: Personnel::class)]
#[AsEntityListener(event: Events::preUpdate, entity: Etudiant::class)]
final class RevocationSessionsListener
{
    public function __invoke(Personnel|Etudiant $utilisateur, PreUpdateEventArgs $event): void
    {
        if (!$event->hasChangedField('password')) {
            return;
        }
        // Les jetons sont enregistrés sous l'identifiant de connexion : l'ancien, si les deux changent ensemble.
        $identifiants = [$utilisateur->getUserIdentifier()];
        if ($event->hasChangedField('username')) {
            $identifiants[] = $event->getOldValue('username');
        }
        $event->getObjectManager()
            ->createQuery('DELETE FROM '.RefreshToken::class.' jeton WHERE jeton.username IN (:identifiants)')
            ->setParameter('identifiants', $identifiants)
            ->execute();
    }
}
