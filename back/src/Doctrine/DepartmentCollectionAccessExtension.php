<?php

namespace App\Doctrine;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use App\Security\CorePermissionProvider;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Etudiant\EtudiantNote;
use App\Entity\Etudiant\EtudiantScolarite;
use App\Entity\Etudiant\EtudiantScolariteSemestre;
use App\Entity\Scolarite\ScolEvaluation;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Security\UserEffectivePermissionService;
use Doctrine\ORM\QueryBuilder;
use IntranetBundle\Entity\Etudiant\EtudiantAbsence;
use IntranetBundle\Entity\Etudiant\EtudiantAbsenceJustificatif;
use Symfony\Bundle\SecurityBundle\Security;

final class DepartmentCollectionAccessExtension implements QueryCollectionExtensionInterface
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
        $absence = in_array($resourceClass, [EtudiantAbsence::class, EtudiantAbsenceJustificatif::class], true);
        $studentRecord = $absence || in_array($resourceClass, [EtudiantScolarite::class, EtudiantScolariteSemestre::class, EtudiantNote::class], true);
        if (!$studentRecord && $resourceClass !== Etudiant::class && $resourceClass !== ScolEvaluation::class) {
            return;
        }

        $user = $this->security->getUser();
        if ($user instanceof Personnel && $this->permissions->isSuperAdmin($user)) {
            return;
        }

        $root = $queryBuilder->getRootAliases()[0];
        if ($resourceClass === ScolEvaluation::class) {
            // Le personnel garde la liste de l'établissement (OrganisationQueryExtension) ; l'étudiant ne voit que les
            // évaluations visibles des semestres où il est inscrit, comme le voter pour une évaluation seule.
            if ($user instanceof Etudiant) {
                $parameter = $queryNameGenerator->generateParameterName('student_owner');
                $queryBuilder
                    ->andWhere(sprintf('%s.visible = true', $root))
                    ->andWhere(sprintf(
                        '%s.semestre IN (SELECT IDENTITY(evaluation_inscription.semestre) FROM %s evaluation_inscription JOIN evaluation_inscription.scolarite evaluation_scolarite WHERE evaluation_scolarite.etudiant = :%s)',
                        $root, EtudiantScolariteSemestre::class, $parameter,
                    ))
                    ->setParameter($parameter, $user);
            } elseif (!$user instanceof Personnel) {
                $queryBuilder->andWhere('1 = 0');
            }

            return;
        }
        if ($resourceClass === Etudiant::class) {
            if ($user instanceof Etudiant) {
                $parameter = $queryNameGenerator->generateParameterName('student_owner');
                $queryBuilder->andWhere(sprintf('%s.id = :%s', $root, $parameter))->setParameter($parameter, $user->getId());
            } elseif (!$user instanceof Personnel) {
                $queryBuilder->andWhere('1 = 0');
            }

            return;
        }

        $scolarite = match ($resourceClass) {
            EtudiantScolarite::class => $root,
            EtudiantScolariteSemestre::class => $this->join($queryBuilder, $queryNameGenerator, $root, 'scolarite'),
            // EtudiantNote, EtudiantAbsence et EtudiantAbsenceJustificatif : rattachés à une inscription semestrielle.
            default => $this->join(
                $queryBuilder, $queryNameGenerator,
                $this->join($queryBuilder, $queryNameGenerator, $root, 'scolariteSemestre'), 'scolarite',
            ),
        };
        if ($user instanceof Etudiant) {
            $parameter = $queryNameGenerator->generateParameterName('student_owner');
            $queryBuilder->andWhere(sprintf('%s.etudiant = :%s', $scolarite, $parameter))->setParameter($parameter, $user);
            if ($resourceClass === EtudiantNote::class) {
                $evaluation = $this->join($queryBuilder, $queryNameGenerator, $root, 'evaluation');
                $queryBuilder->andWhere($evaluation.'.visible = true');
            }

            return;
        }

        // Mêmes rôles que PostVoter (canViewNotes, canViewEtudiantScolarite, canViewAbsence, canViewJustificatif).
        $roles = match (true) {
            $resourceClass === EtudiantNote::class => [...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET, 'ROLE_NOTES_MANAGER', 'ROLE_DIRECTEUR_ETUDES'],
            $absence => [...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET, 'ROLE_SCOLARITE', 'ROLE_DIRECTEUR_ETUDES', 'ROLE_ABSENCE'],
            default => [...CorePermissionProvider::ROLES_ADMINISTRATION_INTRANET, 'ROLE_SCOLARITE', 'ROLE_DIRECTEUR_ETUDES'],
        };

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
