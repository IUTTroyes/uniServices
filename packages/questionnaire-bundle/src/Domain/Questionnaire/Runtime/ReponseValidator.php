<?php

namespace QuestionnaireBundle\Domain\Questionnaire\Runtime;

use QuestionnaireBundle\Domain\Questionnaire\Mapping\QuestionRuntimeMapper;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireQuestion;
use QuestionnaireBundle\Enum\QuestTypeQuestionEnum;

/**
 * Contrôle d'une réponse selon le type de la question, avant enregistrement : un répondant (jeton) ne peut enregistrer
 * qu'une valeur que le formulaire permet de saisir (choix proposés, bornes de l'échelle, lignes et colonnes de la
 * grille, longueur des textes). Une valeur vide (null) efface la réponse.
 */
final class ReponseValidator
{
    /** @return string|null message d'erreur, null si la valeur est acceptée */
    public static function erreur(QuestionnaireQuestion $question, mixed $valeur): ?string
    {
        if ($valeur === null) {
            return null;
        }
        $libelle = sprintf('« %s »', (string) $question->getLabel());
        $opt = $question->getOpt();

        switch ($question->getTypeQuestion()) {
            case QuestTypeQuestionEnum::SingleChoice:
                return \is_string($valeur) && \in_array($valeur, self::choix($question), true) ? null : $libelle.' : choix inconnu.';

            case QuestTypeQuestionEnum::MultipleChoice:
            case QuestTypeQuestionEnum::Ranking:
                if (!\is_array($valeur) || !array_is_list($valeur) || \count($valeur) !== \count(array_unique($valeur, \SORT_REGULAR))) {
                    return $libelle.' : liste de choix attendue.';
                }
                foreach ($valeur as $element) {
                    if (!\is_string($element) || !\in_array($element, self::choix($question), true)) {
                        return $libelle.' : choix inconnu.';
                    }
                }
                return null;

            case QuestTypeQuestionEnum::Scale:
                [$min, $max] = QuestionRuntimeMapper::bornesEchelle($question);
                $entier = \is_int($valeur) ? $valeur : (\is_string($valeur) && preg_match('/^-?\d+$/', $valeur) ? (int) $valeur : null);
                return $entier !== null && $entier >= $min && $entier <= $max ? null : sprintf('%s : valeur entre %d et %d attendue.', $libelle, $min, $max);

            case QuestTypeQuestionEnum::TextShort:
            case QuestTypeQuestionEnum::TextLong:
                if (!\is_string($valeur)) {
                    return $libelle.' : texte attendu.';
                }
                $max = (int) ($opt['maxLength'] ?? 0);
                return $max > 0 && mb_strlen($valeur) > $max ? sprintf('%s : %d caractères au plus.', $libelle, $max) : null;

            case QuestTypeQuestionEnum::Matrix:
                if (!\is_array($valeur) || ($valeur !== [] && array_is_list($valeur))) {
                    return $libelle.' : une réponse par ligne attendue.';
                }
                $lignes = $opt['rows'] ?? [];
                $colonnes = $opt['columns'] ?? [];
                foreach ($valeur as $ligne => $colonne) {
                    if (!\is_string($colonne) || ($lignes !== [] && !\in_array((string) $ligne, $lignes, true)) || ($colonnes !== [] && !\in_array($colonne, $colonnes, true))) {
                        return $libelle.' : ligne ou colonne inconnue.';
                    }
                }
                return null;

            default:
                return null;
        }
    }

    /** @return list<string> textes des choix proposés (le formulaire enregistre le texte du choix) */
    private static function choix(QuestionnaireQuestion $question): array
    {
        $textes = [];
        foreach ($question->getChoices() ?? [] as $choix) {
            if (\is_array($choix) && isset($choix['text'])) {
                $textes[] = (string) $choix['text'];
            }
        }

        return $textes;
    }
}
