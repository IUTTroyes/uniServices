<?php

namespace QuestionnaireBundle\ApiDto\Questionnaire\Runtime;

final class SectionRuntimeDto
{
    /** @param list<QuestionRuntimeDto> $questions */
    public function __construct(
        public string  $questionnaireTitle,
        public int     $publishedSectionInstanceId,
        public string  $title,
        public ?string $repeatItemType,
        public ?string $repeatItemId,
        public array   $questions,
        /** Réponses proposées d'après le précédent envoi du même tuteur : à vérifier avant d'enregistrer. */
        public bool    $prerempli = false,
    )
    {
    }
}
