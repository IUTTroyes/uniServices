<?php

namespace QuestionnaireBundle\Entity\Questionnaires;

use App\Entity\Contracts\TimestampableInterface;
use App\Entity\Traits\TimestampableTrait;
use QuestionnaireBundle\Repository\Questionnaires\QuestionnaireReponseRepository;
use Doctrine\ORM\Mapping as ORM;

use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

#[ORM\Entity(repositoryClass: QuestionnaireReponseRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_answer', columns: ['invitation_id', 'section_id', 'question_id'])]
#[ORM\Index(name: 'idx_answer_invitation', columns: ['invitation_id'])]
class QuestionnaireAnswer implements TimestampableInterface
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['invitation:read'])]
    private ?int $id = null;

    // Suppression en base (ON DELETE CASCADE) : les réponses suivent leur invitation, leur section publiée et leur question.
    #[ORM\ManyToOne(inversedBy: 'questionnaireReponses')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?QuestionnaireInvitation $invitation = null;

    #[ORM\ManyToOne(inversedBy: 'answers')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    private ?QuestionnaireSectionInstance $section = null;

    #[ORM\ManyToOne(inversedBy: 'answers')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    #[Groups(['invitation:read'])]
    private ?QuestionnaireQuestion $question = null;

    /** Texte saisi par le répondant : lu par lui seul et, en modération, par le responsable qualité. */
    #[ORM\Column(type: 'json', nullable: true)]
    private mixed $value = null;

    /** Version retenue par la modération à la place de la saisie ('' = commentaire retiré des résultats). */
    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $valeurMasquee = null;

    /** Dernière analyse du commentaire (null = à analyser). */
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $analyseLe = null;

    public function __construct(QuestionnaireInvitation $inv, QuestionnaireSectionInstance $psi, QuestionnaireQuestion $qt, mixed $value)
    {
        $this->invitation = $inv;
        $this->section = $psi;
        $this->question = $qt;
        $this->value = $value;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getInvitation(): ?QuestionnaireInvitation
    {
        return $this->invitation;
    }

    public function setInvitation(?QuestionnaireInvitation $invitation): static
    {
        $this->invitation = $invitation;

        return $this;
    }

    public function getSection(): ?QuestionnaireSectionInstance
    {
        return $this->section;
    }

    public function setSection(?QuestionnaireSectionInstance $section): static
    {
        $this->section = $section;

        return $this;
    }

    public function getQuestion(): ?QuestionnaireQuestion
    {
        return $this->question;
    }

    public function setQuestion(?QuestionnaireQuestion $question): static
    {
        $this->question = $question;

        return $this;
    }

    public function getValue(): mixed
    {
        return $this->value;
    }

    /** Valeur montrée dans les résultats, exports et listes de réponses : la version modérée si elle existe. */
    #[Groups(['invitation:read'])]
    #[SerializedName('value')]
    public function getValeurPubliee(): mixed
    {
        return $this->valeurMasquee ?? $this->value;
    }

    public function getValeurMasquee(): ?string
    {
        return $this->valeurMasquee;
    }

    public function masquer(?string $valeur): void
    {
        $this->valeurMasquee = $valeur;
    }

    public function getAnalyseLe(): ?\DateTimeImmutable
    {
        return $this->analyseLe;
    }

    public function marquerAnalysee(): void
    {
        $this->analyseLe = new \DateTimeImmutable();
    }

    public function setValue(mixed $value): static
    {
        // Un texte modifié doit être analysé à nouveau.
        if ($value !== $this->value) {
            $this->valeurMasquee = null;
            $this->analyseLe = null;
        }
        $this->value = $value;

        return $this;
    }
}
