<?php

namespace HelpdeskBundle\Doctrine;

use App\Doctrine\AssociationsModuleListener;
use App\Entity\Structure\StructureService;
use App\Entity\Users\Personnel;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Events;
use HelpdeskBundle\Entity\HelpdeskCategorie;
use HelpdeskBundle\Entity\HelpdeskTicket;

/** Côtés inverses des relations entre les entités du noyau et celles du Helpdesk. */
#[AsDoctrineListener(event: Events::loadClassMetadata)]
final class AssociationsNoyauListener extends AssociationsModuleListener
{
    protected function associations(): array
    {
        return [
            Personnel::class => [
                ['type' => 'oneToMany', 'fieldName' => 'helpdeskTickets', 'targetEntity' => HelpdeskTicket::class, 'mappedBy' => 'auteur', 'orphanRemoval' => true],
            ],
            StructureService::class => [
                ['type' => 'oneToMany', 'fieldName' => 'helpdeskCategories', 'targetEntity' => HelpdeskCategorie::class, 'mappedBy' => 'service', 'orphanRemoval' => true],
            ],
        ];
    }
}
