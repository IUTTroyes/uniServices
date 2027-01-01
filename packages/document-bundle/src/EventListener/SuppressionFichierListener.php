<?php

namespace DocumentBundle\EventListener;

use App\Service\Fichier\StockageFichiers;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsEntityListener;
use Doctrine\ORM\Events;
use DocumentBundle\Entity\Document;

#[AsEntityListener(event: Events::postRemove, method: 'postRemove', entity: Document::class)]
final readonly class SuppressionFichierListener
{
    public function __construct(private StockageFichiers $fichiers)
    {
    }

    public function postRemove(Document $document): void
    {
        if (str_starts_with((string) $document->getFilename(), 'documents/')) {
            $this->fichiers->supprimer($document->getFilename());
        }
    }
}
