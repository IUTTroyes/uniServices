<?php

namespace StageBundle\Doctrine;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Security\UserEffectivePermissionService;
use Doctrine\ORM\QueryBuilder;
use StageBundle\Entity\Stages\StageAvenant;
use StageBundle\Entity\Stages\StageEtudiant;
use StageBundle\Entity\Stages\StagePeriode;
use StageBundle\Entity\Stages\StageSoutenance;
use Symfony\Bundle\SecurityBundle\Security;

final readonly class StageCollectionAccessExtension implements QueryCollectionExtensionInterface
{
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
        $stage = in_array($resourceClass, [StageEtudiant::class, StageAvenant::class, StageSoutenance::class], true);
        $period = $resourceClass === StagePeriode::class;
        if (!$stage && !$period) {
            return;
        }

        $user = $this->security->getUser();
        if ($user instanceof Personnel && $this->permissions->isSuperAdmin($user)) {
            return;
        }

        $root = $queryBuilder->getRootAliases()[0];
        if ($stage && $user instanceof Etudiant) {
            $studentStage = $resourceClass === StageEtudiant::class
                ? $root
                : $this->join($queryBuilder, $queryNameGenerator, $root, 'stageEtudiant');
            $owner = $queryNameGenerator->generateParameterName('stage_owner');
            $queryBuilder->andWhere(sprintf('%s.etudiant = :%s', $studentStage, $owner))->setParameter($owner, $user);

            return;
        }

        $roles = $period
            ? ['ROLE_STAGE_MANAGER', 'ROLE_ADMIN', 'ROLE_CHEF_DEPT', 'ROLE_SCOLARITE']
            : ['ROLE_STAGE_VIEW', 'ROLE_ADMIN', 'ROLE_CHEF_DEPT', 'ROLE_SCOLARITE'];

        if ($user instanceof Personnel && $this->permissions->hasAnyInstancePermission($user, $roles)) {
            return;
        }

        $departmentIds = [];
        if ($user instanceof Personnel) {
            foreach ($user->getDepartementsPersonnel() as $assignment) {
                $department = $assignment->getDepartement();
                if ($department?->getId() !== null && $this->permissions->hasAnyPermissionInDepartment($user, $roles, $department)) {
                    $departmentIds[] = $department->getId();
                }
            }
        }
        $etablissementIds = $user instanceof Personnel ? $this->permissions->etablissementIdsAvecRoles($user, $roles) : [];

        if ($departmentIds === [] && $etablissementIds === []) {
            $queryBuilder->andWhere('1 = 0');

            return;
        }

        // Les filtres client et la pagination ne doivent pas élargir le périmètre.
        $periodOwner = $resourceClass === StageAvenant::class
            ? $this->join($queryBuilder, $queryNameGenerator, $root, 'stageEtudiant')
            : $root;
        $periodAlias = $period ? $root : $this->join($queryBuilder, $queryNameGenerator, $periodOwner, 'stagePeriode');
        $semester = $this->join($queryBuilder, $queryNameGenerator, $periodAlias, 'semestreProgramme');
        $year = $this->join($queryBuilder, $queryNameGenerator, $semester, 'annee');
        $program = $this->join($queryBuilder, $queryNameGenerator, $year, 'pn');
        $diplome = $this->join($queryBuilder, $queryNameGenerator, $program, 'diplome');
        $department = $this->join($queryBuilder, $queryNameGenerator, $diplome, 'departement');

        $parameter = $queryNameGenerator->generateParameterName('visible_departments');
        $institutionParameter = $queryNameGenerator->generateParameterName('visible_etablissements');
        $queryBuilder
            ->andWhere(sprintf('(%s.id IN (:%s) OR IDENTITY(%s.etablissement) IN (:%s))', $department, $parameter, $department, $institutionParameter))
            ->setParameter($parameter, array_values(array_unique($departmentIds)) ?: [0])
            ->setParameter($institutionParameter, $etablissementIds ?: [0]);
    }

    private function join(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $names, string $owner, string $field): string
    {
        $alias = $names->generateJoinAlias($field);
        $queryBuilder->innerJoin($owner.'.'.$field, $alias);

        return $alias;
    }
}
