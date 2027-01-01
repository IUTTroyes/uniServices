<?php

namespace IntranetBundle\Controller;

use App\AnneeUniversitaire\AnneeUniversitaireContext;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use IntranetBundle\Service\TrombinoscopeService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[\App\AnneeUniversitaire\ContexteAnnuel('annuel', 'Inscriptions de l’année demandée.')]
final class TrombinoscopeController extends AbstractController
{
    #[Route('/api/intranet/trombinoscope/{departementId}', name: 'api_intranet_trombinoscope', requirements: ['departementId' => '\d+'], methods: ['GET'])]
    public function __invoke(int $departementId, TrombinoscopeService $trombinoscope, AnneeUniversitaireContext $annee): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof Personnel && !$user instanceof Etudiant) {
            throw $this->createAccessDeniedException();
        }

        return $this->json($trombinoscope->consulter($user, $departementId, $annee->requireId()));
    }
}
