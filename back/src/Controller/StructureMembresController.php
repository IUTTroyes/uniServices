<?php

namespace App\Controller;

use App\Entity\Users\Personnel;
use App\Organisation\StructureMembres;
use App\Security\StructureMembresVoter;
use App\Security\UserEffectivePermissionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Membres d'un département ou d'un service, gérés par sa direction ou par le super administrateur.
 * Chaque action vérifie STRUCTURE_GERER_MEMBRES sur la structure ; StructureMembres applique les rôles réservés.
 */
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Membres des structures.')]
final class StructureMembresController extends AbstractController
{
    private const TYPE = 'services|departements';

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StructureMembres $membres,
        private readonly UserEffectivePermissionService $permissions,
        private readonly \App\Organisation\ModuleCatalog $modules,
    ) {}

    #[Route('/api/organisation/mes-structures', methods: ['GET'])]
    public function mesStructures(): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof Personnel) return $this->json([]);
        return $this->json(array_map(static fn ($s) => [
            'id' => $s->getId(),
            'type' => StructureMembres::type($s),
            'libelle' => $s->getLibelle(),
            'etablissement' => ['id' => $s->getEtablissement()?->getId(), 'libelle' => $s->getEtablissement()?->getLibelle()],
        ], $this->membres->structuresDirigees($user)));
    }

    #[Route('/api/organisation/structures/{type}/{id}/membres', methods: ['GET'], requirements: ['type' => self::TYPE, 'id' => '\d+'])]
    public function lister(string $type, int $id): JsonResponse
    {
        $structure = $this->membres->trouver($type, $id);
        $this->denyAccessUnlessGranted(StructureMembresVoter::GERER_MEMBRES, $structure);
        return $this->json([
            'structure' => ['id' => $structure->getId(), 'type' => $type, 'libelle' => $structure->getLibelle(), 'etablissement' => $structure->getEtablissement()?->getLibelle()],
            'rolesReserves' => StructureMembres::ROLES_RESERVES,
            'modules' => $this->modules->modules(),
            'superAdmin' => $this->estSuperAdmin(),
            'membres' => $this->membres->membres($structure),
        ]);
    }

    #[Route('/api/organisation/structures/{type}/{id}/candidats', methods: ['GET'], requirements: ['type' => self::TYPE, 'id' => '\d+'])]
    public function candidats(string $type, int $id, Request $request): JsonResponse
    {
        $structure = $this->membres->trouver($type, $id);
        $this->denyAccessUnlessGranted(StructureMembresVoter::GERER_MEMBRES, $structure);
        return $this->json($this->membres->candidats($structure, (string) $request->query->get('recherche', '')));
    }

    #[Route('/api/organisation/structures/{type}/{id}/membres/{personnel}', methods: ['PUT'], requirements: ['type' => self::TYPE, 'id' => '\d+', 'personnel' => '\d+'])]
    public function enregistrer(string $type, int $id, int $personnel, Request $request): JsonResponse
    {
        $structure = $this->membres->trouver($type, $id);
        $this->denyAccessUnlessGranted(StructureMembresVoter::GERER_MEMBRES, $structure);
        $membre = $this->em->find(Personnel::class, $personnel) ?? throw new NotFoundHttpException('Personnel introuvable.');
        $data = $request->toArray();
        $permissions = $data['permissions'] ?? [];
        $packages = $data['packages'] ?? [];
        if (!is_array($permissions) || !is_array($packages)) throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException('Listes attendues.');
        $this->membres->enregistrerMembre($structure, $membre, $permissions, $packages, $this->estSuperAdmin());
        $this->em->flush();
        return $this->json($this->membres->membres($structure));
    }

    #[Route('/api/organisation/structures/{type}/{id}/membres/{personnel}', methods: ['DELETE'], requirements: ['type' => self::TYPE, 'id' => '\d+', 'personnel' => '\d+'])]
    public function retirer(string $type, int $id, int $personnel): JsonResponse
    {
        $structure = $this->membres->trouver($type, $id);
        $this->denyAccessUnlessGranted(StructureMembresVoter::GERER_MEMBRES, $structure);
        $membre = $this->em->find(Personnel::class, $personnel) ?? throw new NotFoundHttpException('Personnel introuvable.');
        $this->membres->retirerMembre($structure, $membre, $this->estSuperAdmin());
        $this->em->flush();
        return $this->json($this->membres->membres($structure));
    }

    /** Désigne la direction d'une structure (liste complète des personnels) : configuration de l'établissement. */
    #[Route('/api/organisation/structures/{type}/{id}/direction', methods: ['PUT'], requirements: ['type' => self::TYPE, 'id' => '\d+'])]
    #[IsGranted('SUPER_ADMIN')]
    public function direction(string $type, int $id, Request $request): JsonResponse
    {
        $structure = $this->membres->trouver($type, $id);
        $direction = $request->toArray()['direction'] ?? null;
        if (!is_array($direction) || !array_is_list($direction) || array_filter($direction, static fn ($v) => !is_int($v) || $v < 1) !== []) {
            throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException('Direction invalide.');
        }
        $this->membres->definirDirection($structure, $direction);
        $this->em->flush();
        return $this->json(array_map(
            static fn (Personnel $p) => ['id' => $p->getId(), 'libelle' => trim($p->getNom().' '.$p->getPrenom())],
            $this->membres->direction($structure),
        ));
    }

    private function estSuperAdmin(): bool
    {
        $user = $this->getUser();
        return $user instanceof Personnel && $this->permissions->isSuperAdmin($user);
    }
}
