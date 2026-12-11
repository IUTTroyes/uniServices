<?php

namespace QuestionnaireBundle\Domain\Questionnaire\Mapping;

use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireQuestion;
use QuestionnaireBundle\ApiDto\Questionnaire\Runtime\ChoiceDto;
use QuestionnaireBundle\ApiDto\Questionnaire\Runtime\QuestionRuntimeDto;
use QuestionnaireBundle\ApiDto\Questionnaire\Runtime\ScaleDto;
use QuestionnaireBundle\ApiDto\Questionnaire\Runtime\VisibilityRuleDto;
use QuestionnaireBundle\Enum\QuestTypeQuestionEnum;

final class QuestionRuntimeMapper
{
    /**
     * Bornes d'une échelle : celles de l'éditeur (opt), bornées et ordonnées.
     *
     * @return array{0: int, 1: int}
     */
    public static function bornesEchelle(QuestionnaireQuestion $q): array
    {
        $opt = $q->getOpt();
        $min = (int) ($opt['min'] ?? 1);
        $max = (int) ($opt['max'] ?? 5);

        return $max > $min ? [$min, $max] : [$min, $min + 4];
    }

    public function map(QuestionnaireQuestion $q, mixed $answerValue, ?iterable $allQuestionsInContext = null): QuestionRuntimeDto
    {
        $config = $q->getChoices();

        $choices = null;
        if (in_array($q->getTypeQuestion(), [QuestTypeQuestionEnum::MultipleChoice, QuestTypeQuestionEnum::SingleChoice, QuestTypeQuestionEnum::Ranking], true)) {
            $choices = [];
            foreach ($config ?? [] as $c) {
                if (!is_array($c) || !isset($c['text'])) continue;
                $choices[] = new ChoiceDto((string) ($c['id'] ?? $c['text']), (string) $c['text'], (string) ($c['value'] ?? $c['text']));
            }
        }

        $opt = $q->getOpt();
        $scale = null;
        if ($q->getTypeQuestion() === QuestTypeQuestionEnum::Scale) {
            // Bornes saisies dans l'éditeur (opt), comme pour les statistiques.
            [$min, $max] = self::bornesEchelle($q);
            $scale = new ScaleDto(min: $min, max: $max, minLabel: $opt['minLabel'] ?? null, maxLabel: $opt['maxLabel'] ?? null);
        }
        $options = match ($q->getTypeQuestion()) {
            QuestTypeQuestionEnum::TextShort, QuestTypeQuestionEnum::TextLong => ['minLength' => $opt['minLength'] ?? null, 'maxLength' => $opt['maxLength'] ?? null],
            QuestTypeQuestionEnum::Matrix => ['rows' => array_values($opt['rows'] ?? []), 'columns' => array_values($opt['columns'] ?? [])],
            default => null,
        };

        $visibility = null;
        $qId = (string) $q->getId();
        $qUuid = $q->getUuid() ? (string) $q->getUuid() : null;

        $searchQuestions = [];
        if ($allQuestionsInContext !== null) {
            foreach ($allQuestionsInContext as $item) {
                if ($item instanceof QuestionnaireQuestion) {
                    $searchQuestions[] = $item;
                }
            }
        }
        if (empty($searchQuestions)) {
            $searchQuestions = [$q];
        }

        $targetedRule = null;
        foreach ($searchQuestions as $sq) {
            $rules = $sq->getConditionalRules();
            if (empty($rules)) {
                continue;
            }

            $ruleList = isset($rules[0]) && is_array($rules[0]) ? $rules : [$rules];
            foreach ($ruleList as $r) {
                if (!is_array($r)) continue;

                $targetIds = $r['targetQuestionIds'] ?? [];
                $isTargeted = false;

                if (!empty($targetIds) && is_array($targetIds)) {
                    foreach ($targetIds as $tid) {
                        $tidStr = (string) $tid;
                        if ($tidStr === $qId || ($qUuid !== null && $tidStr === $qUuid)) {
                            $isTargeted = true;
                            break;
                        }
                    }
                } else {
                    $dep = (string) ($r['dependsOnQuestionId'] ?? $r['dependsOn'] ?? '');
                    if ($dep !== '' && $dep !== $qId && ($qUuid === null || $dep !== $qUuid) && ((string)$sq->getId() === $qId || ($qUuid !== null && (string)$sq->getUuid() === $qUuid))) {
                        $isTargeted = true;
                    }
                }

                if ($isTargeted) {
                    $targetedRule = $r;
                    break 2;
                }
            }
        }

        if ($targetedRule !== null) {
            $conditions = [];
            $logicalOperator = (string) ($targetedRule['logicalOperator'] ?? 'AND');
            $action = (string) ($targetedRule['action'] ?? 'show');

            if (!empty($targetedRule['conditions']) && is_array($targetedRule['conditions'])) {
                foreach ($targetedRule['conditions'] as $cond) {
                    if (!is_array($cond)) continue;
                    $dep = $cond['dependsOnQuestionId'] ?? $cond['dependsOn'] ?? null;
                    if ($dep !== null) {
                        $depStr = (string) $dep;
                        $resolvedId = null;
                        foreach ($searchQuestions as $item) {
                            if ((string)$item->getUuid() === $depStr || (string)$item->getId() === $depStr) {
                                $resolvedId = $item->getId();
                                break;
                            }
                        }
                        $conditions[] = [
                            'dependsOnQuestionId' => $resolvedId ?? (is_numeric($dep) ? (int) $dep : $depStr),
                            'operator' => (string) ($cond['operator'] ?? ''),
                            'value' => $cond['value'] ?? null,
                        ];
                    }
                }
            }

            // Fallback for simple condition rules
            if (empty($conditions)) {
                $dep = $targetedRule['dependsOnQuestionId'] ?? $targetedRule['dependsOn'] ?? null;
                $operator = $targetedRule['operator'] ?? null;
                if ($dep !== null && $operator !== null) {
                    $depStr = (string) $dep;
                    $resolvedId = null;
                    foreach ($searchQuestions as $item) {
                        if ((string)$item->getUuid() === $depStr || (string)$item->getId() === $depStr) {
                            $resolvedId = $item->getId();
                            break;
                        }
                    }
                    $conditions[] = [
                        'dependsOnQuestionId' => $resolvedId ?? (is_numeric($dep) ? (int) $dep : $depStr),
                        'operator' => (string) $operator,
                        'value' => $targetedRule['value'] ?? null,
                    ];
                }
            }

            if (!empty($conditions)) {
                $firstCond = $conditions[0];
                $visibility = new VisibilityRuleDto(
                    dependsOnQuestionId: $firstCond['dependsOnQuestionId'],
                    operator: $firstCond['operator'],
                    value: $firstCond['value'],
                    action: $action,
                    logicalOperator: $logicalOperator,
                    conditions: $conditions
                );
            }
        }

        return new QuestionRuntimeDto(
            questionId: (int) $q->getId(),
            typeQuestion: $q->getTypeQuestion(),
            label: $q->getLabel(),
            required: $q->isObligatoire(),
            answer: $answerValue,
            choices: $choices,
            scale: $scale,
            visibility: $visibility,
            uuid: $q->getUuid() ? (string) $q->getUuid() : null,
            conditionalRules: $q->getConditionalRules(),
            options: $options,
        );
    }
}
