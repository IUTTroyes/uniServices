<?php

namespace App\Organisation;

use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Personnel\PersonnelService;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Structure\StructureService;
use App\Entity\Users\Personnel;
use App\Security\PermissionRegistry;
use App\Security\UserEffectivePermissionService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Direction et membres d'un département ou d'un service.
 *
 * La direction est un rôle porté par l'affectation à la structure : ROLE_CHEF_DEPARTEMENT pour un département,
 * ROLE_RESP_SERVICE pour un service. Seul le super administrateur la désigne. La direction gère ensuite les autres
 * membres de sa structure, sans pouvoir attribuer un rôle de direction ni un rôle transversal.
 */
final class StructureMembres
{
    public const ROLE_DIRECTION_DEPARTEMENT = 'ROLE_CHEF_DEPARTEMENT';
    public const ROLE_DIRECTION_SERVICE = 'ROLE_RESP_SERVICE';
    /** Rôles reconnus comme direction d'un département (ROLE_CHEF_DEPT est l'ancien nom). */
    public const ROLES_DIRECTION_DEPARTEMENT = ['ROLE_CHEF_DEPARTEMENT', 'ROLE_CHEF_DEPT'];

    /** Rôles qu'une direction de structure ne peut ni attribuer ni retirer. */
    public const ROLES_RESERVES = [
        'SUPER_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_ADMIN', 'ROLE_DIRECTION', 'ROLE_RESP_PARCOURS',
        'ROLE_CHEF_DEPARTEMENT', 'ROLE_CHEF_DEPT', 'ROLE_RESP_SERVICE',
        ...UserEffectivePermissionService::IUT_DIRECTION_ROLES,
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PermissionRegistry $registry,
        private readonly ModuleCatalog $modules,
    ) {}

    public static function type(StructureDepartement|StructureService $structure): string
    {
        return $structure instanceof StructureService ? 'services' : 'departements';
    }

    /** @return list<string> */
    public static function rolesDirection(StructureDepartement|StructureService $structure): array
    {
        return $structure instanceof StructureService ? [self::ROLE_DIRECTION_SERVICE] : self::ROLES_DIRECTION_DEPARTEMENT;
    }

    public function trouver(string $type, int $id): StructureDepartement|StructureService
    {
        $class = match ($type) {
            'services' => StructureService::class,
            'departements' => StructureDepartement::class,
            default => throw new NotFoundHttpException(),
        };
        return $this->em->find($class, $id) ?? throw new NotFoundHttpException('Structure introuvable.');
    }

    /** Affectations d'une structure : StructureDepartementPersonnel ou PersonnelService. */
    public function affectations(StructureDepartement|StructureService $structure): array
    {
        if ($structure->getId() === null) return [];
        return $structure instanceof StructureService
            ? $this->em->getRepository(PersonnelService::class)->findBy(['service' => $structure])
            : $this->em->getRepository(StructureDepartementPersonnel::class)->findBy(['departement' => $structure]);
    }

    private static function personnelDe(StructureDepartementPersonnel|PersonnelService $affectation): ?Personnel
    {
        return $affectation instanceof PersonnelService ? $affectation->getRattachement()?->getPersonnel() : $affectation->getPersonnel();
    }

    private static function estAffectationDeDirection(StructureDepartementPersonnel|PersonnelService $affectation, StructureDepartement|StructureService $structure): bool
    {
        return array_intersect(self::rolesDirection($structure), $affectation->getPermissions()) !== [];
    }

    /** @return list<Personnel> */
    public function direction(StructureDepartement|StructureService $structure): array
    {
        $direction = [];
        foreach ($this->affectations($structure) as $affectation) {
            $personnel = self::personnelDe($affectation);
            if ($personnel !== null && self::estAffectationDeDirection($affectation, $structure)) $direction[] = $personnel;
        }
        return $direction;
    }

    /**
     * La direction se lit sur l'affectation directe à la structure : un rôle hérité (ROLE_ADMIN) ou porté au niveau
     * de l'établissement ne fait pas d'un personnel la direction d'une structure.
     */
    public function estDirection(Personnel $personnel, StructureDepartement|StructureService $structure): bool
    {
        $etablissement = $structure->getEtablissement();
        if ($etablissement === null || !$etablissement->isActif()) return false;
        if ($structure instanceof StructureService && !$structure->isActif()) return false;
        if ($structure instanceof StructureDepartement && !$structure->isActif()) return false;
        foreach ($this->affectations($structure) as $affectation) {
            $membre = self::personnelDe($affectation);
            if (($membre === $personnel || ($personnel->getId() !== null && $membre?->getId() === $personnel->getId()))
                && self::estAffectationDeDirection($affectation, $structure)) {
                return true;
            }
        }
        return false;
    }

    /** @return list<StructureDepartement|StructureService> */
    public function structuresDirigees(Personnel $personnel): array
    {
        $structures = [];
        foreach ($personnel->getDepartementsPersonnel() as $affectation) {
            $departement = $affectation->getDepartement();
            if ($departement !== null && $this->estDirection($personnel, $departement)) $structures[] = $departement;
        }
        foreach ($personnel->getEtablissementsPersonnel() as $rattachement) {
            foreach ($rattachement->getServices() as $affectation) {
                $service = $affectation->getService();
                if ($service !== null && $this->estDirection($personnel, $service)) $structures[] = $service;
            }
        }
        return $structures;
    }

    /**
     * Désigne la direction (super administrateur uniquement, contrôlé par l'appelant).
     * Les personnels retirés de la direction conservent leur affectation et leurs autres rôles.
     *
     * @param list<int> $personnelIds
     */
    public function definirDirection(StructureDepartement|StructureService $structure, array $personnelIds): void
    {
        $etablissement = $structure->getEtablissement() ?? throw new BadRequestHttpException('Structure sans établissement.');
        $personnelIds = array_values(array_unique($personnelIds));
        $roles = self::rolesDirection($structure);
        foreach ($this->affectations($structure) as $affectation) {
            $personnel = self::personnelDe($affectation);
            if ($personnel !== null && !in_array($personnel->getId(), $personnelIds, true) && self::estAffectationDeDirection($affectation, $structure)) {
                $affectation->setPermissions(array_values(array_diff($affectation->getPermissions(), $roles)));
            }
        }
        foreach ($personnelIds as $id) {
            $personnel = $this->em->find(Personnel::class, $id) ?? throw new NotFoundHttpException('Personnel introuvable.');
            $affectation = $this->affecter($structure, $personnel, $etablissement, true);
            $permissions = $affectation->getPermissions();
            if (array_intersect($roles, $permissions) === []) $permissions[] = $roles[0];
            $affectation->setPermissions(array_values($permissions));
            // Le rôle de chef de département appartient au module intranet : sans lui, il ne serait pas résolu.
            if ($structure instanceof StructureDepartement && !in_array('intranet', $affectation->getPackages(), true)) {
                $affectation->setPackages([...$affectation->getPackages(), 'intranet']);
            }
        }
    }

    /** @return list<array{personnel: int, libelle: string, email: ?string, direction: bool, permissions: list<string>, packages: list<string>}> */
    public function membres(StructureDepartement|StructureService $structure): array
    {
        $rows = [];
        foreach ($this->affectations($structure) as $affectation) {
            $personnel = self::personnelDe($affectation);
            if ($personnel === null) continue;
            $rows[] = [
                'personnel' => $personnel->getId(),
                'libelle' => trim($personnel->getNom().' '.$personnel->getPrenom()),
                'email' => $personnel->getMailUniv(),
                'direction' => self::estAffectationDeDirection($affectation, $structure),
                'permissions' => array_values($affectation->getPermissions()),
                'packages' => array_values($affectation->getPackages()),
            ];
        }
        usort($rows, static fn ($a, $b) => [!$a['direction'], $a['libelle']] <=> [!$b['direction'], $b['libelle']]);
        return $rows;
    }

    /**
     * Ajoute ou modifie un membre. Hors super administrateur : le personnel doit déjà être rattaché à
     * l'établissement, et ni les rôles réservés ni les membres de la direction ne peuvent être modifiés.
     *
     * @param list<string> $permissions
     * @param list<string> $packages
     */
    public function enregistrerMembre(StructureDepartement|StructureService $structure, Personnel $personnel, array $permissions, array $packages, bool $superAdmin): void
    {
        $etablissement = $structure->getEtablissement() ?? throw new BadRequestHttpException('Structure sans établissement.');
        $this->validerListes($permissions, $packages);
        // Les rôles calculés (catégorie, prévisionnel) ne s'attribuent pas.
        $permissions = array_values(array_diff($permissions, $this->registry->getRolesCalcules()));
        if (!$superAdmin) {
            if (!$personnel->appartientAEtablissement($etablissement)) throw new BadRequestHttpException('Ce personnel n’est pas rattaché à l’établissement.');
            if (array_intersect($permissions, self::ROLES_RESERVES) !== []) throw new AccessDeniedHttpException('Ce rôle est attribué par le super administrateur.');
        } elseif (array_intersect($permissions, ['SUPER_ADMIN', 'ROLE_SUPER_ADMIN', 'ROLE_RESP_PARCOURS']) !== []) {
            throw new BadRequestHttpException('Cette habilitation exige un autre périmètre.');
        }
        $existante = $this->affectationDe($structure, $personnel);
        if (!$superAdmin && $existante !== null) {
            if (self::estAffectationDeDirection($existante, $structure) || array_intersect($existante->getPermissions(), self::ROLES_RESERVES) !== []) {
                throw new AccessDeniedHttpException('Ce membre est géré par le super administrateur.');
            }
        }
        $affectation = $existante ?? $this->affecter($structure, $personnel, $etablissement, $superAdmin);
        // Le super administrateur conserve la direction par cet écran : elle se modifie dans la fiche de l'établissement.
        if ($superAdmin && self::estAffectationDeDirection($affectation, $structure)) {
            $permissions = array_values(array_unique([...$permissions, ...array_intersect($affectation->getPermissions(), self::rolesDirection($structure))]));
        } elseif ($superAdmin) {
            $permissions = array_values(array_diff($permissions, self::rolesDirection($structure)));
        }
        $affectation->setPermissions(array_values(array_unique($permissions)))->setPackages(array_values(array_unique($packages)));
    }

    public function retirerMembre(StructureDepartement|StructureService $structure, Personnel $personnel, bool $superAdmin): void
    {
        $affectation = $this->affectationDe($structure, $personnel) ?? throw new NotFoundHttpException('Ce personnel n’est pas membre de la structure.');
        if (!$superAdmin && (self::estAffectationDeDirection($affectation, $structure) || array_intersect($affectation->getPermissions(), self::ROLES_RESERVES) !== [])) {
            throw new AccessDeniedHttpException('Ce membre est géré par le super administrateur.');
        }
        if ($affectation instanceof PersonnelService) {
            $structure->removePersonnel($personnel);
            $affectation->getRattachement()?->getServices()->removeElement($affectation);
        } else {
            $personnel->removeDepartementPersonnel($affectation);
        }
        $this->em->remove($affectation);
    }

    /** @return list<array{id: int, libelle: string}> */
    public function candidats(StructureDepartement|StructureService $structure, string $recherche): array
    {
        $etablissement = $structure->getEtablissement() ?? throw new BadRequestHttpException('Structure sans établissement.');
        $recherche = mb_substr(trim($recherche), 0, 100);
        $personnels = $this->em->getRepository(Personnel::class)->createQueryBuilder('p')
            ->innerJoin(PersonnelEtablissement::class, 'pe', 'WITH', 'pe.personnel = p AND pe.etablissement = :etablissement')
            ->where('p.nom LIKE :recherche OR p.prenom LIKE :recherche')
            ->setParameter('etablissement', $etablissement)->setParameter('recherche', '%'.$recherche.'%')
            ->orderBy('p.nom', 'ASC')->setMaxResults(50)->getQuery()->getResult();
        return array_map(static fn (Personnel $p) => ['id' => $p->getId(), 'libelle' => trim($p->getNom().' '.$p->getPrenom())], $personnels);
    }

    private function affectationDe(StructureDepartement|StructureService $structure, Personnel $personnel): StructureDepartementPersonnel|PersonnelService|null
    {
        foreach ($this->affectations($structure) as $affectation) {
            $membre = self::personnelDe($affectation);
            if ($membre === $personnel || ($personnel->getId() !== null && $membre?->getId() === $personnel->getId())) return $affectation;
        }
        return null;
    }

    private function affecter(StructureDepartement|StructureService $structure, Personnel $personnel, Etablissement $etablissement, bool $rattacher): StructureDepartementPersonnel|PersonnelService
    {
        if ($existante = $this->affectationDe($structure, $personnel)) return $existante;
        $rattachement = null;
        foreach ($personnel->getEtablissementsPersonnel() as $candidat) {
            if ($candidat->getEtablissement() === $etablissement || ($etablissement->getId() !== null && $candidat->getEtablissement()?->getId() === $etablissement->getId())) $rattachement = $candidat;
        }
        if ($rattachement === null) {
            if (!$rattacher) throw new BadRequestHttpException('Ce personnel n’est pas rattaché à l’établissement.');
            $rattachement = (new PersonnelEtablissement())->setEtablissement($etablissement);
            $personnel->addEtablissementPersonnel($rattachement);
            $this->em->persist($rattachement);
        }
        if ($structure instanceof StructureService) {
            $affectation = (new PersonnelService())->setService($structure);
            $rattachement->addService($affectation);
            $structure->addPersonnel($personnel);
        } else {
            $affectation = (new StructureDepartementPersonnel())->setDepartement($structure)->setDefaut($personnel->getDepartementsPersonnel()->isEmpty());
            $personnel->addDepartementPersonnel($affectation);
        }
        $this->em->persist($affectation);
        return $affectation;
    }

    private function validerListes(array $permissions, array $packages): void
    {
        if (!array_is_list($permissions) || !array_is_list($packages)) throw new BadRequestHttpException('Listes attendues.');
        foreach ($permissions as $role) {
            if (!is_string($role) || ($role !== 'ROLE_SUPER_ADMIN' && $this->registry->getPermissionByRole($role) === null)) throw new BadRequestHttpException('Permission inconnue.');
        }
        foreach ($packages as $package) {
            if (!is_string($package) || !$this->modules->existe($package)) throw new BadRequestHttpException('Module invalide.');
        }
    }
}
