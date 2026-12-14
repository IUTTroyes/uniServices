<?php

namespace QuestionnaireBundle\Doctrine;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Users\Personnel;
use App\Security\UserEffectivePermissionService;
use Doctrine\ORM\QueryBuilder;
use QuestionnaireBundle\Entity\Questionnaires\Questionnaire;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireInvitation;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireQuestion;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireSection;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireSectionInstance;
use QuestionnaireBundle\Security\QuestionnaireVoter;
use QuestionnaireBundle\Services\QuestionnaireReglages;
use Symfony\Bundle\SecurityBundle\Security;

final readonly class QuestionnaireCollectionAccessExtension implements QueryCollectionExtensionInterface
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
        $invitation = $resourceClass === QuestionnaireInvitation::class;
        // Sections et questions suivent la visibilité de leur questionnaire.
        $questionnaire = in_array($resourceClass, [Questionnaire::class, QuestionnaireSection::class, QuestionnaireQuestion::class], true);
        if (!$invitation && !$questionnaire) {
            return;
        }

        $user = $this->security->getUser();
        if ($user instanceof Personnel && $this->permissions->isSuperAdmin($user)) {
            return;
        }

        $roles = $invitation ? QuestionnaireVoter::ROLES_GESTION : QuestionnaireVoter::ROLES_RESULTATS;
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

        // L'auteur d'un questionnaire le voit toujours, même sans rôle dans le département ; le référent qualité voit
        // ceux des départements dont il est le référent (réglages du département).
        $auteur = $questionnaire && $user instanceof Personnel;
        $departementsQualite = [];
        if ($questionnaire && $user instanceof Personnel) {
            foreach ($user->getDepartementsPersonnel() as $assignment) {
                $department = $assignment->getDepartement();
                if ($department?->getId() !== null && QuestionnaireReglages::responsableQualiteId($department) === $user->getId()) {
                    $departementsQualite[] = $department->getId();
                }
            }
        }
        // Le responsable de parcours voit les questionnaires évaluant un enseignement de ses diplômes.
        $diplomesParcours = $questionnaire && $user instanceof Personnel ? $this->diplomesResponsableParcours($user) : [];

        if ($departmentIds === [] && $etablissementIds === [] && !$auteur) {
            $queryBuilder->andWhere('1 = 0');

            return;
        }

        // Les filtres client et la pagination ne doivent pas élargir le périmètre.
        $root = $queryBuilder->getRootAliases()[0];
        if ($questionnaire) {
            $owner = match ($resourceClass) {
                QuestionnaireSection::class => $this->join($queryBuilder, $queryNameGenerator, $root, 'questionnaire'),
                QuestionnaireQuestion::class => $this->join($queryBuilder, $queryNameGenerator, $this->join($queryBuilder, $queryNameGenerator, $root, 'section'), 'questionnaire'),
                default => $root,
            };
        } else {
            $owner = $this->join($queryBuilder, $queryNameGenerator, $root, 'questionnaire');
        }

        $parameter = $queryNameGenerator->generateParameterName('visible_departments');
        // Questionnaire sans département (questionnaire ou modèle d'établissement) : jointure externe.
        if ($questionnaire) {
            $department = $queryNameGenerator->generateJoinAlias('departement');
            $queryBuilder->leftJoin($owner.'.departement', $department);
        } else {
            $department = $this->join($queryBuilder, $queryNameGenerator, $owner, 'departement');
        }

        $institutionParameter = $queryNameGenerator->generateParameterName('visible_etablissements');
        $perimetre = sprintf('%s.id IN (:%s) OR IDENTITY(%s.etablissement) IN (:%s)', $department, $parameter, $department, $institutionParameter);
        if ($auteur) {
            $auteurParameter = $queryNameGenerator->generateParameterName('questionnaire_author');
            $perimetre .= sprintf(' OR %s.author = :%s', $owner, $auteurParameter);
            $queryBuilder->setParameter($auteurParameter, $user);
        }
        if ($departementsQualite !== []) {
            $qualiteParameter = $queryNameGenerator->generateParameterName('questionnaire_qualite');
            $perimetre .= sprintf(' OR %s.id IN (:%s)', $department, $qualiteParameter);
            $queryBuilder->setParameter($qualiteParameter, $departementsQualite);
        }
        // Modèles d'établissement : bibliothèque commune à tous les gestionnaires (consultation et réutilisation).
        if ($questionnaire && ($departmentIds !== [] || $etablissementIds !== [])) {
            $perimetre .= sprintf(' OR (%s.estModele = true AND %s.departement IS NULL)', $owner, $owner);
        }
        if ($diplomesParcours !== []) {
            $diplomesParameter = $queryNameGenerator->generateParameterName('parcours_diplomes');
            $perimetre .= sprintf(
                ' OR EXISTS (SELECT rp_si.id FROM %s rp_si JOIN rp_si.enseignement rp_e JOIN rp_e.enseignementUes rp_eu JOIN rp_eu.ue rp_u JOIN rp_u.semestre rp_s JOIN rp_s.annee rp_a JOIN rp_a.pn rp_pn WHERE rp_si.questionnaire = %s AND IDENTITY(rp_pn.diplome) IN (:%s))',
                QuestionnaireSectionInstance::class, $owner, $diplomesParameter,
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
