<?php

namespace QuestionnaireBundle\Entity\Questionnaires;

use Doctrine\ORM\Mapping as ORM;

/**
 * « Vous avez dit, nous avons fait » : retour fait aux répondants d'un questionnaire clôturé. Brouillon tant que
 * `publieLe` est vide ; publié, il est lisible par les personnes invitées à répondre.
 */
#[ORM\Entity]
class QuestionnaireRestitution
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    private Questionnaire $questionnaire;

    /** @var list<array{dit: string, fait: string}> */
    #[ORM\Column(type: 'json')]
    private array $points = [];

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $publieLe = null;

    #[ORM\Column]
    private \DateTimeImmutable $modifieLe;

    public function __construct(Questionnaire $questionnaire)
    {
        $this->questionnaire = $questionnaire;
        $this->modifieLe = new \DateTimeImmutable();
    }

    public function getQuestionnaire(): Questionnaire
    {
        return $this->questionnaire;
    }

    /** @return list<array{dit: string, fait: string}> */
    public function getPoints(): array
    {
        return $this->points;
    }

    public function getPublieLe(): ?\DateTimeImmutable
    {
        return $this->publieLe;
    }

    public function getModifieLe(): \DateTimeImmutable
    {
        return $this->modifieLe;
    }

    /** @param list<array{dit: string, fait: string}> $points */
    public function modifier(array $points, bool $publier): void
    {
        $this->points = $points;
        $this->publieLe = $publier ? ($this->publieLe ?? new \DateTimeImmutable()) : null;
        $this->modifieLe = new \DateTimeImmutable();
    }
}
