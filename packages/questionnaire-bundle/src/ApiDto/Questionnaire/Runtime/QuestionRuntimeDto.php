<?php

namespace QuestionnaireBundle\ApiDto\Questionnaire\Runtime;


use QuestionnaireBundle\Enum\QuestTypeQuestionEnum;

final class QuestionRuntimeDto
{
    /** @param list<ChoiceDto>|null $choices */
    public function __construct(
        public int                   $questionId,
        public QuestTypeQuestionEnum $typeQuestion,
        public string                $label,
        public bool                  $required,
        public mixed                 $answer,
        public ?array                $choices = null,
        public ?ScaleDto             $scale = null,
        public ?VisibilityRuleDto    $visibility = null,
        public ?string               $uuid = null,
        public ?array                $conditionalRules = null,
        /** Longueurs des réponses texte, lignes et colonnes d'une grille : {minLength?, maxLength?, rows?, columns?} */
        public ?array                $options = null,
    )
    {
    }
}
