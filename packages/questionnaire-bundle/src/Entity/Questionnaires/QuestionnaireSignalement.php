<?php

namespace QuestionnaireBundle\Entity\Questionnaires;

use App\Entity\Users\Personnel;
use Doctrine\ORM\Mapping as ORM;

/**
 * Commentaire signalé (par l'analyse ou à la main) et décision du responsable qualité.
 */
#[ORM\Entity]
class QuestionnaireSignalement
{
    public const A_TRAITER = 'a_traiter';
    public const CONSERVE = 'conserve';
    public const MASQUE = 'masque';
    public const RETIRE = 'retire';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(nullable: false, unique: true, onDelete: 'CASCADE')]
    private QuestionnaireAnswer $answer;

    #[ORM\Column(length: 40)]
    private string $categorie;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $motif;

    /** @var list<string> passages du commentaire mis en cause */
    #[ORM\Column(type: 'json')]
    private array $extraits;

    #[ORM\Column(length: 20)]
    private string $statut = self::A_TRAITER;

    #[ORM\ManyToOne(targetEntity: Personnel::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Personnel $decidePar = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $decideLe = null;

    /** @param list<string> $extraits */
    public function __construct(QuestionnaireAnswer $answer, string $categorie, ?string $motif = null, array $extraits = [])
    {
        $this->answer = $answer;
        $this->categorie = $categorie;
        $this->motif = $motif;
        $this->extraits = $extraits;
    }

    public function getAnswer(): QuestionnaireAnswer
    {
        return $this->answer;
    }

    public function getCategorie(): string
    {
        return $this->categorie;
    }

    public function getMotif(): ?string
    {
        return $this->motif;
    }

    /** @return list<string> */
    public function getExtraits(): array
    {
        return $this->extraits;
    }

    public function getStatut(): string
    {
        return $this->statut;
    }

    public function getDecidePar(): ?Personnel
    {
        return $this->decidePar;
    }

    public function getDecideLe(): ?\DateTimeImmutable
    {
        return $this->decideLe;
    }

    public function decider(string $statut, ?Personnel $par): void
    {
        $this->statut = $statut;
        $this->decidePar = $statut === self::A_TRAITER ? null : $par;
        $this->decideLe = $statut === self::A_TRAITER ? null : new \DateTimeImmutable();
    }
}
