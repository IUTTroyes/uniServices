<?php

namespace IntranetBundle\Doctrine;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Personnel\PersonnelEnseignantHrs;
use App\Entity\Scolarite\ScolEnseignementUe;
use App\Entity\Structure\StructureDiplome;
use App\Entity\Users\Personnel;
use App\Security\UserEffectivePermissionService;
use Doctrine\ORM\QueryBuilder;
use IntranetBundle\Entity\Previsionnel\Previsionnel;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Lignes de prévisionnel et d'heures (HRS) visibles (décision du 16/12/2026) : les siennes, celles des départements
 * où la personne lit le prévisionnel (direction, assistant, gestionnaire des HRS ; PrevisionnelVoter::ROLES_LECTURE) et celles des diplômes dont elle est
 * responsable de parcours. Filtre appliqué avant les providers et les statistiques qui en dépendent.
 */
final readonly class PrevisionnelCollectionAccessExtension implements QueryCollectionExtensionInterface
{
    // Rôles qui lisent tout un département ou établissement ; ROLE_RESP_PARCOURS est traité par diplôme.
    private const ROLES_DEPARTEMENT = ['ROLE_DIRECTEUR_ETUDES', 'ROLE_ASSISTANT', 'ROLE_PREVISIONNEL_HRS'];

    public function __construct(
        private Security $security,
        private UserEffectivePermissionService $permissions,
    ) {}

    public function applyToCollection(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?Operation $operation = null,
        array $context = [],
    ): void {
        $hrs = $resourceClass === PersonnelEnseignantHrs::class;
        if (!$hrs && $resourceClass !== Previsionnel::class) {
            return;
        }

        $user = $this->security->getUser();
        if (!$user instanceof Personnel) {
            $queryBuilder->andWhere('1 = 0');

            return;
        }
        $roles = self::ROLES_DEPARTEMENT;
        if ($this->permissions->isSuperAdmin($user) || $this->permissions->hasAnyInstancePermission($user, $roles)) {
            return;
        }

        $departmentIds = [];
        foreach ($user->getDepartementsPersonnel() as $assignment) {
            $department = $assignment->getDepartement();
            if ($department?->getId() !== null && $this->permissions->hasAnyPermissionInDepartment($user, $roles, $department)) {
                $departmentIds[] = $department->getId();
            }
        }

        $root = $queryBuilder->getRootAliases()[0];
        $owner = $queryNameGenerator->generateParameterName('previsionnel_owner');
        $departments = $queryNameGenerator->generateParameterName('previsionnel_departements');
        $etablissements = $queryNameGenerator->generateParameterName('previsionnel_etablissements');
        $diplomes = $queryNameGenerator->generateParameterName('previsionnel_diplomes');

        // Diplôme d'une ligne : celui de la ligne HRS, ou ceux des UE de l'enseignement (partagé entre départements).
        $diplome = $hrs
            ? sprintf('EXISTS (SELECT hrs_d.id FROM %s hrs_d JOIN hrs_d.departement hrs_dep WHERE hrs_d.id = IDENTITY(%s.diplome) AND (%%s))', StructureDiplome::class, $root)
            : sprintf('EXISTS (SELECT pv_eu.id FROM %s pv_eu JOIN pv_eu.ue pv_ue JOIN pv_ue.semestre pv_s JOIN pv_s.annee pv_a JOIN pv_a.pn pv_pn JOIN pv_pn.diplome hrs_d JOIN hrs_d.departement hrs_dep WHERE IDENTITY(pv_eu.enseignement) = IDENTITY(%s.enseignement) AND (%%s))', ScolEnseignementUe::class, $root);
        $perimetre = sprintf(
            'hrs_dep.id IN (:%s) OR IDENTITY(hrs_dep.etablissement) IN (:%s) OR hrs_d.id IN (:%s)',
            $departments, $etablissements, $diplomes,
        );

        $queryBuilder
            ->andWhere(sprintf('(%s.personnel = :%s OR %s)', $root, $owner, sprintf($diplome, $perimetre)))
            ->setParameter($owner, $user)
            ->setParameter($departments, array_values(array_unique($departmentIds)) ?: [0])
            ->setParameter($etablissements, $this->permissions->etablissementIdsAvecRoles($user, $roles) ?: [0])
            ->setParameter($diplomes, $this->diplomesResponsableParcours($user) ?: [0]);
    }

    /**
     * Diplômes dont la personne est responsable de parcours (mêmes conditions que PermissionResolver::resolveForDepartment).
     *
     * @return list<int>
     */
    private function diplomesResponsableParcours(Personnel $user): array
    {
        $ids = [];
        foreach ($user->getDepartementsPersonnel() as $assignment) {
            if (!in_array('ROLE_RESP_PARCOURS', $assignment->getPermissions(), true)
                || !in_array('intranet', $assignment->getPackages(), true)) {
                continue;
            }
            foreach ($assignment->getResponsableParcoursDiplomes() as $diplome) {
                if ($assignment->isResponsableParcoursForDiplome($diplome)) {
                    $ids[] = (int) $diplome->getId();
                }
            }
        }

        return array_values(array_unique($ids));
    }
}
