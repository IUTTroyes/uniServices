<?php

namespace QuestionnaireBundle\Entity\Questionnaires;

use App\Entity\Contracts\TimestampableInterface;
use QuestionnaireBundle\Enum\QuestInvitationStatusEnum;
use QuestionnaireBundle\Repository\Questionnaires\QuestionnaireInvitationRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiFilter;
use QuestionnaireBundle\State\Provider\Questionnaire\QuestionnaireInvitationProvider;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;

#[ORM\Entity(repositoryClass: QuestionnaireInvitationRepository::class)]
#[ORM\Index(name: 'idx_invitation_token', columns: ['token'])]
#[ORM\Index(name: 'idx_invitation_questionnaire', columns: ['questionnaire_id'])]
#[ApiResource(
    operations: [
        new Get(
            security: "is_granted('CAN_EDIT_QUESTIONNAIRE', object.getQuestionnaire())",
            normalizationContext: ['groups' => ['invitation:read']],
            provider: QuestionnaireInvitationProvider::class,
        ),
        // Accès défini par les règles locales ; invitations filtrées par QuestionnaireCollectionAccessExtension.
        // Gestion des invitations : personnels seulement, liste filtrée par QuestionnaireCollectionAccessExtension.
        new GetCollection(
            security: "is_granted('IS_PERSONNEL')",
            normalizationContext: ['groups' => ['invitation:read']],
            provider: QuestionnaireInvitationProvider::class,
        ),
    ],
    normalizationContext: ['groups' => ['invitation:read']],
)]
#[ApiFilter(SearchFilter::class, properties: ['questionnaire' => 'exact', 'questionnaire.uuid' => 'exact', 'status' => 'exact'])]
class QuestionnaireInvitation implements TimestampableInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['invitation:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'invitations')]
    #[Groups(['invitation:read'])]
    private ?Questionnaire $questionnaire = null;

    /** Clé d'accès du répondant : jamais exposée par l'API de gestion. */
    #[ORM\Column(length: 64, unique: true)]
    private string $token;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['invitation:read'])]
    private ?string $email = null;

    /** Nom complet (« Prénom Nom ») du participant résolu côté serveur lors de la lecture API, si un compte correspond à l'e-mail. */
    #[Groups(['invitation:read'])]
    private ?string $participantName = null;

    #[ORM\Column(nullable: true, enumType: QuestInvitationStatusEnum::class)]
    #[Groups(['invitation:read'])]
    private ?QuestInvitationStatusEnum $status = QuestInvitationStatusEnum::PENDING;

    #[ORM\Column]
    #[Groups(['invitation:read'])]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    private ?\DateTimeImmutable $updatedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $submittedAt = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['invitation:read'])]
    private ?\DateTimeImmutable $remindedAt = null;

    #[ORM\Column(options: ['default' => 0])]
    #[Groups(['invitation:read'])]
    private int $remindersCount = 0;

    /**
     * @var array<int, array{id: string, sentAt: string, subject?: string, message?: string, type?: string}>|null
     */
    #[ORM\Column(type: 'json', nullable: true)]
    #[Groups(['invitation:read'])]
    private ?array $remindersHistory = [];

    /**
     * @var Collection<int, QuestionnaireAnswer>
     */
    #[ORM\OneToMany(targetEntity: QuestionnaireAnswer::class, mappedBy: 'invitation')]
    private Collection $questionnaireReponses;

    public function __construct(
        Questionnaire $q, string $token, ?string $email = null
    )
    {
        $this->questionnaireReponses = new ArrayCollection();
        $this->questionnaire = $q;
        $this->token = $token;
        $this->email = $email;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getQuestionnaire(): ?Questionnaire
    {
        return $this->questionnaire;
    }

    public function setQuestionnaire(?Questionnaire $questionnaire): static
    {
        $this->questionnaire = $questionnaire;

        return $this;
    }

    public function getToken(): ?string
    {
        return $this->token;
    }

    public function setToken(string $token): static
    {
        $this->token = $token;

        return $this;
    }

    public function getStatus(): ?QuestInvitationStatusEnum
    {
        return $this->status;
    }

    public function setStatus(QuestInvitationStatusEnum $status): static
    {
        $this->status = $status;

        return $this;
    }

    public function getCreatedAt(): ?\DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $createdAt): void
    {
        $this->createdAt = $createdAt;
    }

    public function getUpdatedAt(): ?\DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(\DateTimeImmutable $updatedAt): void
    {
        $this->updatedAt = $updatedAt;
    }

    public function getStartedAt(): ?\DateTimeImmutable
    {
        return $this->startedAt;
    }

    public function setStartedAt(?\DateTimeImmutable $startedAt): static
    {
        $this->startedAt = $startedAt;

        return $this;
    }

    public function getSubmittedAt(): ?\DateTimeImmutable
    {
        return $this->submittedAt;
    }

    public function setSubmittedAt(?\DateTimeImmutable $submittedAt): static
    {
        $this->submittedAt = $submittedAt;

        return $this;
    }

    /** Posé à la lecture par l'API : résultats non publiés et lecteur autre que le référent qualité. */
    private bool $reponsesMasquees = false;

    public function masquerReponses(): void
    {
        $this->reponsesMasquees = true;
    }

    #[Groups(['invitation:read'])]
    #[SerializedName('reponsesMasquees')]
    public function getReponsesMasquees(): bool
    {
        return $this->reponsesMasquees;
    }

    /** Avancement : nombre de réponses, sans leur contenu (jamais pour un questionnaire anonyme). */
    #[Groups(['invitation:read'])]
    #[SerializedName('nbReponses')]
    public function getNbReponses(): int
    {
        return $this->questionnaire?->estAnonyme() === false ? $this->questionnaireReponses->count() : 0;
    }

    /**
     * Anonyme : le statut reste (relances), mais pas l'heure de la réponse, qui permettrait de la rapprocher des
     * résultats.
     */
    #[Groups(['invitation:read'])]
    #[SerializedName('updatedAt')]
    public function getDateMajVisible(): ?\DateTimeImmutable
    {
        return $this->questionnaire?->estAnonyme() === false ? $this->updatedAt : null;
    }

    #[Groups(['invitation:read'])]
    #[SerializedName('startedAt')]
    public function getDateDebutVisible(): ?\DateTimeImmutable
    {
        return $this->questionnaire?->estAnonyme() === false ? $this->startedAt : null;
    }

    #[Groups(['invitation:read'])]
    #[SerializedName('submittedAt')]
    public function getDateEnvoiVisible(): ?\DateTimeImmutable
    {
        return $this->questionnaire?->estAnonyme() === false ? $this->submittedAt : null;
    }

    /**
     * Réponses exposées à l'équipe qui gère le questionnaire : aucune si le questionnaire est anonyme
     * (seuls le statut et les relances restent visibles ; les réponses ne se lisent qu'en statistiques agrégées).
     *
     * @return list<QuestionnaireAnswer>
     */
    #[Groups(['invitation:read'])]
    #[SerializedName('questionnaireReponses')]
    public function getReponsesVisibles(): array
    {
        if ($this->reponsesMasquees || $this->questionnaire === null || $this->questionnaire->estAnonyme()) {
            return [];
        }

        return array_values($this->questionnaireReponses->toArray());
    }

    /**
     * @return Collection<int, QuestionnaireAnswer>
     */
    public function getQuestionnaireReponses(): Collection
    {
        return $this->questionnaireReponses;
    }

    public function addQuestionnaireReponse(QuestionnaireAnswer $questionnaireReponse): static
    {
        if (!$this->questionnaireReponses->contains($questionnaireReponse)) {
            $this->questionnaireReponses->add($questionnaireReponse);
            $questionnaireReponse->setInvitation($this);
        }

        return $this;
    }

    public function removeQuestionnaireReponse(QuestionnaireAnswer $questionnaireReponse): static
    {
        if ($this->questionnaireReponses->removeElement($questionnaireReponse)) {
            // set the owning side to null (unless already changed)
            if ($questionnaireReponse->getInvitation() === $this) {
                $questionnaireReponse->setInvitation(null);
            }
        }

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): static
    {
        $this->email = $email;
        return $this;
    }

    public function getParticipantName(): ?string
    {
        return $this->participantName;
    }

    public function setParticipantName(?string $participantName): static
    {
        $this->participantName = $participantName;

        return $this;
    }

    /**
     * Purge : l'invitation ne désigne plus personne (adresse, historique des relances) et son lien ne fonctionne plus ;
     * seuls le statut et les dates restent pour les taux de participation.
     */
    public function anonymiser(): void
    {
        $this->email = null;
        $this->participantName = null;
        $this->token = bin2hex(random_bytes(32));
        $this->remindersHistory = [];
    }

    public function markStarted(): void
    {
        if ($this->status === QuestInvitationStatusEnum::PENDING) {
            $this->status = QuestInvitationStatusEnum::STARTED;
            $this->startedAt = new \DateTimeImmutable();
        }
    }

    public function markSubmitted(): void
    {
        $this->status = QuestInvitationStatusEnum::SUBMITTED;
        $this->submittedAt = new \DateTimeImmutable();
    }

    public function isSubmitted(): bool { return $this->status === QuestInvitationStatusEnum::SUBMITTED; }

    public function getRemindedAt(): ?\DateTimeImmutable
    {
        return $this->remindedAt;
    }

    public function setRemindedAt(?\DateTimeImmutable $remindedAt): static
    {
        $this->remindedAt = $remindedAt;
        return $this;
    }

    public function getRemindersCount(): int
    {
        return $this->remindersCount;
    }

    public function setRemindersCount(int $remindersCount): static
    {
        $this->remindersCount = $remindersCount;
        return $this;
    }

    public function incrementRemindersCount(): static
    {
        return $this->addReminder(
            subject: 'Rappel automatique de questionnaire',
            type: 'automatic'
        );
    }

    /**
     * @return array<int, array{id: string, sentAt: string, subject?: string, message?: string, type?: string}>
     */
    public function getRemindersHistory(): array
    {
        return $this->remindersHistory ?? [];
    }

    /**
     * @param array<int, array{id: string, sentAt: string, subject?: string, message?: string, type?: string}>|null $remindersHistory
     */
    public function setRemindersHistory(?array $remindersHistory): static
    {
        $this->remindersHistory = $remindersHistory ?? [];
        return $this;
    }

    public function addReminder(string $subject, ?string $message = null, string $type = 'manual'): static
    {
        $history = $this->remindersHistory ?? [];
        $history[] = [
            'id' => bin2hex(random_bytes(8)),
            'sentAt' => (new \DateTimeImmutable())->format(\DateTimeInterface::ATOM),
            'subject' => $subject,
            'message' => $message,
            'type' => $type,
        ];
        $this->remindersHistory = $history;
        $this->remindersCount = count($history);
        $this->remindedAt = new \DateTimeImmutable();

        return $this;
    }
}
