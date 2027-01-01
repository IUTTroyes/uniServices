<?php

namespace App\Controller;

use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Recherche\PorteeRecherche;
use App\Recherche\RechercheGlobale;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Point unique de la recherche globale : GET /api/recherche?q=&type=&portee=. Les périmètres sont ceux des
 * fournisseurs ; les résultats sont limités au département actif, « portee=tous » les élargit dans la mesure
 * autorisée par PorteeRecherche.
 */
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Les personnes se cherchent toutes années confondues.')]
final class RechercheController extends AbstractController
{
    #[Route('/api/recherche', name: 'api_recherche', methods: ['GET'])]
    public function __invoke(Request $request, RechercheGlobale $recherche, PorteeRecherche $portees): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof Personnel && !$user instanceof Etudiant) {
            throw $this->createAccessDeniedException();
        }
        $type = $request->query->getString('type');
        $portee = $portees->determiner($user, $request->query->getString('portee') === 'tous');

        return $this->json([
            'groupes' => $recherche->rechercher($user, $request->query->getString('q'), $type === '' ? null : $type, $portee['departements']),
            // Permet à la palette d'indiquer la limite appliquée et de proposer de l'élargir ou d'y revenir.
            'departement' => $portee['departement'],
        ]);
    }
}
