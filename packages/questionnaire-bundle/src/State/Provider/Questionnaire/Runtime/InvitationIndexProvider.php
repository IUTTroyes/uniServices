<?php

namespace QuestionnaireBundle\State\Provider\Questionnaire\Runtime;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Doctrine\ORM\EntityManagerInterface;
use QuestionnaireBundle\ApiDto\Questionnaire\Runtime\InvitationIndexDto;
use QuestionnaireBundle\ApiDto\Questionnaire\Runtime\SectionIndexDto;
use QuestionnaireBundle\Domain\Questionnaire\Runtime\InvitationRuntime;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireSectionInstance;

/**
 * Sommaire d'un questionnaire pour le répondant (par le jeton de l'invitation).
 *
 * @implements ProviderInterface<InvitationIndexDto>
 */
final class InvitationIndexProvider implements ProviderInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly InvitationRuntime $runtime,
        private readonly \QuestionnaireBundle\Services\Tuteur\TuteurService $tuteurs,
        private readonly \QuestionnaireBundle\Services\ContactQualite $contact,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): InvitationIndexDto
    {
        $invitation = $this->runtime->invitation($uriVariables['token'] ?? '');
        $questionnaire = $invitation->getQuestionnaire();

        // Ouvrir le questionnaire ne compte comme « commencé » que s'il est ouvert aux réponses.
        if ($questionnaire->estOuvert() && !$invitation->isSubmitted() && $invitation->getStartedAt() === null) {
            $invitation->markStarted();
            $this->em->flush();
        }

        $sections = [];
        foreach ($this->em->getRepository(QuestionnaireSectionInstance::class)->findBy(['questionnaire' => $questionnaire], ['sortOrder' => 'ASC']) as $s) {
            $sections[] = new SectionIndexDto(
                publishedSectionInstanceId: (int) $s->getId(),
                title: (string) $s->getTitleSnapshot(),
                questionCount: $s->getSection()?->getQuestions()->count() ?? 0,
                order: (int) $s->getSortOrder(),
                repeatItemType: $s->getRepeatSectionItemType(),
                repeatItemId: $s->getRepeatSectionItemId(),
            );
        }

        $sujet = $this->tuteurs->sujetDe($invitation);

        return new InvitationIndexDto(
            questionnaireTitle: (string) $questionnaire->getTitle(),
            invitationStatus: $invitation->getStatus()->value,
            startedAt: $invitation->getStartedAt(),
            modifiable: $this->runtime->estModifiable($invitation),
            submittedAt: $invitation->getSubmittedAt(),
            sections: $sections,
            description: $questionnaire->getDescription(),
            estimatedTime: $questionnaire->getEstimatedTime(),
            startText: $questionnaire->getStartText(),
            endText: $questionnaire->getEndText(),
            contact: $this->contact->pour($questionnaire),
            sujet: $sujet === null ? null : [
                'etudiant' => $sujet->getEtudiant(),
                'tuteur' => $sujet->getTuteur(),
                'semestre' => $sujet->getSemestre()->getLibelle(),
                'departement' => $sujet->getSemestre()->getAnnee()?->getPn()?->getDiplome()?->getDepartement()?->getLibelle(),
                'entreprise' => $sujet->getEntreprise(),
            ],
        );
    }
}
