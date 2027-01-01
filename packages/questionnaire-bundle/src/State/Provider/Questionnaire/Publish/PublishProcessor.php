<?php

namespace QuestionnaireBundle\State\Provider\Questionnaire\Publish;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\Users\Personnel;
use Symfony\Bundle\SecurityBundle\Security;
use QuestionnaireBundle\Domain\Questionnaire\Publish\PublishQuestionnaireService;
use QuestionnaireBundle\Entity\Questionnaires\Questionnaire;
use QuestionnaireBundle\Security\QuestionnaireResolver;
use QuestionnaireBundle\Security\QuestionnaireVoter;
use QuestionnaireBundle\ApiDto\Questionnaire\Publish\PublishInputDto;
use QuestionnaireBundle\ApiDto\Questionnaire\Publish\PublishOutputDto;

final class PublishProcessor implements ProcessorInterface
{
    public function __construct(
        private readonly QuestionnaireResolver       $questionnaires,
        private readonly PublishQuestionnaireService $service,
        private readonly Security $security,
    )
    {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): PublishOutputDto
    {
        /** @var PublishInputDto $data */
        $q = $this->questionnaires->charger($uriVariables['questionnaireUuid'] ?? '', QuestionnaireVoter::CAN_PUBLISH_QUESTIONNAIRE);

        $user = $this->security->getUser();
        $result = $this->service->publish($q, $data->recipients, $data->sansConfirmation, $user instanceof Personnel ? $user : null);

        return new PublishOutputDto(
            questionnaireUuid: $q->getUuid(),
            status: $q->getStatus(),
            publishedAt: $result['publishedAt'],
            sectionsCount: $result['sectionsCount'],
            invitationsCount: $result['invitationsCount'],
            emailsCount: $result['emailsCount']
        );
    }
}
