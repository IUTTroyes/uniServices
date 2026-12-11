<?php

namespace QuestionnaireBundle\Tests\Domain;

use PHPUnit\Framework\TestCase;
use QuestionnaireBundle\Domain\Questionnaire\Mapping\QuestionRuntimeMapper;
use QuestionnaireBundle\Domain\Questionnaire\Runtime\ReponseValidator;
use QuestionnaireBundle\Entity\Questionnaires\QuestionnaireQuestion;
use QuestionnaireBundle\Enum\QuestTypeQuestionEnum;

/** Une réponse enregistrée par jeton ne peut contenir que ce que le formulaire permet de saisir. */
final class ReponseValidatorTest extends TestCase
{
    private static function question(QuestTypeQuestionEnum $type, array $opt = [], ?array $choices = null): QuestionnaireQuestion
    {
        return (new QuestionnaireQuestion())->setLabel('Q')->setTypeQuestion($type)->setOpt($opt)->setChoices($choices);
    }

    public function testChoixProposesSeulement(): void
    {
        $q = self::question(QuestTypeQuestionEnum::SingleChoice, [], [['id' => 'a', 'text' => 'Oui'], ['id' => 'b', 'text' => 'Non']]);
        self::assertNull(ReponseValidator::erreur($q, 'Oui'));
        self::assertNull(ReponseValidator::erreur($q, null), 'Effacer une réponse reste possible.');
        self::assertNotNull(ReponseValidator::erreur($q, 'Peut-être'));
        self::assertNotNull(ReponseValidator::erreur($q, ['Oui']));

        $multiple = self::question(QuestTypeQuestionEnum::MultipleChoice, [], [['text' => 'A'], ['text' => 'B']]);
        self::assertNull(ReponseValidator::erreur($multiple, ['A', 'B']));
        self::assertNotNull(ReponseValidator::erreur($multiple, ['A', 'A']), 'Pas de doublon.');
        self::assertNotNull(ReponseValidator::erreur($multiple, ['C']));
    }

    public function testEchelleBorneeParLEditeur(): void
    {
        $q = self::question(QuestTypeQuestionEnum::Scale, ['min' => 0, 'max' => 10]);
        self::assertSame([0, 10], QuestionRuntimeMapper::bornesEchelle($q), 'Une échelle peut commencer à 0.');
        self::assertNull(ReponseValidator::erreur($q, 0));
        self::assertNull(ReponseValidator::erreur($q, 10));
        self::assertNotNull(ReponseValidator::erreur($q, 11));
        self::assertNotNull(ReponseValidator::erreur($q, 4.5));
    }

    public function testTexteEtGrille(): void
    {
        $texte = self::question(QuestTypeQuestionEnum::TextShort, ['maxLength' => 5]);
        self::assertNull(ReponseValidator::erreur($texte, 'éàùçô'), 'Longueur en caractères, pas en octets.');
        self::assertNotNull(ReponseValidator::erreur($texte, 'trop long'));

        $grille = self::question(QuestTypeQuestionEnum::Matrix, ['rows' => ['Accueil', 'Cours'], 'columns' => ['Peu', 'Beaucoup']]);
        self::assertNull(ReponseValidator::erreur($grille, ['Accueil' => 'Peu', 'Cours' => 'Beaucoup']));
        self::assertNotNull(ReponseValidator::erreur($grille, ['Cantine' => 'Peu']));
        self::assertNotNull(ReponseValidator::erreur($grille, ['Accueil' => 'Énormément']));
    }
}
