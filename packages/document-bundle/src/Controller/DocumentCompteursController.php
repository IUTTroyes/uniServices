<?php

namespace DocumentBundle\Controller;

use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use DocumentBundle\Doctrine\DocumentScope;
use DocumentBundle\Repository\DocumentFavoriRepository;
use DocumentBundle\Repository\DocumentRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Compteurs du menu des documents, limités à ce que le compte peut voir. */
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Compteurs de documents, sans année universitaire.')]
final class DocumentCompteursController extends AbstractController
{
    // Prioritaire sur « /api/documents/{id} ».
    #[Route('/api/documents/compteurs', name: 'api_document_compteurs', methods: ['GET'], priority: 10)]
    public function __invoke(DocumentRepository $documents, DocumentScope $scope): JsonResponse
    {
        $qb = $documents->createQueryBuilder('d');
        $scope->apply($qb, true);
        $lignes = $qb
            ->select('IDENTITY(d.category) AS categorie, COUNT(d.id) AS total')
            ->groupBy('d.category')
            ->getQuery()->getArrayResult();

        $categories = [];
        foreach ($lignes as $ligne) {
            if ($ligne['categorie'] !== null) {
                $categories[(int) $ligne['categorie']] = (int) $ligne['total'];
            }
        }

        $favoris = 0;
        $compte = $this->getUser();
        if ($compte instanceof Personnel || $compte instanceof Etudiant) {
            $qb = $documents->createQueryBuilder('d')->select('COUNT(d.id)');
            $scope->apply($qb, true);
            $favoris = (int) DocumentFavoriRepository::restreindre($qb, $compte)->getQuery()->getSingleScalarResult();
        }

        return $this->json([
            'total' => array_sum(array_map('intval', array_column($lignes, 'total'))),
            'favoris' => $favoris,
            'categories' => (object) $categories,
        ]);
    }
}
