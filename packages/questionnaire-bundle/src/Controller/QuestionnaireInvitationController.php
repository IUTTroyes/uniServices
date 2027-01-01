<?php

namespace QuestionnaireBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use QuestionnaireBundle\Domain\Questionnaire\Publish\PublishQuestionnaireService;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireInvitation;
use QuestionnaireBundle\Enum\QuestStatutEnum;
use QuestionnaireBundle\Security\QuestionnaireResolver;
use QuestionnaireBundle\Security\QuestionnaireVoter;
use QuestionnaireBundle\Services\QuestionnaireMailer;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Invitation de nouveaux participants à un questionnaire publié (envoi des e-mails d'invitation).
 * Corps : {"emails": ["a@exemple.fr", …]} ; les adresses déjà invitées sont ignorées.
 * Le gestionnaire peut aussi obtenir le lien de réponse d'une invitation, pour le transmettre par un autre moyen.
 */
#[\App\AnneeUniversitaire\ContexteAnnuel('ressource', 'Questionnaire explicitement identifié.', \QuestionnaireBundle\Entity\Questionnaires\Questionnaire::class, 'uuid', 'uuid')]
class QuestionnaireInvitationController extends AbstractController
{
    public function __construct(
        private readonly QuestionnaireResolver $questionnaires,
        private readonly PublishQuestionnaireService $publication,
        private readonly EntityManagerInterface $em,
        private readonly QuestionnaireMailer $mailer,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/api/questionnaires/{uuid}/invitations', name: 'api_questionnaire_inviter', methods: ['POST'])]
    public function inviter(string $uuid, Request $request): JsonResponse
    {
        $questionnaire = $this->questionnaires->charger($uuid, QuestionnaireVoter::MANAGE);
        $data = json_decode($request->getContent(), true);
        $emails = is_array($data) && is_array($data['emails'] ?? null) ? $data['emails'] : [];
        if ($emails === []) {
            return new JsonResponse(['error' => 'Aucune adresse e-mail fournie.'], Response::HTTP_BAD_REQUEST);
        }

        return new JsonResponse($this->publication->inviter($questionnaire, $emails), Response::HTTP_CREATED);
    }

    /**
     * Lien de réponse d'une invitation. Il vaut clé d'accès (réponses en cours comprises) : réservé aux gestionnaires,
     * fourni à l'unité, jamais après l'envoi des réponses, et chaque consultation est journalisée.
     */
    #[Route('/api/questionnaires/{uuid}/invitations/{id}/lien', name: 'api_questionnaire_invitation_lien', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function lien(string $uuid, int $id): JsonResponse
    {
        $questionnaire = $this->questionnaires->charger($uuid, QuestionnaireVoter::MANAGE);
        $invitation = $this->em->getRepository(QuestionnaireInvitation::class)->findOneBy(['id' => $id, 'questionnaire' => $questionnaire]);
        if ($invitation === null) {
            return new JsonResponse(['error' => 'Invitation introuvable pour ce questionnaire.'], Response::HTTP_NOT_FOUND);
        }
        if ($questionnaire->getStatus() !== QuestStatutEnum::PUBLISHED) {
            return new JsonResponse(['error' => 'Ce questionnaire n\'est pas ouvert aux réponses.'], Response::HTTP_CONFLICT);
        }
        if ($invitation->isSubmitted()) {
            return new JsonResponse(['error' => 'Cette personne a déjà envoyé ses réponses.'], Response::HTTP_CONFLICT);
        }

        $this->logger->info('Lien de réponse d\'un questionnaire consulté par un gestionnaire.', [
            'questionnaire' => $questionnaire->getId(), 'invitation' => $invitation->getId(), 'par' => $this->getUser()?->getUserIdentifier(),
        ]);

        return new JsonResponse(['lien' => $this->mailer->lienReponse($invitation)]);
    }
}
