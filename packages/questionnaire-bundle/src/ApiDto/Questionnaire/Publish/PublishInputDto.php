<?php

namespace QuestionnaireBundle\ApiDto\Questionnaire\Publish;

final class PublishInputDto
{
    /** @var list<string> */
    public array $recipients = []; // emails

    /** Publier sans attendre la confirmation des matières (choix tracé). */
    public bool $sansConfirmation = false;
}
