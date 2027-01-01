<?php

namespace App\Controller;

use App\Entity\Structure\StructureDepartement;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Organisation\ContexteEtablissement;
use App\Recherche\RechercheGlobale;
use App\Security\UserEffectivePermissionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Point unique de la recherche globale : GET /api/recherche?q=&type=&portee=. Les périmètres sont ceux des
 * fournisseurs ; par défaut les résultats sont limités au département actif, « portee=tous » lève cette limite.
 */
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Les personnes se cherchent toutes années confondues.')]
final class RechercheController extends AbstractController
{
    #[Route('/api/recherche', name: 'api_recherche', methods: ['GET'])]
    public function __invoke(Request $request, RechercheGlobale $recherche, UserEffectivePermissionService $permissions, ContexteEtablissement $contexte): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof Personnel && !$user instanceof Etudiant) {
            throw $this->createAccessDeniedException();
        }
        $type = $request->query->getString('type');

        // Le département actif est validé par le service des droits (en-tête X-Departement ou affectation par défaut).
        $actif = $user instanceof Personnel ? $permissions->getActiveDepartment($user) : $this->departementDeScolarite($user, $contexte);
        $departement = $request->query->getString('portee') === 'tous' ? null : $actif;

        return $this->json([
            'groupes' => $recherche->rechercher($user, $request->query->getString('q'), $type === '' ? null : $type, $departement),
            // Permet à la palette d'indiquer la limite appliquée et de proposer de l'élargir ou d'y revenir.
            'departement' => $actif === null ? null : ['libelle' => $actif->getLibelle(), 'limite' => $departement !== null],
        ]);
    }

    private function departementDeScolarite(Etudiant $etudiant, ContexteEtablissement $contexte): ?StructureDepartement
    {
        foreach ($etudiant->getScolarites() as $scolarite) {
            if ($scolarite->isActif() && $scolarite->getDepartement()?->getEtablissement() === $contexte->courant()) {
                return $scolarite->getDepartement();
            }
        }

        return null;
    }
}
