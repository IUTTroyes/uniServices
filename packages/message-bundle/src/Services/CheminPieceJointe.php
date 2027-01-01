<?php

namespace MessageBundle\Services;

use App\Service\Fichier\StockageFichiers;
use MessageBundle\Entity\MessagePieceJointe;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class CheminPieceJointe
{
    public function __construct(
        private StockageFichiers $fichiers,
        #[Autowire('%kernel.project_dir%')]
        private string $dossierProjet,
    ) {
    }

    /** Les pièces jointes antérieures (nom seul, sans dossier) sont restées dans public/uploads/messages. */
    public function __invoke(MessagePieceJointe $pj): string
    {
        $fichier = (string) $pj->getFichier();

        return str_contains($fichier, '/')
            ? $this->fichiers->cheminAbsolu($fichier)
            : $this->dossierProjet.'/public/uploads/messages/'.basename($fichier);
    }
}
