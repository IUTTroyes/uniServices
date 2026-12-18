<?php

namespace QuestionnaireBundle\Entity\Questionnaires;

use App\Extension\DepartementFacultatifInterface;
use App\Extension\HorsAnneeInterface;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Entity\Traits\OptionTrait;
use QuestionnaireBundle\Enum\QuestTypeQuestionEnum;
use QuestionnaireBundle\Repository\Questionnaires\QuestionnaireQuestionRepository;
use QuestionnaireBundle\State\QuestionnaireStructureProcessor;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: QuestionnaireQuestionRepository::class)]
#[ApiResource(
    uriTemplate: '/questionnaire_sections/{questionnaireSectionId}/questionnaire_questions',
    operations: [
        // Personnels seulement ; questions des seuls questionnaires visibles (QuestionnaireCollectionAccessExtension).
        new GetCollection(security: "is_granted('IS_PERSONNEL')"),
        // La section parente (URL) et le droit de gérer le questionnaire sont contrôlés par le processeur.
        new Post(security: "is_granted('IS_PERSONNEL')", read: false,  processor: QuestionnaireStructureProcessor::class),
    ],
    uriVariables: [
        'questionnaireSectionId' => new Link(toProperty: 'section', fromClass: QuestionnaireSection::class),
    ]
)]
#[ApiResource(
    operations: [
        new Patch(security: "is_granted('CAN_EDIT_QUESTION', object)", securityPostDenormalize: "is_granted('CAN_EDIT_QUESTION', object)", processor: QuestionnaireStructureProcessor::class),
        new Delete(security: "is_granted('CAN_DELETE_QUESTION', object)", processor: QuestionnaireStructureProcessor::class),
    ]
)]
#[ORM\Index(name: 'idx_question_section_ordre', columns: ['section_id', 'sort_order'])]
class QuestionnaireQuestion implements HorsAnneeInterface, DepartementFacultatifInterface
{
    use OptionTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['questionnaire_section:read', 'invitation:read'])]
    #[ApiProperty(identifier: false)]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Groups(['questionnaire_section:read', 'invitation:read'])]
    private ?string $label = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['questionnaire_section:read'])]
    private ?string $help = null;

    #[ORM\Column(nullable: true, enumType: QuestTypeQuestionEnum::class)]
    #[Groups(['questionnaire_section:read', 'invitation:read'])]
    private ?QuestTypeQuestionEnum $typeQuestion = null;

    #[ORM\Column]
    #[Groups(['questionnaire_section:read'])]
    private ?bool $required = true;

    #[ORM\Column]
    #[Groups(['questionnaire_section:read'])]
    private ?int $sortOrder = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['questionnaire_section:read'])]
    private ?array $choices = null;

    #[ORM\ManyToOne(inversedBy: 'questions')]
    private ?QuestionnaireSection $section = null;

    #[ORM\Column(type: UuidType::NAME)]
    #[ApiProperty(identifier: true)]
    #[Groups(['questionnaire_section:read'])]
    private Uuid $uuid;

    #[ORM\Column(nullable: true)]
    #[Groups(['questionnaire_section:read'])]
    private ?array $conditionalRules = null;

    /** Question d'origine (UUID de la première version) : même question d'une campagne à l'autre, pour comparer. */
    #[ORM\Column(length: 36, nullable: true)]
    private ?string $origine = null;

    /**
     * @var Collection<int, QuestionnaireAnswer>
     */
    #[ORM\OneToMany(targetEntity: QuestionnaireAnswer::class, mappedBy: 'question')]
    private Collection $answers;

    public function getOrigine(): ?string
    {
        return $this->origine;
    }

    public function setOrigine(?string $origine): static
    {
        $this->origine = $origine;

        return $this;
    }

    /** Clé de comparaison : la question d'origine, ou celle-ci si elle n'a pas été dupliquée. */
    public function cleComparaison(): string
    {
        return $this->origine ?? (string) $this->uuid;
    }

    public function getUuidString(): string
    {
        return (string)$this->getUuid();
    }

    public function getUuid(): ?Uuid
    {
        return $this->uuid;
    }

    public function setUuid(Uuid $uuid): void
    {
        $this->uuid = $uuid;
    }

    public function __construct()
    {
        $this->setOpt([]);
        $this->uuid = Uuid::v4(); // Génère un nouvel UUID à chaque création
        $this->answers = new ArrayCollection();
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        // Échelle (min, max), longueur des réponses texte, lignes et colonnes d'une grille.
        $resolver->setDefaults([
            'min' => 1,
            'max' => 5,
            'minLength' => 1,
            'maxLength' => 255,
            'rows' => [],
            'columns' => [],
        ]);

        $resolver->setAllowedTypes('min', 'int');
        $resolver->setAllowedTypes('max', 'int');
        $resolver->setAllowedTypes('minLength', 'int');
        $resolver->setAllowedTypes('maxLength', 'int');
        $resolver->setAllowedTypes('rows', 'string[]');
        $resolver->setAllowedTypes('columns', 'string[]');
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function setLabel(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    public function getHelp(): ?string
    {
        return $this->help;
    }

    public function setHelp(?string $help): static
    {
        $this->help = $help;

        return $this;
    }

    public function getTypeQuestion(): ?QuestTypeQuestionEnum
    {
        return $this->typeQuestion;
    }

    public function setTypeQuestion(?QuestTypeQuestionEnum $typeQuestion): static
    {
        $this->typeQuestion = $typeQuestion;

        return $this;
    }

    public function isObligatoire(): ?bool
    {
        return $this->required;
    }

    public function setRequired(bool $required): static
    {
        $this->required = $required;

        return $this;
    }

    public function getSortOrder(): ?int
    {
        return $this->sortOrder;
    }

    public function setSortOrder(int $sortOrder): static
    {
        $this->sortOrder = $sortOrder;

        return $this;
    }

    public function getChoices(): ?array
    {
        return $this->choices ?? [];
    }

    public function setChoices(?array $choices): static
    {
        $this->choices = $choices;

        return $this;
    }

    public function getSection(): ?QuestionnaireSection
    {
        return $this->section;
    }

    public function setSection(?QuestionnaireSection $section): static
    {
        $this->section = $section;

        return $this;
    }

    public function getConditionalRules(): ?array
    {
        return $this->conditionalRules ?? [];
    }

    public function setConditionalRules(?array $conditionalRules): static
    {
        $this->conditionalRules = $conditionalRules;

        return $this;
    }

    /**
     * @return Collection<int, QuestionnaireAnswer>
     */
    public function getAnswers(): Collection
    {
        return $this->answers;
    }

    public function addQuestionnaireReponse(QuestionnaireAnswer $questionnaireReponse): static
    {
        if (!$this->answers->contains($questionnaireReponse)) {
            $this->answers->add($questionnaireReponse);
            $questionnaireReponse->setQuestion($this);
        }

        return $this;
    }

    public function removeQuestionnaireReponse(QuestionnaireAnswer $questionnaireReponse): static
    {
        if ($this->answers->removeElement($questionnaireReponse)) {
            // set the owning side to null (unless already changed)
            if ($questionnaireReponse->getQuestion() === $this) {
                $questionnaireReponse->setQuestion(null);
            }
        }

        return $this;
    }

    public function estHorsAnnee(): bool
    {
        return $this->getSection()?->getQuestionnaire()?->isEstModele() ?? false;
    }
}
