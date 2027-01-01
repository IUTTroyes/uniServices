<?php

namespace StageBundle\Controller;

use StageBundle\Service\ResponsablesSansRole;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Signale au super administrateur les responsables (et co-responsables) de période qui n'ont pas le droit de la gérer :
 * ils reçoivent les notifications, mais la désignation seule ne donne aucun accès (docs/VOTERS.md).
 */
#[\App\AnneeUniversitaire\ContexteAnnuel('transversal', 'Contrôle de cohérence sur toutes les périodes en cours ou à venir.')]
class StageResponsablesController extends AbstractController
{
    public function __construct(private readonly ResponsablesSansRole $responsables)
    {
    }

    #[Route('/api/stage/responsables-sans-role', name: 'api_stage_responsables_sans_role', methods: ['GET'])]
    public function sansRole(): JsonResponse
    {
        $this->denyAccessUnlessGranted('SUPER_ADMIN');

        return $this->json($this->responsables->sansRole());
    }
}
