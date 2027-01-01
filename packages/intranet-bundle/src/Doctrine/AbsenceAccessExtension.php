<?php

declare(strict_types=1);

namespace IntranetBundle\Doctrine;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Security\CorePermissionProvider;
use App\Security\UserEffectivePermissionService;
use Doctrine\ORM\QueryBuilder;
use IntranetBundle\Entity\Etudiant\EtudiantAbsence;
use IntranetBundle\Entity\Etudiant\EtudiantAbsenceJustificatif;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Visibilité des absences et des justificatifs. Mêmes rôles que AbsenceVoter (canViewAbsence, canViewJustificatif) :
 * ils sont appliqués avant la pagination, aux listes comme aux comptages.
 */
final class AbsenceAccessExtension implements QueryCollectionExtensionInterface
{
    public function __construct(
        private readonly Security $security,
        private readonly UserEffectivePermissionService $permissions,
    ) {}

    public function applyToCollection(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?Operation $operation = null,
        array $context = [],
    ): void {
        if (!in_array($resourceClass, [EtudiantAbsence::class, EtudiantAbsenceJustificatif::class], true)) {
            return;
        }

        $user = $this->security->getUser();
        if ($user instanceof Personnel && $this->permissions->isSuperAdmin($user)) {
            return;
        }

        $root = $queryBuilder->getRootAliases()[0];
        $scolarite = $this->join($queryBuilder, $queryNameGenerator, $this->join($queryBuilder, $queryNameGenerator, $root, 'scolariteSemestre'), 'scolarite');
        if ($user instanceof Etudiant) {
            $parameter = $queryNameGenerator->generateParameterName('student_owner');
            $queryBuilder->andWhere(sprintf('%s.etudiant = :%s', $scolarite, $parameter))->setParameter($parameter, $user);

            return;
        }

        $roles = [...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET, 'ROLE_SCOLARITE', 'ROLE_DIRECTEUR_ETUDES', 'ROLE_ABSENCE'];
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

        // L'enseignant garde les absences qu'il a saisies et celles de ses cours (appel, tableau de bord).
        $ownAbsences = $resourceClass === EtudiantAbsence::class && $user instanceof Personnel;
        if ($departmentIds === [] && $etablissementIds === [] && !$ownAbsences) {
            $queryBuilder->andWhere('1 = 0');

            return;
        }

        // Les filtres client et la pagination ne doivent pas élargir le périmètre.
        $department = $this->join($queryBuilder, $queryNameGenerator, $scolarite, 'departement');
        $parameter = $queryNameGenerator->generateParameterName('visible_departments');
        $institutionParameter = $queryNameGenerator->generateParameterName('visible_etablissements');
        $condition = sprintf('%s.id IN (:%s) OR IDENTITY(%s.etablissement) IN (:%s)', $department, $parameter, $department, $institutionParameter);
        if ($ownAbsences) {
            $event = $queryNameGenerator->generateJoinAlias('event');
            $queryBuilder->leftJoin($root.'.event', $event);
            $owner = $queryNameGenerator->generateParameterName('absence_owner');
            $condition .= sprintf(' OR %s.personnel = :%s OR %s.personnel = :%s', $root, $owner, $event, $owner);
            $queryBuilder->setParameter($owner, $user);
        }
        $queryBuilder
            ->andWhere('('.$condition.')')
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
