<?php

namespace App\EventListener;

use App\Entity\Etablissement;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureService;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PrePersistEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;

/** Compatibilité des créations historiques sur les installations mono-établissement. */
#[AsDoctrineListener(event: Events::prePersist)]
#[AsDoctrineListener(event: Events::preUpdate)]
final class StructureEtablissementListener
{
    public function __construct(private \App\Organisation\ContexteEtablissement $contexte, private \Symfony\Component\HttpFoundation\RequestStack $requests) {}

    public function preUpdate(PreUpdateEventArgs $event): void
    {
        $structure = $event->getObject();
        if (($structure instanceof StructureDepartement || $structure instanceof StructureService)
            && $event->hasChangedField('etablissement')) {
            throw new \Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException(
                'Le transfert d’une structure existante exige une reprise explicite de ses données et habilitations.',
            );
        }
    }

    public function prePersist(PrePersistEventArgs $event): void
    {
        $structure = $event->getObject();
        if (!$structure instanceof StructureDepartement && !$structure instanceof StructureService) {
            return;
        }
        if ($structure->getEtablissement() !== null) {
            return;
        }
        if ($this->requests->getCurrentRequest() !== null && ($selected = $this->contexte->courant()) !== null) {
            // Un worker ou un test peut avoir vidé l'EntityManager depuis l'authentification.
            $managed = $selected->getId() === null ? null : $event->getObjectManager()->find(Etablissement::class, $selected->getId());
            if ($managed === null) {
                throw new \DomainException('L’établissement sélectionné n’existe plus.');
            }
            $structure->setEtablissement($managed);
            return;
        }
        $etablissements = $event->getObjectManager()->getRepository(Etablissement::class)->findBy([], ['id' => 'ASC'], 2);
        if (count($etablissements) !== 1) {
            throw new \DomainException('Un établissement explicite est requis pour créer cette structure.');
        }
        $structure->setEtablissement($etablissements[0]);
    }
}
