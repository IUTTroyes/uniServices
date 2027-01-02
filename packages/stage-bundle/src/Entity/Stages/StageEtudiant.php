<?php

namespace StageBundle\Entity\Stages;

use StageBundle\Service\StageCompletude;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\QueryParameter;
use App\Entity\Contracts\TimestampableInterface;
use App\Entity\Traits\TimestampableTrait;
use App\Entity\Traits\UuidTrait;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\ValueObject\Adresse;
use StageBundle\Enum\EtatStageEnum;
use StageBundle\Repository\Stages\StageEtudiantRepository;
use StageBundle\State\StageEtudiantProcessor;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Validator\Constraints as Assert;

use ApiPlatform\Metadata\ApiFilter;
use StageBundle\Filter\StageEtudiantFilter;

#[ORM\Entity(repositoryClass: StageEtudiantRepository::class)]
#[ApiFilter(StageEtudiantFilter::class)]
#[ApiResource(
    operations: [
        new Get(security: "is_granted('CAN_VIEW_STAGE', object)", normalizationContext: ['groups' => ['stage_etudiant:read', 'etudiant:light', 'stage_periode:read']]),
        // Liste restreinte aux dossiers visibles par l'utilisateur : StageCollectionAccessExtension
        new GetCollection(normalizationContext: ['groups' => ['stage_etudiant:read', 'etudiant:light', 'stage_periode:read']]),
        new Post(securityPostDenormalize: "is_granted('CAN_EDIT_STAGE', object) and (is_granted('CAN_VALIDATE_STAGE', object) or ((object.getEtatStage().value == 'ETAT_STAGE_AUTORISE' or (is_granted('IS_ETUDIANT') and object.getEtatStage().value == 'ETAT_STAGE_DEPOSE')) and object.getDateValidation() == null))", normalizationContext: ['groups' => ['stage_etudiant:read', 'etudiant:light', 'stage_periode:read']],
            denormalizationContext: ['groups' => ['stage_etudiant:write']],
            processor: StageEtudiantProcessor::class),
        new Patch(security: "is_granted('CAN_EDIT_STAGE', object)", securityPostDenormalize: "is_granted('CAN_EDIT_STAGE', object) and (is_granted('CAN_VALIDATE_STAGE', object) or (object.getStagePeriode() == previous_object.getStagePeriode() and (object.getEtatStage() == previous_object.getEtatStage() or (is_granted('IS_ETUDIANT') and object.getEtatStage().value == 'ETAT_STAGE_DEPOSE')) and object.getDateValidation() == previous_object.getDateValidation()))", normalizationContext: ['groups' => ['stage_etudiant:read', 'etudiant:light', 'stage_periode:read']],
            denormalizationContext: ['groups' => ['stage_etudiant:write']],

            processor: StageEtudiantProcessor::class),
        new Delete(security: "is_granted('CAN_DELETE_STAGE', object)")
    ],
    parameters: [
        'stagePeriode' => new QueryParameter(filter: StageEtudiantFilter::class),
        'tuteurUniversitaire' => new QueryParameter(filter: StageEtudiantFilter::class),
        'etudiant' => new QueryParameter(filter: StageEtudiantFilter::class),
        'anneeUniversitaire' => new QueryParameter(filter: StageEtudiantFilter::class),
        'departement' => new QueryParameter(filter: StageEtudiantFilter::class),
    ]
)]
class StageEtudiant implements TimestampableInterface
{
    use UuidTrait;
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['stage_periode_gestion', 'stage_etudiant:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: StagePeriode::class, inversedBy: 'stageEtudiants')]
    #[Groups(['stage_etudiant:read', 'stage_etudiant:write'])]
    private ?StagePeriode $stagePeriode = null;

    #[ORM\ManyToOne(targetEntity: Etudiant::class)]
    #[Groups(['stage_periode_gestion', 'stage_etudiant:read', 'stage_etudiant:write'])]
    private ?Etudiant $etudiant = null;

    #[ORM\OneToOne(targetEntity: StageContact::class, cascade: ['persist', 'remove'])]
    #[Groups(['stage_periode_gestion', 'stage_entreprise', 'stage_etudiant:read', 'stage_etudiant:write'])]
    private ?StageContact $tuteur = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['stage_periode_gestion', 'stage_entreprise', 'stage_etudiant:read', 'stage_etudiant:write'])]
    private ?string $serviceStageEntreprise = '';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['stage_entreprise', 'stage_etudiant:read', 'stage_etudiant:write'])]
    private ?string $sujetStage = '';

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    // Posé par le serveur (StageEtudiantProcessor / StageRapportController), jamais par le client.
    #[Groups(['stage_etudiant:read'])]
    private ?\DateTimeInterface $dateDepotFormulaire = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    // Posé par le serveur (StageEtudiantProcessor / StageRapportController), jamais par le client.
    #[Groups(['stage_etudiant:read'])]
    private ?\DateTimeInterface $dateValidation = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    // Posé par le serveur (StageEtudiantProcessor / StageRapportController), jamais par le client.
    #[Groups(['stage_etudiant:read'])]
    private ?\DateTimeInterface $dateConventionEnvoyee = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    // Posé par le serveur (StageEtudiantProcessor / StageRapportController), jamais par le client.
    #[Groups(['stage_etudiant:read'])]
    private ?\DateTimeInterface $dateConventionRecu = null;

    #[ORM\Column(type: Types::STRING, length: 50, enumType: EtatStageEnum::class)]
    #[Groups(['stage_etudiant:read', 'stage_etudiant:write'])]
    private EtatStageEnum $etatStage = EtatStageEnum::AUTORISE;

    /** Motif communiqué à l'étudiant quand sa demande est refusée (effacé quand il la redépose). */
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['stage_etudiant:read', 'stage_etudiant:write'])]
    private ?string $motifRefus = null;

    /** Raison de la dispense (stage à l'étranger…), effacée si la dispense est annulée. */
    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    #[Assert\Length(max: 255)]
    #[Groups(['stage_etudiant:read', 'stage_etudiant:write'])]
    private ?string $motifDispense = null;

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['stage_entreprise_administration', 'stage_entreprise', 'stage_periode_gestion', 'stage_etudiant:read', 'stage_etudiant:write'])]
    private ?\DateTimeInterface $dateDebutStage = null;

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['stage_entreprise_administration', 'stage_entreprise', 'stage_periode_gestion', 'stage_etudiant:read', 'stage_etudiant:write'])]
    private ?\DateTimeInterface $dateFinStage = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['stage_etudiant:read', 'stage_etudiant:write'])]
    private ?string $activites = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['stage_etudiant:read', 'stage_etudiant:write'])]
    private ?string $amenagementStage = null;

    #[ORM\Column(type: Types::BOOLEAN)]
    #[Groups(['stage_etudiant:read', 'stage_etudiant:write'])]
    private bool $gratification = false;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    #[Assert\Type(
        type: 'float',
        message: 'La valeur {{ value }} doit être une valeur décimale positive.',
    )]
    #[Groups(['stage_etudiant:read', 'stage_etudiant:write'])]
    private ?float $gratificationMontant = null;

    #[ORM\Column(type: Types::STRING, length: 1, nullable: true)]
    #[Groups(['stage_etudiant:read', 'stage_etudiant:write'])]
    private ?string $gratificationPeriode = 'H';

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['stage_etudiant:read', 'stage_etudiant:write'])]
    private ?string $avantages = null;

    #[ORM\Column(type: Types::FLOAT)]
    #[Assert\Type(
        type: 'float',
        message: 'La valeur {{ value }} doit être une valeur décimale positive.',
    )]
    #[Groups(['stage_etudiant:read', 'stage_etudiant:write'])]
    private float $dureeHebdomadaire = 35.0;

    #[ORM\Column(type: Types::INTEGER)]
    #[Assert\Type(
        type: 'integer',
        message: 'La valeur {{ value }} doit être entière et positive.',
    )]
    // Calculé par le serveur d'après les dates (StageEtudiantProcessor).
    #[Groups(['stage_etudiant:read'])]
    private int $dureeJoursStage = 0;

    #[ORM\ManyToOne(targetEntity: Personnel::class)]
    #[Groups(['stage_periode_gestion', 'stage_etudiant:read', 'stage_etudiant:write'])]
    private ?Personnel $tuteurUniversitaire = null;

    // Pas de cascade « remove » : une entreprise est partagée entre plusieurs dossiers.
    #[ORM\ManyToOne(targetEntity: StageEntreprise::class, inversedBy: 'stageEtudiants', cascade: ['persist'])]
    #[Groups(['stage_entreprise_administration', 'stage_periode_gestion', 'stage_etudiant:read', 'stage_etudiant:write'])]
    private ?StageEntreprise $entreprise = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['stage_etudiant:read', 'stage_etudiant:write'])]
    private ?string $assuranceCompagnie = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['stage_etudiant:read', 'stage_etudiant:write'])]
    private ?string $assuranceNumero = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    // Posé par le serveur (StageEtudiantProcessor / StageRapportController), jamais par le client.
    #[Groups(['stage_etudiant:read'])]
    private ?\DateTimeInterface $dateAutorise = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    // Posé par le serveur (StageEtudiantProcessor / StageRapportController), jamais par le client.
    #[Groups(['stage_etudiant:read'])]
    private ?\DateTimeInterface $dateImprime = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['stage_etudiant:read', 'stage_etudiant:write'])]
    private ?array $adresseStage = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['stage_etudiant:read', 'stage_etudiant:write'])]
    private ?string $periodesInterruptions = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['stage_etudiant:read', 'stage_etudiant:write'])]
    private ?string $commentaireDureeHebdomadaire = null;

    #[ORM\Column(type: Types::FLOAT, nullable: true)]
    #[Groups(['stage_etudiant:read', 'stage_etudiant:write'])]
    private ?float $evaluationNote = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['stage_etudiant:read', 'stage_etudiant:write'])]
    private ?string $evaluationCommentaire = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['stage_etudiant:read', 'stage_etudiant:write'])]
    private ?array $suiviRencontres = [];

    #[ORM\Column(type: Types::BOOLEAN)]
    // Posé par le serveur (StageEtudiantProcessor / StageRapportController), jamais par le client.
    #[Groups(['stage_etudiant:read'])]
    private bool $reportUploaded = false;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    // Posé par le serveur (StageEtudiantProcessor / StageRapportController), jamais par le client.
    #[Groups(['stage_etudiant:read'])]
    private ?string $reportName = null;

    /** Chemin du rapport déposé, relatif au dossier de stockage (jamais exposé). */
    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    private ?string $reportPath = null;

    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['stage_etudiant:read'])]
    private ?\DateTimeInterface $reportDate = null;

    /** Date d'anonymisation (purge des données personnelles, cf. stage:purger) ; null tant que le dossier est actif. */
    #[ORM\Column(type: Types::DATETIME_MUTABLE, nullable: true)]
    private ?\DateTimeInterface $anonymiseLe = null;

    /**
     * @var Collection<int, StageAvenant>
     */
    #[ORM\OneToMany(targetEntity: StageAvenant::class, mappedBy: 'stageEtudiant', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Groups(['stage_etudiant:read'])]
    private Collection $avenants;

    public function __construct(?float $gratificationMontant = null)
    {
        $this->setUuid();
        $this->gratificationMontant = $gratificationMontant;
        $this->avenants = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    /** Brouillon commencé mais pas encore envoyé (affiché au responsable). */
    #[Groups(['stage_etudiant:read'])]
    public function isSaisieCommencee(): bool
    {
        return StageCompletude::saisieCommencee($this);
    }

    /**
     * Ce qu'il reste à renseigner avant l'envoi ; vide une fois la demande déposée.
     *
     * @return list<array{etape: int, champ: string, libelle: string}>
     */
    #[Groups(['stage_etudiant:read'])]
    public function getElementsManquants(): array
    {
        return \in_array($this->etatStage, [EtatStageEnum::AUTORISE, EtatStageEnum::REFUS], true) ? StageCompletude::manques($this) : [];
    }

    #[Assert\Callback]
    public function verifierPeriodePubliee(ExecutionContextInterface $contexte): void
    {
        if ($this->id === null && $this->stagePeriode?->isBrouillon()) {
            $contexte->buildViolation('Cette période est encore un brouillon : publiez-la avant d’y ajouter un dossier.')
                ->atPath('stagePeriode')->addViolation();
        }
    }

    public function getStagePeriode(): ?StagePeriode
    {
        return $this->stagePeriode;
    }

    public function setStagePeriode(?StagePeriode $stagePeriode): self
    {
        $this->stagePeriode = $stagePeriode;

        return $this;
    }

    public function getEtudiant(): ?Etudiant
    {
        return $this->etudiant;
    }

    public function setEtudiant(?Etudiant $etudiant): self
    {
        $this->etudiant = $etudiant;

        return $this;
    }

    public function getTuteur(): ?StageContact
    {
        return $this->tuteur;
    }

    public function setTuteur(?StageContact $tuteur): self
    {
        $this->tuteur = $tuteur;

        return $this;
    }

    public function getServiceStageEntreprise(): ?string
    {
        return $this->serviceStageEntreprise;
    }

    public function setServiceStageEntreprise(?string $serviceStageEntreprise): self
    {
        $this->serviceStageEntreprise = $serviceStageEntreprise;

        return $this;
    }

    public function getSujetStage(): ?string
    {
        return $this->sujetStage;
    }

    public function setSujetStage(?string $sujetStage): self
    {
        $this->sujetStage = $sujetStage;

        return $this;
    }

    public function getDateDepotFormulaire(): ?\DateTimeInterface
    {
        return $this->dateDepotFormulaire;
    }

    public function setDateDepotFormulaire(?\DateTimeInterface $dateDepotFormulaire): self
    {
        $this->dateDepotFormulaire = $dateDepotFormulaire;

        return $this;
    }

    public function getDateValidation(): ?\DateTimeInterface
    {
        return $this->dateValidation;
    }

    public function setDateValidation(?\DateTimeInterface $dateValidation): self
    {
        $this->dateValidation = $dateValidation;

        return $this;
    }

    public function getDateConventionEnvoyee(): ?\DateTimeInterface
    {
        return $this->dateConventionEnvoyee;
    }

    public function setDateConventionEnvoyee(?\DateTimeInterface $dateConventionEnvoyee): self
    {
        $this->dateConventionEnvoyee = $dateConventionEnvoyee;

        return $this;
    }

    public function getDateConventionRecu(): ?\DateTimeInterface
    {
        return $this->dateConventionRecu;
    }

    public function setDateConventionRecu(?\DateTimeInterface $dateConventionRecu): self
    {
        $this->dateConventionRecu = $dateConventionRecu;

        return $this;
    }

    public function getEtatStage(): EtatStageEnum
    {
        return $this->etatStage;
    }

    public function setEtatStage(EtatStageEnum $etatStage): self
    {
        $this->etatStage = $etatStage;

        return $this;
    }

    public function getMotifDispense(): ?string
    {
        return $this->motifDispense;
    }

    public function setMotifDispense(?string $motifDispense): self
    {
        $motifDispense = $motifDispense !== null ? trim($motifDispense) : null;
        $this->motifDispense = $motifDispense !== '' ? $motifDispense : null;

        return $this;
    }

    public function getMotifRefus(): ?string
    {
        return $this->motifRefus;
    }

    public function setMotifRefus(?string $motifRefus): self
    {
        $motifRefus = $motifRefus !== null ? trim($motifRefus) : null;
        $this->motifRefus = $motifRefus !== '' ? $motifRefus : null;

        return $this;
    }

    /**
     * États vers lesquels le dossier peut passer (cf. EtatStageEnum::transitionsPossibles), pour les écrans.
     *
     * @return list<string>
     */
    #[Groups(['stage_etudiant:read'])]
    public function getTransitionsPossibles(): array
    {
        return array_map(static fn (EtatStageEnum $e) => $e->value, $this->etatStage->transitionsPossibles());
    }

    public function getActivites(): ?string
    {
        return $this->activites;
    }

    public function setActivites(?string $activites): self
    {
        $this->activites = $activites;

        return $this;
    }

    public function getAmenagementStage(): ?string
    {
        return $this->amenagementStage;
    }

    public function setAmenagementStage(?string $amenagementStage): self
    {
        $this->amenagementStage = $amenagementStage;

        return $this;
    }

    public function getGratification(): bool
    {
        return $this->gratification;
    }

    public function isGratification(): bool
    {
        return $this->gratification;
    }

    public function setGratification(bool $gratification): self
    {
        $this->gratification = $gratification;

        return $this;
    }

    public function getGratificationMontant(): ?float
    {
        return $this->gratificationMontant;
    }

    public function setGratificationMontant(?float $gratificationMontant): self
    {
        $this->gratificationMontant = $gratificationMontant;

        return $this;
    }

    public function getGratificationPeriode(): ?string
    {
        return $this->gratificationPeriode;
    }

    public function setGratificationPeriode(?string $gratificationPeriode): self
    {
        $this->gratificationPeriode = $gratificationPeriode;

        return $this;
    }

    public function getAvantages(): ?string
    {
        return $this->avantages;
    }

    public function setAvantages(?string $avantages): self
    {
        $this->avantages = $avantages;

        return $this;
    }

    public function getDureeHebdomadaire(): float
    {
        return $this->dureeHebdomadaire;
    }

    public function setDureeHebdomadaire(float $dureeHebdomadaire): self
    {
        $this->dureeHebdomadaire = $dureeHebdomadaire;

        return $this;
    }

    public function getDureeJoursStage(): int
    {
        return $this->dureeJoursStage;
    }

    public function setDureeJoursStage(int $dureeJoursStage): self
    {
        $this->dureeJoursStage = $dureeJoursStage;

        return $this;
    }

    public function getTuteurUniversitaire(): ?Personnel
    {
        return $this->tuteurUniversitaire;
    }

    public function setTuteurUniversitaire(?Personnel $tuteurUniversitaire): self
    {
        $this->tuteurUniversitaire = $tuteurUniversitaire;

        return $this;
    }

    public function getEntreprise(): ?StageEntreprise
    {
        return $this->entreprise;
    }

    public function setEntreprise(?StageEntreprise $entreprise): self
    {
        $this->entreprise = $entreprise;

        return $this;
    }

    public function getDateAutorise(): ?\DateTimeInterface
    {
        return $this->dateAutorise;
    }

    public function setDateAutorise(?\DateTimeInterface $dateAutorise): self
    {
        $this->dateAutorise = $dateAutorise;

        return $this;
    }

    public function getDateImprime(): ?\DateTimeInterface
    {
        return $this->dateImprime;
    }

    public function setDateImprime(?\DateTimeInterface $dateImprime): self
    {
        $this->dateImprime = $dateImprime;

        return $this;
    }

    public function getAdresseStage(): ?Adresse
    {
        if ($this->adresseStage === null) {
            return null;
        }
        return Adresse::fromArray($this->adresseStage);
    }

    public function setAdresseStage(Adresse|array|null $adresseStage): self
    {
        if ($adresseStage instanceof Adresse) {
            $this->adresseStage = $adresseStage->toArray();
        } elseif (is_array($adresseStage)) {
            $this->adresseStage = Adresse::fromArray($adresseStage)?->toArray();
        } else {
            $this->adresseStage = null;
        }

        return $this;
    }

    public function getPeriodesInterruptions(): ?string
    {
        return $this->periodesInterruptions;
    }

    public function setPeriodesInterruptions(?string $periodesInterruptions): self
    {
        $this->periodesInterruptions = $periodesInterruptions;

        return $this;
    }

    public function getCommentaireDureeHebdomadaire(): ?string
    {
        return $this->commentaireDureeHebdomadaire;
    }

    public function setCommentaireDureeHebdomadaire(?string $commentaireDureeHebdomadaire): self
    {
        $this->commentaireDureeHebdomadaire = $commentaireDureeHebdomadaire;

        return $this;
    }

    public function dateDebutStageFr(): string
    {
        return null !== $this->getDateDebutStage() ? $this->getDateDebutStage()->format('d/m/Y') : '-';
    }

    public function getDateDebutStage(): ?\DateTimeInterface
    {
        return $this->dateDebutStage;
    }

    public function setDateDebutStage(?\DateTimeInterface $dateDebutStage): self
    {
        $this->dateDebutStage = $dateDebutStage;

        return $this;
    }

    public function dateFinStageFr(): string
    {
        return null !== $this->getDateFinStage() ? $this->getDateFinStage()->format('d/m/Y') : '-';
    }

    public function getDateFinStage(): ?\DateTimeInterface
    {
        return $this->dateFinStage;
    }

    public function setDateFinStage(?\DateTimeInterface $dateFinStage): self
    {
        $this->dateFinStage = $dateFinStage;

        return $this;
    }

    public function getAssuranceCompagnie(): ?string
    {
        return $this->assuranceCompagnie;
    }

    public function setAssuranceCompagnie(?string $assuranceCompagnie): self
    {
        $this->assuranceCompagnie = $assuranceCompagnie;

        return $this;
    }

    public function getAssuranceNumero(): ?string
    {
        return $this->assuranceNumero;
    }

    public function setAssuranceNumero(?string $assuranceNumero): self
    {
        $this->assuranceNumero = $assuranceNumero;

        return $this;
    }

    public function getEvaluationNote(): ?float
    {
        return $this->evaluationNote;
    }

    public function setEvaluationNote(?float $evaluationNote): self
    {
        $this->evaluationNote = $evaluationNote;

        return $this;
    }

    public function getEvaluationCommentaire(): ?string
    {
        return $this->evaluationCommentaire;
    }

    public function setEvaluationCommentaire(?string $evaluationCommentaire): self
    {
        $this->evaluationCommentaire = $evaluationCommentaire;

        return $this;
    }

    public function getSuiviRencontres(): ?array
    {
        return $this->suiviRencontres;
    }

    public function setSuiviRencontres(?array $suiviRencontres): self
    {
        $this->suiviRencontres = $suiviRencontres;

        return $this;
    }

    /** Dernier jour pour déposer ou modifier le rapport : la plus tardive des sessions de soutenance. */
    #[Groups(['stage_etudiant:read'])]
    public function getRapportDateLimite(): ?\DateTimeInterface
    {
        $limite = null;
        foreach ($this->stagePeriode?->getPeriodesSoutenance() ?? [] as $session) {
            $date = $session->getDateRenduRapport();
            if ($date !== null && ($limite === null || $date > $limite)) {
                $limite = $date;
            }
        }

        return $limite;
    }

    public function getReportUploaded(): bool
    {
        return $this->reportUploaded;
    }

    public function setReportUploaded(bool $reportUploaded): self
    {
        $this->reportUploaded = $reportUploaded;

        return $this;
    }

    public function getReportName(): ?string
    {
        return $this->reportName;
    }

    public function setReportName(?string $reportName): self
    {
        $this->reportName = $reportName;

        return $this;
    }

    public function getReportPath(): ?string
    {
        return $this->reportPath;
    }

    public function getReportDate(): ?\DateTimeInterface
    {
        return $this->reportDate;
    }

    public function getAnonymiseLe(): ?\DateTimeInterface
    {
        return $this->anonymiseLe;
    }

    /**
     * Efface les données personnelles du dossier (étudiant, coordonnées, textes libres, suivi, avenants) et garde ce qui
     * sert aux statistiques : période, entreprise, dates, durée, gratification, statut, note.
     * Le rapport et le tuteur entreprise sont à effacer par l'appelant (fichier sur disque, ligne de contact).
     */
    public function anonymiser(): self
    {
        $this->etudiant = null;
        $this->tuteur = null;
        $this->sujetStage = null;
        $this->activites = null;
        $this->amenagementStage = null;
        $this->avantages = null;
        $this->adresseStage = null;
        $this->assuranceCompagnie = null;
        $this->assuranceNumero = null;
        $this->periodesInterruptions = null;
        $this->commentaireDureeHebdomadaire = null;
        $this->evaluationCommentaire = null;
        $this->suiviRencontres = null;
        $this->motifRefus = null;
        $this->serviceStageEntreprise = null;
        $this->deposerRapport(null, null);
        $this->avenants->clear();
        $this->anonymiseLe = new \DateTime();

        return $this;
    }

    /** Enregistre (ou retire, avec null) le rapport déposé. */
    public function deposerRapport(?string $chemin, ?string $nom): self
    {
        $this->reportPath = $chemin;
        $this->reportName = $chemin !== null ? $nom : null;
        $this->reportUploaded = $chemin !== null;
        $this->reportDate = $chemin !== null ? new \DateTime() : null;

        return $this;
    }

    /**
     * @return Collection<int, StageAvenant>
     */
    public function getAvenants(): Collection
    {
        return $this->avenants;
    }

    public function addAvenant(StageAvenant $avenant): static
    {
        if (!$this->avenants->contains($avenant)) {
            $this->avenants->add($avenant);
            $avenant->setStageEtudiant($this);
        }

        return $this;
    }

    public function removeAvenant(StageAvenant $avenant): static
    {
        if ($this->avenants->removeElement($avenant)) {
            // set the owning side to null (unless already changed)
            if ($avenant->getStageEtudiant() === $this) {
                $avenant->setStageEtudiant(null);
            }
        }

        return $this;
    }
}
