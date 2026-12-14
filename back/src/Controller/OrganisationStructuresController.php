<?php

namespace App\Controller;

use App\Entity\Etablissement;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureService;
use App\Organisation\StructureMembres;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Structures d'un établissement avec leur direction et leur nombre de membres. Réservé au super administrateur.
 * Création, modification et suppression : opérations API Platform de StructureDepartement et StructureService ;
 * direction : PUT /api/organisation/structures/{type}/{id}/direction (StructureMembresController).
 */
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Administration des structures.')]
final class OrganisationStructuresController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ?StructureMembres $membres = null,
    ) {}

    #[Route('/api/organisation/etablissements/{id}/structures', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function lister(int $id): JsonResponse
    {
        $etablissement = $this->em->find(Etablissement::class, $id) ?? throw new NotFoundHttpException('Établissement introuvable.');
        // Super administrateur ou administrateur de cet établissement (ROLE_ETAB_ADMIN).
        $this->denyAccessUnlessGranted(\App\Security\EtablissementVoter::CONFIGURER, $etablissement);
        $lister = fn (string $class) => array_map(fn ($s) => $this->decrire($s), $this->em->getRepository($class)->findBy(['etablissement' => $etablissement], ['libelle' => 'ASC']));
        return $this->json(['departements' => $lister(StructureDepartement::class), 'services' => $lister(StructureService::class)]);
    }

    private function decrire(StructureDepartement|StructureService $s): array
    {
        return [
            'id' => $s->getId(),
            'type' => StructureMembres::type($s),
            'libelle' => $s->getLibelle(),
            'actif' => (bool) $s->isActif(),
            'direction' => $this->membres === null ? [] : array_map(
                static fn ($p) => ['id' => $p->getId(), 'libelle' => trim($p->getNom().' '.$p->getPrenom())],
                $this->membres->direction($s),
            ),
            'membres' => $this->membres === null ? 0 : count($this->membres->affectations($s)),
        ];
    }
}
