<?php

namespace App\Controller;

use App\Entity\Etablissement;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureService;
use App\Organisation\StructureMembres;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Structures d'un établissement : libellé, statut et direction. Réservé au super administrateur. */
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[IsGranted('SUPER_ADMIN')]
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
        $lister = fn (string $class) => array_map(fn ($s) => $this->decrire($s), $this->em->getRepository($class)->findBy(['etablissement' => $etablissement], ['libelle' => 'ASC']));
        return $this->json(['departements' => $lister(StructureDepartement::class), 'services' => $lister(StructureService::class)]);
    }

    #[Route('/api/organisation/structures/{type}', methods: ['POST'], requirements: ['type' => 'services|departements'])]
    #[Route('/api/organisation/structures/{type}/{id}', methods: ['PUT'], requirements: ['type' => 'services|departements', 'id' => '\d+'])]
    public function enregistrer(string $type, Request $request, ?int $id = null): JsonResponse
    {
        if (!in_array($type, ['services', 'departements'], true)) throw new NotFoundHttpException();
        if ($request->isMethod('PUT') && $id === null) throw new NotFoundHttpException();
        $data = $request->toArray();
        if (array_diff(array_keys($data), ['libelle', 'etablissement', 'actif', 'direction'])) throw new BadRequestHttpException('Champs inconnus.');
        $libelle = $data['libelle'] ?? null;
        if (!is_string($libelle) || trim($libelle) === '' || mb_strlen(trim($libelle)) > ($type === 'services' ? 50 : 255)) {
            throw new BadRequestHttpException('Libellé invalide.');
        }
        if (array_key_exists('actif', $data) && !is_bool($data['actif'])) throw new BadRequestHttpException('Statut invalide.');
        $direction = $data['direction'] ?? null;
        if ($direction !== null && (!is_array($direction) || !array_is_list($direction) || array_filter($direction, static fn ($v) => !is_int($v) || $v < 1) !== [])) {
            throw new BadRequestHttpException('Direction invalide.');
        }
        $etablissementId = $data['etablissement'] ?? null;
        if (!is_int($etablissementId) || $etablissementId < 1) throw new BadRequestHttpException('Établissement invalide.');
        $etablissement = $this->em->find(Etablissement::class, $etablissementId) ?? throw new NotFoundHttpException('Établissement introuvable.');
        $class = $type === 'services' ? StructureService::class : StructureDepartement::class;
        $structure = $id === null ? new $class() : $this->em->find($class, $id);
        if (!$structure) throw new NotFoundHttpException('Structure introuvable.');
        if ($id !== null && $structure->getEtablissement()?->getId() !== $etablissementId) {
            throw new BadRequestHttpException('La structure appartient à un autre établissement.');
        }
        $libelle = trim($libelle);
        $existing = $this->em->getRepository($class)->findOneBy(['etablissement' => $etablissement, 'libelle' => $libelle]);
        if ($existing !== null && ($id === null || $existing->getId() !== $id)) throw new BadRequestHttpException('Ce libellé existe déjà dans cet établissement.');
        $structure->setEtablissement($etablissement)->setLibelle($libelle);
        if (array_key_exists('actif', $data)) $structure->setActif($data['actif']);
        elseif ($id === null && $structure instanceof StructureDepartement) $structure->setActif(true);
        $this->em->persist($structure);
        if ($direction !== null) {
            if ($this->membres === null) throw new \LogicException('Service StructureMembres indisponible.');
            $this->membres->definirDirection($structure, $direction);
        }
        $this->em->flush();
        return new JsonResponse($this->decrire($structure) + ['etablissement' => $etablissementId], $id === null ? 201 : 200);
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
