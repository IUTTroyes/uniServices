<?php

namespace App\Organisation;

use App\Entity\Etablissement;
use App\Entity\Personnel\PersonnelEtablissement;
use App\Entity\Personnel\PersonnelService;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Structure\StructureDiplome;
use App\Entity\Structure\StructureService;
use App\Entity\Users\Personnel;
use App\Security\PermissionDefinition;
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
 * ROLE_RESP_SERVICE pour un service. Le super administrateur et l'administrateur de l'établissement la désignent et
 * gèrent tous les membres ; pour un département, son chef, son administrateur, son directeur des études et son assistant
 * aussi (gereDepartement()). L'administrateur de l'intranet d'un département n'attribue que les rôles de l'intranet
 * (gereIntranetDepartement(), rolesIntranet()). La direction d'un service gère les autres membres, sans rôle de
 * direction ni rôle réservé.
 */
final class StructureMembres
{
    public const ROLE_DIRECTION_DEPARTEMENT = 'ROLE_CHEF_DEPARTEMENT';
    public const ROLE_DIRECTION_SERVICE = 'ROLE_RESP_SERVICE';
    /** Rôle reconnu comme direction d'un département. */
    public const ROLES_DIRECTION_DEPARTEMENT = [self::ROLE_DIRECTION_DEPARTEMENT];

    /**
     * Gestion d'un département par ses membres (décision du 16/12) : chef, administrateur de département, directeur des études ou assistant portés sur
     * l'affectation directe à ce département. Ils attribuent tous les rôles de niveau département, y compris à eux-mêmes
     * (un assistant peut se nommer chef), comme l'administrateur de l'établissement.
     */
    public const ROLES_GESTION_DEPARTEMENT = ['ROLE_CHEF_DEPARTEMENT', 'ROLE_ADMIN_DEPARTEMENT', 'ROLE_DIRECTEUR_ETUDES', 'ROLE_ASSISTANT'];

    /**
     * Administrateur de l'intranet d'un département (décision du 16/12/2026) : il gère les membres de ce département mais
     * n'attribue ni ne retire que les rôles de l'intranet (rolesIntranet()), jamais la direction ni l'administrateur de
     * département, ni les rôles des autres modules.
     */
    public const ROLE_GESTION_INTRANET = 'ROLE_INTRANET_ADMIN';

    /** Rôles de l'intranet que l'administrateur de l'intranet n'attribue pas. */
    private const ROLES_HORS_GESTION_INTRANET = [self::ROLE_DIRECTION_DEPARTEMENT, 'ROLE_ADMIN_DEPARTEMENT'];

    /** Rôles qu'une direction de structure (non gestionnaire) ne peut ni attribuer ni retirer. */
    public const ROLES_RESERVES = [
        ...UserEffectivePermissionService::ROLES_SUPER_ADMIN_SEUL, 'ROLE_RESP_PARCOURS', self::ROLE_DIRECTION_DEPARTEMENT, self::ROLE_DIRECTION_SERVICE,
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
     * La direction se lit sur l'affectation directe à la structure : un rôle hérité (de ROLE_ETAB_ADMIN) ou porté au niveau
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

    /** Chef, administrateur, directeur des études ou assistant sur l'affectation directe à ce département (actif, établissement actif). */
    public function gereDepartement(Personnel $personnel, StructureDepartement $departement): bool
    {
        return self::porteRoleSur($personnel, $departement, self::ROLES_GESTION_DEPARTEMENT);
    }

    /** Administrateur de l'intranet sur l'affectation directe à ce département, sans en être gestionnaire. */
    public function gereIntranetDepartement(Personnel $personnel, StructureDepartement $departement): bool
    {
        return !$this->gereDepartement($personnel, $departement) && self::porteRoleSur($personnel, $departement, [self::ROLE_GESTION_INTRANET]);
    }

    /** @param list<string> $roles */
    private static function porteRoleSur(Personnel $personnel, StructureDepartement $departement, array $roles): bool
    {
        if (!$departement->isActif() || !$departement->getEtablissement()?->isActif()) return false;
        foreach ($personnel->getDepartementsPersonnel() as $affectation) {
            $cible = $affectation->getDepartement();
            if (($cible === $departement || ($departement->getId() !== null && $cible?->getId() === $departement->getId()))
                && array_intersect($affectation->getPermissions(), $roles) !== []) {
                return true;
            }
        }
        return false;
    }

    /**
     * Rôles de département du module intranet que l'administrateur de l'intranet attribue : tous sauf la direction et
     * l'administrateur de département.
     *
     * @return list<string>
     */
    public function rolesIntranet(): array
    {
        $roles = [];
        foreach ($this->registry->getPermissions() as $role => $definition) {
            if ($definition->getPackage() === 'intranet' && !$definition->isCalcule()
                && in_array(PermissionDefinition::DEPARTEMENT, $definition->getNiveaux(), true)
                && !in_array($role, self::ROLES_HORS_GESTION_INTRANET, true)) {
                $roles[] = $role;
            }
        }
        return $roles;
    }

    /**
     * Structures de « Ma structure » : celles dirigées ou gérées par le personnel, puis les structures actives des
     * établissements qu'il administre.
     *
     * @param list<Etablissement> $etablissementsAdministres
     * @return list<StructureDepartement|StructureService>
     */
    public function structuresGerees(Personnel $personnel, array $etablissementsAdministres): array
    {
        $structures = $this->structuresDirigees($personnel);
        foreach ($etablissementsAdministres as $etablissement) {
            foreach ([StructureDepartement::class, StructureService::class] as $classe) {
                foreach ($this->em->getRepository($classe)->findBy(['etablissement' => $etablissement, 'actif' => true], ['libelle' => 'ASC']) as $structure) {
                    if (!in_array($structure, $structures, true)) $structures[] = $structure;
                }
            }
        }
        return $structures;
    }

    /** @return list<StructureDepartement|StructureService> */
    public function structuresDirigees(Personnel $personnel): array
    {
        $structures = [];
        foreach ($personnel->getDepartementsPersonnel() as $affectation) {
            $departement = $affectation->getDepartement();
            if ($departement !== null && ($this->estDirection($personnel, $departement) || $this->gereDepartement($personnel, $departement)
                || $this->gereIntranetDepartement($personnel, $departement))) $structures[] = $departement;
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
            self::assurerModuleDirection($structure, $affectation);
        }
    }

    /** Le rôle de chef de département appartient au module intranet : sans lui, il ne serait pas résolu. */
    private static function assurerModuleDirection(StructureDepartement|StructureService $structure, StructureDepartementPersonnel|PersonnelService $affectation): void
    {
        if ($structure instanceof StructureDepartement && self::estAffectationDeDirection($affectation, $structure)
            && !in_array('intranet', $affectation->getPackages(), true)) {
            $affectation->setPackages([...$affectation->getPackages(), 'intranet']);
        }
    }

    /** @return list<array{personnel: int, libelle: string, email: ?string, direction: bool, permissions: list<string>, packages: list<string>, responsableParcoursDiplomes: list<int>}> */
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
                'responsableParcoursDiplomes' => $affectation instanceof StructureDepartementPersonnel
                    ? array_values(array_map(static fn (StructureDiplome $d) => $d->getId(), $affectation->getResponsableParcoursDiplomes()->toArray()))
                    : [],
            ];
        }
        usort($rows, static fn ($a, $b) => [!$a['direction'], $a['libelle']] <=> [!$b['direction'], $b['libelle']]);
        return $rows;
    }

    /**
     * Ajoute ou modifie un membre.
     * - Direction de la structure : personnel déjà rattaché à l'établissement, ni rôles réservés ni membres de la direction.
     * - Gestionnaire ($adminEtablissement : ROLE_ETAB_ADMIN de l'établissement, ou pour un département, gereDepartement()) :
     *   tous les membres de la structure, personnel déjà rattaché,
     *   sans attribuer ni modifier UserEffectivePermissionService::ROLES_SUPER_ADMIN_SEUL.
     * - Administrateur de l'intranet ($intranetSeul, gereIntranetDepartement()) : personnel déjà rattaché, ni membre de la
     *   direction ni administrateur de département ; seuls les rôles de rolesIntranet() changent, les autres restent tels quels.
     * - Super administrateur : tout, et rattache le personnel à l'établissement si nécessaire.
     * Pour le gestionnaire et le super administrateur, le rôle de direction envoyé désigne ou retire la direction (comme definirDirection(), plusieurs
     * directions possibles) et ROLE_RESP_PARCOURS exige au moins un diplôme du département ($diplomes, identifiants).
     * Seuls les rôles qui déclarent le niveau département (ou service) sont acceptés.
     *
     * @param list<string> $permissions
     * @param list<string> $packages
     * @param array<mixed> $diplomes identifiants envoyés par le client, vérifiés par diplomesDuDepartement()
     */
    public function enregistrerMembre(StructureDepartement|StructureService $structure, Personnel $personnel, array $permissions, array $packages, bool $superAdmin, bool $adminEtablissement = false, array $diplomes = [], bool $intranetSeul = false): void
    {
        $etablissement = $structure->getEtablissement() ?? throw new BadRequestHttpException('Structure sans établissement.');
        $gestion = $superAdmin || $adminEtablissement;
        $intranetSeul = $intranetSeul && !$gestion;
        $this->validerListes($permissions, $packages);
        // Niveaux déclarés par chaque rôle (PermissionDefinition) ; rôles calculés retirés.
        $permissions = $this->registry->rolesAttribuables($permissions, $structure instanceof StructureService ? PermissionDefinition::SERVICE : PermissionDefinition::DEPARTEMENT);
        if ($intranetSeul) {
            if (!$personnel->appartientAEtablissement($etablissement)) throw new BadRequestHttpException('Ce personnel n’est pas rattaché à l’établissement.');
            $avant = $this->affectationDe($structure, $personnel)?->getPermissions() ?? [];
            $autres = fn (array $roles): array => array_values(array_unique(array_diff($roles, $this->rolesIntranet())));
            if (!self::memesRoles($autres($permissions), $autres($avant))) {
                throw new AccessDeniedHttpException('Seuls les rôles de l’intranet peuvent être modifiés.');
            }
        } elseif (!$gestion) {
            if (!$personnel->appartientAEtablissement($etablissement)) throw new BadRequestHttpException('Ce personnel n’est pas rattaché à l’établissement.');
            if (array_intersect($permissions, self::ROLES_RESERVES) !== []) throw new AccessDeniedHttpException('Ce rôle est attribué par le super administrateur.');
        } else {
            if (!$superAdmin) {
                if (!$personnel->appartientAEtablissement($etablissement)) throw new BadRequestHttpException('Ce personnel n’est pas rattaché à l’établissement.');
                if (array_intersect($permissions, UserEffectivePermissionService::ROLES_SUPER_ADMIN_SEUL) !== []) throw new AccessDeniedHttpException('Ce rôle est attribué par le super administrateur.');
            }
        }
        $existante = $this->affectationDe($structure, $personnel);
        if ($existante !== null && !$this->peutModifier($existante, $structure, $superAdmin, $adminEtablissement, $intranetSeul)) {
            throw new AccessDeniedHttpException('Ce membre est géré par le super administrateur.');
        }
        $parcours = $this->diplomesDuDepartement($structure, in_array('ROLE_RESP_PARCOURS', $permissions, true), $diplomes);
        $affectation = $existante ?? $this->affecter($structure, $personnel, $etablissement, $superAdmin);
        $affectation->setPermissions(array_values(array_unique($permissions)))->setPackages(array_values(array_unique($packages)));
        // Gestion : le rôle de direction envoyé vaut désignation (ou retrait) de la direction, avec ses effets.
        self::assurerModuleDirection($structure, $affectation);
        if ($affectation instanceof StructureDepartementPersonnel) {
            foreach ($affectation->getResponsableParcoursDiplomes()->toArray() as $diplome) $affectation->removeResponsableParcoursDiplome($diplome);
            foreach ($parcours as $diplome) $affectation->addResponsableParcoursDiplome($diplome);
        }
    }

    /**
     * Diplômes du responsable de parcours : au moins un, tous du département de la structure. Sans le rôle, aucun.
     *
     * @param array<mixed> $ids
     * @return list<StructureDiplome>
     */
    private function diplomesDuDepartement(StructureDepartement|StructureService $structure, bool $responsableParcours, array $ids): array
    {
        if (!$responsableParcours) return [];
        if (!$structure instanceof StructureDepartement || $ids === [] || !array_is_list($ids)) {
            throw new BadRequestHttpException('Le responsable de parcours doit être rattaché à au moins un diplôme du département.');
        }
        $diplomes = [];
        foreach (array_unique($ids, SORT_REGULAR) as $id) {
            $diplome = is_int($id) && $id > 0 ? $this->em->find(StructureDiplome::class, $id) : null;
            $departement = $diplome?->getDepartement();
            $memeDepartement = $departement !== null
                && ($departement === $structure || ($structure->getId() !== null && $departement->getId() === $structure->getId()));
            if (!$memeDepartement) {
                throw new BadRequestHttpException('Ce diplôme n’appartient pas au département.');
            }
            $diplomes[] = $diplome;
        }
        return $diplomes;
    }

    /** L'administrateur de l'intranet ($intranetSeul) ne retire qu'un membre dont tous les rôles sont de l'intranet. */
    public function retirerMembre(StructureDepartement|StructureService $structure, Personnel $personnel, bool $superAdmin, bool $adminEtablissement = false, bool $intranetSeul = false): void
    {
        $affectation = $this->affectationDe($structure, $personnel) ?? throw new NotFoundHttpException('Ce personnel n’est pas membre de la structure.');
        $intranetSeul = $intranetSeul && !$superAdmin && !$adminEtablissement;
        if (!$this->peutModifier($affectation, $structure, $superAdmin, $adminEtablissement, $intranetSeul)) {
            throw new AccessDeniedHttpException('Ce membre est géré par le super administrateur.');
        }
        if ($intranetSeul && array_diff($affectation->getPermissions(), $this->rolesIntranet()) !== []) {
            throw new AccessDeniedHttpException('Ce membre a des rôles hors de l’intranet : il est retiré par la direction ou l’administrateur du département.');
        }
        if ($affectation instanceof PersonnelService) {
            $structure->removePersonnel($personnel);
            $affectation->getRattachement()?->getServices()->removeElement($affectation);
        } else {
            $personnel->removeDepartementPersonnel($affectation);
        }
        $this->em->remove($affectation);
    }

    /**
     * Une direction ne touche ni la direction ni les rôles réservés ; un administrateur d'établissement ne touche pas les
     * rôles du super administrateur ; l'administrateur de l'intranet ne touche ni la direction ni l'administrateur de
     * département.
     */
    private function peutModifier(StructureDepartementPersonnel|PersonnelService $affectation, StructureDepartement|StructureService $structure, bool $superAdmin, bool $adminEtablissement, bool $intranetSeul = false): bool
    {
        if ($superAdmin) return true;
        if ($adminEtablissement) return array_intersect($affectation->getPermissions(), UserEffectivePermissionService::ROLES_SUPER_ADMIN_SEUL) === [];
        if ($intranetSeul) return array_intersect($affectation->getPermissions(), [...self::ROLES_HORS_GESTION_INTRANET, ...UserEffectivePermissionService::ROLES_SUPER_ADMIN_SEUL]) === [];
        return !self::estAffectationDeDirection($affectation, $structure) && array_intersect($affectation->getPermissions(), self::ROLES_RESERVES) === [];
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
            // Devient le département par défaut si aucune affectation existante ne l'est.
            $sansDefaut = $personnel->getDepartementsPersonnel()->filter(static fn (StructureDepartementPersonnel $a) => (bool) $a->isDefaut())->isEmpty();
            $affectation = (new StructureDepartementPersonnel())->setDepartement($structure)->setDefaut($sansDefaut);
            $personnel->addDepartementPersonnel($affectation);
        }
        $this->em->persist($affectation);
        return $affectation;
    }

    /** @param list<string> $a @param list<string> $b */
    private static function memesRoles(array $a, array $b): bool
    {
        sort($a);
        sort($b);
        return $a === $b;
    }

    private function validerListes(array $permissions, array $packages): void
    {
        if (!array_is_list($permissions) || !array_is_list($packages)) throw new BadRequestHttpException('Listes attendues.');
        foreach ($permissions as $role) {
            if (!is_string($role) || $this->registry->getPermissionByRole($role) === null) throw new BadRequestHttpException('Permission inconnue.');
        }
        $this->modules->verifierPackages($packages);
    }
}
