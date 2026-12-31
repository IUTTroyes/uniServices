<?php

namespace QuestionnaireBundle\Services\Analytics;

use App\Entity\Users\Personnel;
use QuestionnaireBundle\Entity\Questionnaires\Questionnaire;
use QuestionnaireBundle\Security\QuestionnaireVoter;
use QuestionnaireBundle\Services\QuestionnaireReglages;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Tant que le référent qualité n'a pas publié les résultats aux départements, les réponses (statistiques, textes,
 * réponses individuelles, exports) lui sont réservées. La participation reste visible. Les destinataires de la diffusion
 * gardent l'accès à leurs sections dès que celle-ci est publiée.
 */
class AccesReponses
{
    public function __construct(private readonly Security $security)
    {
    }

    /**
     * Super administrateur ou responsable qualité du département ; à défaut de responsable désigné, les personnes qui
     * publient le questionnaire (sinon personne ne pourrait modérer).
     */
    public function estReferent(Questionnaire $q): bool
    {
        if ($this->security->isGranted('SUPER_ADMIN')) {
            return true;
        }
        $responsable = QuestionnaireReglages::responsableQualiteId($q->getDepartement());
        $user = $this->security->getUser();

        return $responsable !== null
            ? $user instanceof Personnel && $user->getId() === $responsable
            : $this->security->isGranted(QuestionnaireVoter::CAN_PUBLISH_QUESTIONNAIRE, $q);
    }

    public function sontMasquees(Questionnaire $q): bool
    {
        // Sans personne connectée : traitements planifiés (archivage).
        if ($q->getPublieDepartementsLe() !== null || $this->security->getUser() === null || $this->estReferent($q)) {
            return false;
        }

        return !$q->resultatsPublies() || $this->security->isGranted(QuestionnaireVoter::VIEW, $q);
    }
}
