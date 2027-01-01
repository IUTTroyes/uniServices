<?php

namespace DocumentBundle\Controller;

use App\Entity\Structure\StructureSemestre;
use App\Entity\Users\Personnel;
use App\Enum\StatutEnum;
use App\Organisation\ContexteEtablissement;
use Doctrine\ORM\EntityManagerInterface;
use DocumentBundle\Doctrine\DocumentScope;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Publics proposables au dépôt : semestres de l'année active dans le périmètre du compte, et types de personnel. */
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Semestres de l’année universitaire active.')]
final class DocumentCiblageController extends AbstractController
{
    // Prioritaire sur « /api/documents/{id} ».
    #[Route('/api/documents/ciblage', name: 'api_document_ciblage', methods: ['GET'], priority: 10)]
    public function __invoke(EntityManagerInterface $em, DocumentScope $scope, ContexteEtablissement $contexte): JsonResponse
    {
        $user = $this->getUser();
        $etablissement = $contexte->courant();
        if (!$user instanceof Personnel || $etablissement === null) {
            throw $this->createAccessDeniedException();
        }

        $qb = $em->createQueryBuilder()
            ->select('s.id AS id, s.libelle AS libelle, dep.id AS departement')
            ->from(StructureSemestre::class, 's')
            ->join('s.annee', 'a')->join('a.pn', 'p')->join('p.anneeUniversitaire', 'au')
            ->join('p.diplome', 'di')->join('di.departement', 'dep')
            ->where('au.actif = true AND dep.etablissement = :etablissement')
            ->setParameter('etablissement', $etablissement)
            ->orderBy('s.libelle');
        if (!$scope->gerePartout($user, $etablissement)) {
            $qb->andWhere('dep.id IN (:departements)')->setParameter('departements', $scope->departementsAdministres($user) ?: [0]);
        }

        // Deux statuts peuvent partager un libellé : le code lève l'ambiguïté.
        $libelles = array_count_values(array_map(static fn (StatutEnum $s): string => $s->getLibelle(), StatutEnum::cases()));

        return $this->json([
            'semestres' => $qb->getQuery()->getArrayResult(),
            'typesPersonnel' => array_map(static fn (StatutEnum $s): array => [
                'value' => $s->value,
                'label' => $libelles[$s->getLibelle()] > 1 ? sprintf('%s (%s)', $s->getLibelle(), $s->value) : $s->getLibelle(),
            ], StatutEnum::cases()),
        ]);
    }
}
