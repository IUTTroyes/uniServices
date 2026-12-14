<?php

namespace App\Doctrine;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Etudiant\EtudiantNote;
use App\Entity\Etudiant\EtudiantScolarite;
use App\Entity\Etudiant\EtudiantScolariteSemestre;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Security\UserEffectivePermissionService;
use Doctrine\ORM\QueryBuilder;
use FinanceBundle\Entity\FinanceBonCommande;
use FinanceBundle\Entity\FinanceReception;
use HelpdeskBundle\Entity\HelpdeskTicket;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireInvitation;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireSectionInstance;
use StageBundle\Entity\Stages\StageAvenant;
use StageBundle\Entity\Stages\StageEtudiant;
use StageBundle\Entity\Stages\StagePeriode;
use QuestionnaireBundle\Entity\Questionnaires\Questionnaire;
use QuestionnaireBundle\Security\QuestionnaireVoter;
use StageBundle\Entity\Stages\StageSoutenance;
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
        $finance = in_array($resourceClass, [FinanceBonCommande::class, FinanceReception::class], true);
        $stage = in_array($resourceClass, [StageEtudiant::class, StageAvenant::class, StageSoutenance::class], true);
        $invitation = $resourceClass === QuestionnaireInvitation::class;
        $questionnaire = $resourceClass === Questionnaire::class;
        $period = $resourceClass === StagePeriode::class;
        $studentRecord = in_array($resourceClass, [EtudiantScolarite::class, EtudiantScolariteSemestre::class, EtudiantNote::class], true);
        if (!$finance && !$stage && !$period && !$invitation && !$questionnaire && !$studentRecord
            && !in_array($resourceClass, [HelpdeskTicket::class, Etudiant::class], true)) {
            return;
        }

        // Finances : visibilité propre au package (service financier sur tout l'établissement, demandes de service),
        // cf. FinanceBundle\Doctrine\FinanceVisibiliteExtension.
        if ($finance) {
            return;
        }

        $user = $this->security->getUser();
        if ($user instanceof Personnel && $this->permissions->isSuperAdmin($user)) {
            return;
        }

        $root = $queryBuilder->getRootAliases()[0];
        if ($resourceClass === HelpdeskTicket::class) {
            if (!$user instanceof Personnel) {
                $queryBuilder->andWhere('1 = 0');
                return;
            }
            if ($this->permissions->hasAnyInstancePermission($user, ['ROLE_HELPDESK_AGENT', 'ROLE_HELPDESK_ADMIN'])) return;
            $category = $this->join($queryBuilder, $queryNameGenerator, $root, 'helpdeskCategorie');
            $service = $this->join($queryBuilder, $queryNameGenerator, $category, 'service');
            $memberIds = array_values(array_filter(array_map(fn ($a) => $a->getEtablissement()?->getId(), $user->getEtablissementsPersonnel()->toArray())));
            $members = $queryNameGenerator->generateParameterName('ticketMembers');
            $queryBuilder->andWhere(sprintf('IDENTITY(%s.etablissement) IN (:%s)', $service, $members))->setParameter($members, $memberIds ?: [0]);
            $agentIds = $this->permissions->etablissementIdsAvecRoles($user, ['ROLE_HELPDESK_AGENT', 'ROLE_HELPDESK_ADMIN'], true);
            $serviceIds = [];
            foreach ($user->getEtablissementsPersonnel() as $membership) {
                foreach ($membership->getServices() as $assignment) {
                    $assignedService = $assignment->getService();
                    if ($assignedService?->getId() !== null && $this->permissions->hasAnyPermissionInService($user, ['ROLE_HELPDESK_AGENT', 'ROLE_HELPDESK_ADMIN'], $assignedService)) $serviceIds[] = $assignedService->getId();
                }
            }
            $servicesParameter = $queryNameGenerator->generateParameterName('ticketServices');
            $agents = $queryNameGenerator->generateParameterName('ticketAgents');
            $owner = $queryNameGenerator->generateParameterName('ticketOwner');
            $queryBuilder->andWhere(sprintf('(%s.auteur = :%s OR %s.assigne = :%s OR IDENTITY(%s.etablissement) IN (:%s) OR %s.id IN (:%s))', $root, $owner, $root, $owner, $service, $agents, $service, $servicesParameter))
                ->setParameter($owner, $user)->setParameter($agents, $agentIds ?: [0])->setParameter($servicesParameter, $serviceIds ?: [0]);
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

        if ($studentRecord) {
            $scolarite = match ($resourceClass) {
                EtudiantScolarite::class => $root,
                EtudiantScolariteSemestre::class => $this->join($queryBuilder, $queryNameGenerator, $root, 'scolarite'),
                EtudiantNote::class => $this->join(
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
        }

        if ($stage && $user instanceof Etudiant) {
            $studentStage = $resourceClass === StageEtudiant::class
                ? $root
                : $this->join($queryBuilder, $queryNameGenerator, $root, 'stageEtudiant');
            $owner = $queryNameGenerator->generateParameterName('stage_owner');
            $queryBuilder->andWhere(sprintf('%s.etudiant = :%s', $studentStage, $owner))->setParameter($owner, $user);
            return;
        }

        $roles = match (true) {
            $finance => ['ROLE_FINANCE_VIEW'],
            $invitation => QuestionnaireVoter::ROLES_GESTION,
            $questionnaire => QuestionnaireVoter::ROLES_RESULTATS,
            $period => ['ROLE_STAGE_MANAGER', 'ROLE_CHEF_DEPARTEMENT'],
            $resourceClass === EtudiantNote::class => ['ROLE_CHEF_DEPARTEMENT', 'ROLE_NOTES_MANAGER', 'ROLE_DIRECTEUR_ETUDES'],
            // Dossiers étudiants : ROLE_SCOLARITE (établissement) y a accès en lecture seule.
            $studentRecord => ['ROLE_CHEF_DEPARTEMENT', 'ROLE_SCOLARITE', 'ROLE_ASSISTANT', 'ROLE_DIRECTEUR_ETUDES'],
            default => ['ROLE_STAGE_VIEW', 'ROLE_CHEF_DEPARTEMENT'],
        };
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
        if ($user instanceof Personnel && $this->permissions->hasAnyInstancePermission($user, $roles)) return;
        // L'auteur d'un questionnaire le voit toujours, même sans rôle dans le département.
        $auteur = $questionnaire && $user instanceof Personnel;
        // Le responsable de parcours voit les questionnaires évaluant un enseignement de ses diplômes.
        $diplomesParcours = $questionnaire && $user instanceof Personnel ? $this->diplomesResponsableParcours($user) : [];
        if ($departmentIds === [] && $etablissementIds === [] && !$auteur) {
            $queryBuilder->andWhere('1 = 0');
            return;
        }

        // Les filtres client et la pagination ne doivent pas élargir le périmètre.
        if ($studentRecord) {
            $owner = $scolarite;
        } elseif ($questionnaire) {
            $owner = $root;
        } elseif ($invitation) {
            $owner = $this->join($queryBuilder, $queryNameGenerator, $root, 'questionnaire');
        } elseif ($finance) {
            $owner = $resourceClass === FinanceReception::class
                ? $this->join($queryBuilder, $queryNameGenerator, $root, 'bonCommande')
                : $root;
        } else {
            $periodOwner = $resourceClass === StageAvenant::class
                ? $this->join($queryBuilder, $queryNameGenerator, $root, 'stageEtudiant')
                : $root;
            $period = $resourceClass === StagePeriode::class ? $root : $this->join($queryBuilder, $queryNameGenerator, $periodOwner, 'stagePeriode');
            $semester = $this->join($queryBuilder, $queryNameGenerator, $period, 'semestreProgramme');
            $year = $this->join($queryBuilder, $queryNameGenerator, $semester, 'annee');
            $program = $this->join($queryBuilder, $queryNameGenerator, $year, 'pn');
            $owner = $this->join($queryBuilder, $queryNameGenerator, $program, 'diplome');
        }

        $parameter = $queryNameGenerator->generateParameterName('visible_departments');
        $department = $this->join($queryBuilder, $queryNameGenerator, $owner, 'departement');
        $institutionParameter = $queryNameGenerator->generateParameterName('visible_etablissements');
        $perimetre = sprintf('%s.id IN (:%s) OR IDENTITY(%s.etablissement) IN (:%s)', $department, $parameter, $department, $institutionParameter);
        if ($auteur) {
            $auteurParameter = $queryNameGenerator->generateParameterName('questionnaire_author');
            $perimetre .= sprintf(' OR %s.author = :%s', $root, $auteurParameter);
            $queryBuilder->setParameter($auteurParameter, $user);
        }
        if ($diplomesParcours !== []) {
            $diplomesParameter = $queryNameGenerator->generateParameterName('parcours_diplomes');
            $perimetre .= sprintf(
                ' OR EXISTS (SELECT rp_si.id FROM %s rp_si JOIN rp_si.enseignement rp_e JOIN rp_e.enseignementUes rp_eu JOIN rp_eu.ue rp_u JOIN rp_u.semestre rp_s JOIN rp_s.annee rp_a JOIN rp_a.pn rp_pn WHERE rp_si.questionnaire = %s AND IDENTITY(rp_pn.diplome) IN (:%s))',
                QuestionnaireSectionInstance::class, $root, $diplomesParameter,
            );
            $queryBuilder->setParameter($diplomesParameter, $diplomesParcours);
        }
        $queryBuilder->andWhere('('.$perimetre.')')
            ->setParameter($parameter, array_values(array_unique($departmentIds)) ?: [0])
            ->setParameter($institutionParameter, $etablissementIds ?: [0]);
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

    private function join(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $names, string $owner, string $field): string
    {
        $alias = $names->generateJoinAlias($field);
        $queryBuilder->innerJoin($owner.'.'.$field, $alias);

        return $alias;
    }
}
