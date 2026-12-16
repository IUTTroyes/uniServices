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
        $structures = $this->membres->structuresGerees($user, $this->permissions->etablissementsAdministres($user));
        return $this->json(array_map(static fn ($s) => [
            'id' => $s->getId(),
            'type' => StructureMembres::type($s),
            'libelle' => $s->getLibelle(),
            'etablissement' => ['id' => $s->getEtablissement()?->getId(), 'libelle' => $s->getEtablissement()?->getLibelle()],
        ], $structures));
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
            'adminEtablissement' => $this->administre($structure),
            // Administrateur de l'intranet : seuls rôles qu'il attribue ou retire (null pour les autres gestionnaires).
            'rolesIntranet' => $this->intranetSeul($structure) ? $this->membres->rolesIntranet() : null,
            'rolesSuperAdminSeul' => UserEffectivePermissionService::ROLES_SUPER_ADMIN_SEUL,
            'membres' => $this->membres->membres($structure),
            // Diplômes du département, proposés au responsable de parcours.
            'diplomes' => $structure instanceof \App\Entity\Structure\StructureDepartement
                ? array_values(array_map(static fn ($d) => ['id' => $d->getId(), 'libelle' => $d->getLibelle()], $structure->getStructureDiplomes()->toArray()))
                : [],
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
        $diplomes = $data['responsableParcoursDiplomes'] ?? [];
        if (!is_array($permissions) || !is_array($packages) || !is_array($diplomes)) throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException('Listes attendues.');
        $this->membres->enregistrerMembre($structure, $membre, $permissions, $packages, $this->estSuperAdmin(), $this->administre($structure), $diplomes, $this->intranetSeul($structure));
        $this->em->flush();
        return $this->json($this->membres->membres($structure));
    }

    #[Route('/api/organisation/structures/{type}/{id}/membres/{personnel}', methods: ['DELETE'], requirements: ['type' => self::TYPE, 'id' => '\d+', 'personnel' => '\d+'])]
    public function retirer(string $type, int $id, int $personnel): JsonResponse
    {
        $structure = $this->membres->trouver($type, $id);
        $this->denyAccessUnlessGranted(StructureMembresVoter::GERER_MEMBRES, $structure);
        $membre = $this->em->find(Personnel::class, $personnel) ?? throw new NotFoundHttpException('Personnel introuvable.');
        $this->membres->retirerMembre($structure, $membre, $this->estSuperAdmin(), $this->administre($structure), $this->intranetSeul($structure));
        $this->em->flush();
        return $this->json($this->membres->membres($structure));
    }

    /**
     * Désigne la direction d'une structure (liste complète des personnels) : configuration de l'établissement.
     * L'administrateur de l'établissement ne désigne que des personnels déjà rattachés à cet établissement.
     */
    #[Route('/api/organisation/structures/{type}/{id}/direction', methods: ['PUT'], requirements: ['type' => self::TYPE, 'id' => '\d+'])]
    public function direction(string $type, int $id, Request $request): JsonResponse
    {
        $structure = $this->membres->trouver($type, $id);
        $this->denyAccessUnlessGranted(\App\Security\EtablissementVoter::CONFIGURER, $structure->getEtablissement());
        $direction = $request->toArray()['direction'] ?? null;
        if (!is_array($direction) || !array_is_list($direction) || array_filter($direction, static fn ($v) => !is_int($v) || $v < 1) !== []) {
            throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException('Direction invalide.');
        }
        if (!$this->estSuperAdmin()) {
            foreach ($direction as $personnelId) {
                $p = $this->em->find(Personnel::class, $personnelId) ?? throw new NotFoundHttpException('Personnel introuvable.');
                if (!$p->appartientAEtablissement($structure->getEtablissement())) {
                    throw new \Symfony\Component\HttpKernel\Exception\BadRequestHttpException('Ce personnel n’est pas rattaché à l’établissement.');
                }
            }
        }
        $this->membres->definirDirection($structure, $direction);
        $this->em->flush();
        return $this->json(array_map(
            static fn (Personnel $p) => ['id' => $p->getId(), 'libelle' => trim($p->getNom().' '.$p->getPrenom())],
            $this->membres->direction($structure),
        ));
    }

    /**
     * Gestionnaire de la structure (hors super administrateur) : ROLE_ETAB_ADMIN de son établissement, ou pour un
     * département, chef, administrateur, directeur des études ou assistant de ce département (StructureMembres::gereDepartement()).
     * Il attribue tous les rôles du niveau, sauf ceux du super administrateur.
     */
    private function administre(\App\Entity\Structure\StructureDepartement|\App\Entity\Structure\StructureService $structure): bool
    {
        $user = $this->getUser();
        return $user instanceof Personnel && ($this->permissions->estAdminEtablissement($user, $structure->getEtablissement())
            || ($structure instanceof \App\Entity\Structure\StructureDepartement && $this->membres->gereDepartement($user, $structure)));
    }

    /** Administrateur de l'intranet du département, sans être gestionnaire (StructureMembres::gereIntranetDepartement()). */
    private function intranetSeul(\App\Entity\Structure\StructureDepartement|\App\Entity\Structure\StructureService $structure): bool
    {
        $user = $this->getUser();
        return $user instanceof Personnel && !$this->estSuperAdmin() && !$this->administre($structure)
            && $structure instanceof \App\Entity\Structure\StructureDepartement && $this->membres->gereIntranetDepartement($user, $structure);
    }

    private function estSuperAdmin(): bool
    {
        $user = $this->getUser();
        return $user instanceof Personnel && $this->permissions->isSuperAdmin($user);
    }
}
