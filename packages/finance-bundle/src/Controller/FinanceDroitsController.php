<?php

namespace FinanceBundle\Controller;

use FinanceBundle\Security\FinanceVoter;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/** Droits sans demande de la personne connectée, pour que l'écran n'ait pas à recopier les règles. */
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Identité, paramétrage partagé ou données sans année universitaire.')]
class FinanceDroitsController extends AbstractController
{
    #[Route('/api/finance/droits', name: 'api_finance_droits', methods: ['GET'])]
    public function droits(): JsonResponse
    {
        $this->denyAccessUnlessGranted(FinanceVoter::ACCES);

        return new JsonResponse([
            'gererTauxTva' => $this->isGranted(FinanceVoter::SERVICE_FINANCIER),
            'gererFournisseurs' => $this->isGranted(FinanceVoter::REFERENTIEL_GERER),
        ]);
    }
}
