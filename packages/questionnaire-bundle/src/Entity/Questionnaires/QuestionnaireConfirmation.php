<?php

namespace QuestionnaireBundle\Entity\Questionnaires;

use App\Entity\Structure\StructureSemestre;
use App\Entity\Users\Personnel;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Confirmation, par le département, des enseignements d'un semestre à évaluer avant la publication d'une campagne.
 * La proposition (choix de l'équipe au moment de la demande) est conservée pour repérer ce qui a changé ensuite.
 */
#[ORM\Entity]
#[ORM\Table(name: 'questionnaire_confirmation')]
#[ORM\UniqueConstraint(name: 'uniq_questionnaire_confirmation', columns: ['questionnaire_id', 'semestre_id'])]
class QuestionnaireConfirmation
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Questionnaire::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Questionnaire $questionnaire;

    #[ORM\ManyToOne(targetEntity: StructureSemestre::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private StructureSemestre $semestre;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $echeance;

    /** @var list<int> identifiants des enseignements proposés par l'équipe */
    #[ORM\Column(type: Types::JSON)]
    private array $proposition = [];

    /** @var list<int> identifiants des enseignements retenus (vide tant que non confirmé) */
    #[ORM\Column(type: Types::JSON)]
    private array $selection = [];

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $commentaire = null;

    #[ORM\Column]
    private \DateTimeImmutable $demandeeLe;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $relanceeLe = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $confirmeeLe = null;

    #[ORM\ManyToOne(targetEntity: Personnel::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Personnel $confirmeePar = null;

    /** Campagne publiée sans attendre cette confirmation. */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $forceeLe = null;

    #[ORM\ManyToOne(targetEntity: Personnel::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Personnel $forceePar = null;

    /** @param list<int> $proposition */
    public function __construct(Questionnaire $questionnaire, StructureSemestre $semestre, \DateTimeImmutable $echeance, array $proposition)
    {
        $this->questionnaire = $questionnaire;
        $this->semestre = $semestre;
        $this->echeance = $echeance;
        $this->proposition = $proposition;
        $this->demandeeLe = new \DateTimeImmutable();
    }

    /**
     * Nouvelle demande : la confirmation acquise n'est conservée que si la proposition est inchangée.
     *
     * @param list<int> $proposition
     */
    public function redemander(\DateTimeImmutable $echeance, array $proposition): void
    {
        $this->echeance = $echeance;
        if ($proposition !== $this->proposition) {
            $this->proposition = $proposition;
            $this->selection = [];
            $this->confirmeeLe = null;
            $this->confirmeePar = null;
            $this->demandeeLe = new \DateTimeImmutable();
            $this->relanceeLe = null;
        }
    }

    /** @param list<int> $selection */
    public function confirmer(array $selection, ?string $commentaire, Personnel $par): void
    {
        $this->selection = $selection;
        $this->commentaire = $commentaire;
        $this->confirmeeLe = new \DateTimeImmutable();
        $this->confirmeePar = $par;
    }

    public function relancer(): void
    {
        $this->relanceeLe = new \DateTimeImmutable();
    }

    public function forcer(?Personnel $par): void
    {
        $this->forceeLe = new \DateTimeImmutable();
        $this->forceePar = $par;
    }

    public function estConfirmee(): bool
    {
        return $this->confirmeeLe !== null;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getQuestionnaire(): Questionnaire
    {
        return $this->questionnaire;
    }

    public function getSemestre(): StructureSemestre
    {
        return $this->semestre;
    }

    public function getEcheance(): \DateTimeImmutable
    {
        return $this->echeance;
    }

    /** @return list<int> */
    public function getProposition(): array
    {
        return $this->proposition;
    }

    /** @return list<int> */
    public function getSelection(): array
    {
        return $this->selection;
    }

    public function getCommentaire(): ?string
    {
        return $this->commentaire;
    }

    public function getDemandeeLe(): \DateTimeImmutable
    {
        return $this->demandeeLe;
    }

    public function getRelanceeLe(): ?\DateTimeImmutable
    {
        return $this->relanceeLe;
    }

    public function getConfirmeeLe(): ?\DateTimeImmutable
    {
        return $this->confirmeeLe;
    }

    public function getConfirmeePar(): ?Personnel
    {
        return $this->confirmeePar;
    }

    public function getForceeLe(): ?\DateTimeImmutable
    {
        return $this->forceeLe;
    }
}
