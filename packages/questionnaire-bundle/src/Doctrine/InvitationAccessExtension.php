<?php

declare(strict_types=1);

namespace QuestionnaireBundle\Doctrine;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Doctrine\AbstractVisibiliteDepartementExtension;
use App\Entity\Users\Personnel;
use Doctrine\ORM\QueryBuilder;
use QuestionnaireBundle\Entity\Questionnaires\Questionnaire;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireInvitation;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireSectionInstance;
use QuestionnaireBundle\Security\QuestionnaireVoter;

/**
 * Questionnaires et invitations visibles dans les départements et établissements de la personne. L'auteur voit
 * toujours ses questionnaires ; le responsable de parcours, ceux qui évaluent un enseignement de ses diplômes.
 */
final class InvitationAccessExtension extends AbstractVisibiliteDepartementExtension
{
    public function applyToCollection(
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?Operation $operation = null,
        array $context = [],
    ): void {
        $questionnaire = $resourceClass === Questionnaire::class;
        if ((!$questionnaire && $resourceClass !== QuestionnaireInvitation::class) || $this->estSuperAdmin()) {
            return;
        }

        $root = $queryBuilder->getRootAliases()[0];
        if (!$questionnaire) {
            $this->limiterAuxDepartements($queryBuilder, $queryNameGenerator, $this->join($queryBuilder, $queryNameGenerator, $root, 'questionnaire'), QuestionnaireVoter::ROLES_GESTION);

            return;
        }

        $user = $this->security->getUser();
        $complements = [];
        if ($user instanceof Personnel) {
            $auteur = $queryNameGenerator->generateParameterName('questionnaire_author');
            $complements[] = [sprintf('%s.author = :%s', $root, $auteur), [$auteur => $user]];
            $diplomes = $this->diplomesResponsableParcours($user);
            if ($diplomes !== []) {
                $parametre = $queryNameGenerator->generateParameterName('parcours_diplomes');
                $complements[] = [sprintf(
                    'EXISTS (SELECT rp_si.id FROM %s rp_si JOIN rp_si.enseignement rp_e JOIN rp_e.enseignementUes rp_eu JOIN rp_eu.ue rp_u JOIN rp_u.semestre rp_s JOIN rp_s.annee rp_a JOIN rp_a.pn rp_pn WHERE rp_si.questionnaire = %s AND IDENTITY(rp_pn.diplome) IN (:%s))',
                    QuestionnaireSectionInstance::class, $root, $parametre,
                ), [$parametre => $diplomes]];
            }
        }
        $this->limiterAuxDepartements($queryBuilder, $queryNameGenerator, $root, QuestionnaireVoter::ROLES_RESULTATS, $complements);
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
            if (!\in_array('ROLE_RESP_PARCOURS', $assignment->getPermissions(), true)
                || !\in_array('intranet', $assignment->getPackages(), true)) {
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
