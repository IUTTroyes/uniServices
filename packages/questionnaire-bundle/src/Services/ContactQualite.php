<?php

namespace QuestionnaireBundle\Services;

use App\Entity\Users\Personnel;
use Doctrine\ORM\EntityManagerInterface;
use QuestionnaireBundle\Entity\Questionnaires\Questionnaire;

/**
 * Personne qu'un répondant peut contacter : le référent qualité du département (configuration des questionnaires), à
 * défaut l'auteur du questionnaire. Seule l'adresse professionnelle est communiquée.
 */
class ContactQualite
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** @return array{nom: string, email: string, referent: bool}|null */
    public function pour(Questionnaire $q): ?array
    {
        $id = QuestionnaireReglages::responsableQualiteId($q->getDepartement());
        $referent = $id === null ? null : $this->em->find(Personnel::class, $id);
        foreach ([$referent, $q->getAuthor()] as $personne) {
            if ($personne instanceof Personnel && $personne->getMailUniv()) {
                return ['nom' => $personne->getDisplay(), 'email' => $personne->getMailUniv(), 'referent' => $personne === $referent];
            }
        }

        return null;
    }
}
