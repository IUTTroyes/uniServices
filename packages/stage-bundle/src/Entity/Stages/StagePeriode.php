<?php

namespace StageBundle\Entity\Stages;

use StageBundle\Service\StageDuree;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureSemestre;
use App\Entity\Traits\OldIdTrait;
use StageBundle\Filter\StagePeriodeFilter;
use StageBundle\Repository\Stages\StagePeriodeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Exception\UnexpectedValueException;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use App\Entity\Users\Personnel;
use StageBundle\State\StagePeriodeProcessor;

#[ORM\Entity(repositoryClass: StagePeriodeRepository::class)]
#[ApiFilter(StagePeriodeFilter::class)]
#[ApiResource(
    operations: [
        new Get(normalizationContext: ['groups' => ['stage_periode:read']]),
        new GetCollection(normalizationContext: ['groups' => ['stage_periode:read']]),
        // Gestion réservée au responsable des stages du département de la période (StageAccess::estGestionnaire)
        new Post(securityPostDenormalize: "is_granted('CAN_MANAGE_STAGE_PERIODE', object)", processor: StagePeriodeProcessor::class),
        new Patch(security: "is_granted('CAN_MANAGE_STAGE_PERIODE', object)", securityPostDenormalize: "is_granted('CAN_MANAGE_STAGE_PERIODE', object)"),
        new Delete(security: "is_granted('CAN_MANAGE_STAGE_PERIODE', object)"),
    ],
    parameters: [
        'departement' => new QueryParameter(filter: StagePeriodeFilter::class),
        'anneeUniversitaire' => new QueryParameter(filter: StagePeriodeFilter::class),
        'actif' => new QueryParameter(filter: StagePeriodeFilter::class),
        'annee' => new QueryParameter(filter: StagePeriodeFilter::class),
        'semestre' => new QueryParameter(filter: StagePeriodeFilter::class),
        // geres=1 : seulement les périodes que l'utilisateur gère (cf. StagePeriodeFilter)
        'geres' => new QueryParameter(filter: StagePeriodeFilter::class),
    ]
)]
class StagePeriode
{
    use OldIdTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['stage_periode:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 150)]
    #[Groups(['stage_periode:read'])]
    private ?string $libelle = null;

    #[ORM\ManyToOne]
    #[Groups(['stage_periode:read'])]
    private ?StructureAnneeUniversitaire $anneeUniversitaire = null;

    #[ORM\ManyToOne]
    #[Groups(['stage_periode:read'])]
    private ?StructureSemestre $semestreProgramme = null;

    /** @var Collection<int, StructureSemestre> */
    #[ORM\ManyToMany(targetEntity: StructureSemestre::class)]
    #[Groups(['stage_periode:read'])]
    private Collection $semestresSaisie;

    #[ORM\Column]
    #[Groups(['stage_periode:read'])]
    private ?int $nbSemaines = null;

    #[ORM\Column]
    #[Groups(['stage_periode:read'])]
    private ?int $nbJours = null;

    // Dates facultatives tant que la période est un brouillon (cf. verifierEtat).
    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['stage_periode:read'])]
    private ?\DateTimeInterface $dateDebut = null;

    /** Brouillon : visible seulement de son auteur et du responsable principal (StagePeriodeAccessExtension). */
    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    #[Groups(['stage_periode:read'])]
    private bool $brouillon = false;

    /** Personne qui a créé la période, posée par le serveur (StagePeriodeProcessor). */
    #[ORM\ManyToOne(targetEntity: Personnel::class)]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?Personnel $auteur = null;

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['stage_periode:read'])]
    #[Assert\GreaterThan(propertyPath: 'dateDebut', message: 'La date de fin doit être postérieure à la date de début.')]
    private ?\DateTimeInterface $dateFin = null;

    #[ORM\ManyToOne(targetEntity: \App\Entity\Users\Personnel::class)]
    #[Groups(['stage_periode:read'])]
    private ?\App\Entity\Users\Personnel $responsablePrincipal = null;

    /** @var Collection<int, \App\Entity\Users\Personnel> */
    #[ORM\ManyToMany(targetEntity: \App\Entity\Users\Personnel::class)]
    #[Groups(['stage_periode:read'])]
    private Collection $coResponsables;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => false])]
    #[Groups(['stage_periode:read'])]
    private bool $datesFlexibles = false;

    #[ORM\Column(type: Types::TEXT, nullable: true)] #[Groups(['stage_periode:read'])] private ?string $description = null;
    #[ORM\Column(type: Types::TEXT, nullable: true)] #[Groups(['stage_periode:read'])] private ?string $commentaireLibre = null;
    #[ORM\Column(type: Types::TEXT, nullable: true)] #[Groups(['stage_periode:read'])] private ?string $competencesVisees = null;
    #[ORM\Column(type: Types::TEXT, nullable: true)] #[Groups(['stage_periode:read'])] private ?string $modalitesEvaluationEntreprise = null;
    #[ORM\Column(type: Types::TEXT, nullable: true)] #[Groups(['stage_periode:read'])] private ?string $modalitesEvaluationPedagogique = null;
    #[ORM\Column(type: Types::TEXT, nullable: true)] #[Groups(['stage_periode:read'])] private ?string $modalitesEncadrement = null;
    #[ORM\Column(type: Types::TEXT, nullable: true)] #[Groups(['stage_periode:read'])] private ?string $documentsRendre = null;
    #[ORM\Column(type: Types::JSON, nullable: true)] #[Groups(['stage_periode:read'])] private ?array $consignesFichiers = [];

    /** @var Collection<int, StagePeriodeInterruption> */
    #[ORM\OneToMany(targetEntity: StagePeriodeInterruption::class, mappedBy: 'stagePeriode', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Groups(['stage_periode:read'])]
    #[ApiProperty(readableLink: true, writableLink: true)]
    #[Assert\Valid]
    private Collection $periodesInterruption;

    /** @var Collection<int, StagePeriodeSoutenance> */
    #[ORM\OneToMany(targetEntity: StagePeriodeSoutenance::class, mappedBy: 'stagePeriode', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Groups(['stage_periode:read'])]
    #[ApiProperty(readableLink: true, writableLink: true)]
    #[Assert\Valid]
    private Collection $periodesSoutenance;

    /** @var Collection<int, StageEtudiant> */
    #[ORM\OneToMany(targetEntity: StageEtudiant::class, mappedBy: 'stagePeriode', orphanRemoval: true, cascade: ['remove'])]
    private Collection $stageEtudiants;

    /** @var Collection<int, StageEvaluationCritere> grille d'évaluation par le tuteur en entreprise */
    #[ORM\OneToMany(targetEntity: StageEvaluationCritere::class, mappedBy: 'stagePeriode', cascade: ['remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['ordre' => 'ASC', 'id' => 'ASC'])]
    #[Groups(['stage_periode:read'])]
    private Collection $criteresEvaluation;

    public function __construct() { $this->semestresSaisie = new ArrayCollection(); $this->coResponsables = new ArrayCollection(); $this->periodesInterruption = new ArrayCollection(); $this->periodesSoutenance = new ArrayCollection(); $this->stageEtudiants = new ArrayCollection(); $this->criteresEvaluation = new ArrayCollection(); }
    public function getId(): ?int { return $this->id; }
    public function getLibelle(): ?string { return $this->libelle; }
    public function setLibelle(string $v): static { $this->libelle = $v; return $this; }
    public function getAnneeUniversitaire(): ?StructureAnneeUniversitaire { return $this->anneeUniversitaire; }
    public function setAnneeUniversitaire(?StructureAnneeUniversitaire $v): static { $this->anneeUniversitaire = $v; return $this; }
    public function getSemestreProgramme(): ?StructureSemestre { return $this->semestreProgramme; }
    public function setSemestreProgramme(?StructureSemestre $v): static { $this->semestreProgramme = $v; return $this; }
    public function getSemestresSaisie(): Collection { return $this->semestresSaisie; }
    public function addSemestresSaisie(StructureSemestre $v): static { if (!$this->semestresSaisie->contains($v)) { $this->semestresSaisie->add($v); } return $this; }
    public function removeSemestresSaisie(StructureSemestre $v): static { $this->semestresSaisie->removeElement($v); return $this; }
    public function getNbSemaines(): ?int { return $this->nbSemaines; }
    public function setNbSemaines(int $v): static { $this->nbSemaines = $v; return $this; }
    public function getNbJours(): ?int { return $this->nbJours; }
    public function setNbJours(int $v): static { $this->nbJours = $v; return $this; }
    public function getDateDebut(): ?\DateTimeInterface { return $this->dateDebut; }
    public function setDateDebut(?\DateTimeInterface $v): static { $this->dateDebut = $v; return $this; }
    public function getDateFin(): ?\DateTimeInterface { return $this->dateFin; }
    public function setDateFin(?\DateTimeInterface $v): static { $this->dateFin = $v; return $this; }
    // Noms fournis avec la période : l'écran n'a pas à retrouver ces personnes dans l'annuaire d'un département.
    #[Groups(['stage_periode:read'])]
    public function getResponsablePrincipalNom(): ?string { return self::nomDe($this->responsablePrincipal); }
    /** @return list<string> */
    #[Groups(['stage_periode:read'])]
    public function getCoResponsablesNoms(): array { return array_values(array_map(self::nomDe(...), $this->coResponsables->toArray())); }
    private static function nomDe(?Personnel $p): ?string { return $p === null ? null : trim($p->getPrenom().' '.$p->getNom()); }

    public function isBrouillon(): bool { return $this->brouillon; }
    public function setBrouillon(bool $v): static { $this->brouillon = $v; return $this; }
    public function getAuteur(): ?Personnel { return $this->auteur; }
    // Pas de « setAuteur » : le client ne doit pas pouvoir choisir l'auteur.
    public function definirAuteur(?Personnel $v): static { $this->auteur = $v; return $this; }

    #[Assert\Callback]
    public function verifierEtat(ExecutionContextInterface $contexte): void
    {
        $exiger = static function (string $champ, string $message) use ($contexte): void {
            $contexte->buildViolation($message)->atPath($champ)->addViolation();
        };
        if (!$this->brouillon) {
            if ($this->dateDebut === null) { $exiger('dateDebut', 'La date de début est obligatoire pour publier la période.'); }
            if ($this->dateFin === null) { $exiger('dateFin', 'La date de fin est obligatoire pour publier la période.'); }
            if ($this->dateDebut !== null && $this->dateFin !== null && $this->dateFin >= $this->dateDebut) {
                $jours = StageDuree::joursOuvres($this->dateDebut, $this->dateFin, $this->periodesInterruption);
                $tropCourte = StageDuree::alerteMinimum($jours, $this->nbSemaines ?? 0);
                if ($tropCourte !== null) {
                    $exiger('nbSemaines', $tropCourte);
                }
                // À dates imposées, une période trop longue bloquerait le dépôt de tous les étudiants.
                $tropLongue = StageDuree::alerteMaximum($jours);
                if (!$this->datesFlexibles && $tropLongue !== null) {
                    $exiger('dateFin', $tropLongue.' Raccourcissez la période ou autorisez les dates flexibles.');
                }
            }

            return;
        }
        // Le semestre donne le département, donc les droits sur le brouillon.
        if ($this->semestreProgramme === null) { $exiger('semestreProgramme', 'Un brouillon doit avoir un semestre.'); }
        if (!$this->stageEtudiants->isEmpty()) { $exiger('brouillon', 'Une période qui a déjà des dossiers ne peut pas repasser en brouillon.'); }
    }

    public function getResponsablePrincipal(): ?\App\Entity\Users\Personnel { return $this->responsablePrincipal; }
    public function setResponsablePrincipal(?\App\Entity\Users\Personnel $v): static { $this->responsablePrincipal = $v; return $this; }
    public function getCoResponsables(): Collection { return $this->coResponsables; }
    public function addCoResponsable(\App\Entity\Users\Personnel $v): static { if (!$this->coResponsables->contains($v)) { $this->coResponsables->add($v); } return $this; }
    public function removeCoResponsable(\App\Entity\Users\Personnel $v): static { $this->coResponsables->removeElement($v); return $this; }
    public function isDatesFlexibles(): bool { return $this->datesFlexibles; }
    public function setDatesFlexibles(bool $v): static { $this->datesFlexibles = $v; return $this; }
    public function getDescription(): ?string { return $this->description; }
    public function setDescription(?string $v): static { $this->description = $v; return $this; }
    public function getCommentaireLibre(): ?string { return $this->commentaireLibre; }
    public function setCommentaireLibre(?string $v): static { $this->commentaireLibre = $v; return $this; }
    public function getCompetencesVisees(): ?string { return $this->competencesVisees; }
    public function setCompetencesVisees(?string $v): static { $this->competencesVisees = $v; return $this; }
    public function getModalitesEvaluationEntreprise(): ?string { return $this->modalitesEvaluationEntreprise; }
    public function setModalitesEvaluationEntreprise(?string $v): static { $this->modalitesEvaluationEntreprise = $v; return $this; }
    public function getModalitesEvaluationPedagogique(): ?string { return $this->modalitesEvaluationPedagogique; }
    public function setModalitesEvaluationPedagogique(?string $v): static { $this->modalitesEvaluationPedagogique = $v; return $this; }
    public function getModalitesEncadrement(): ?string { return $this->modalitesEncadrement; }
    public function setModalitesEncadrement(?string $v): static { $this->modalitesEncadrement = $v; return $this; }
    public function getDocumentsRendre(): ?string { return $this->documentsRendre; }
    public function getDocumentRendre(): ?string { return $this->documentsRendre; }
    public function getModaliteEncadrement(): ?string { return $this->modalitesEncadrement; }
    public function getStagePeriodeInterruptions(): Collection { return $this->periodesInterruption; }
    public function getNbEcts(): int { return 0; }
    public function setDocumentsRendre(?string $v): static { $this->documentsRendre = $v; return $this; }
    public function getConsignesFichiers(): ?array { return $this->consignesFichiers; }
    public function setConsignesFichiers(?array $v): static { $this->consignesFichiers = $v; return $this; }
    public function getPeriodesInterruption(): Collection { return $this->periodesInterruption; }
    /** @param iterable<StagePeriodeInterruption> $lignes remplace la liste ; une ligne d'une autre période est refusée */
    public function setPeriodesInterruption(iterable $lignes): static
    {
        $lignes = [...$lignes];
        foreach ($lignes as $ligne) {
            if (!\in_array($ligne->getStagePeriode(), [null, $this], true)) {
                throw new UnexpectedValueException('Cette ligne appartient à une autre période.');
            }
        }
        foreach ($this->periodesInterruption->toArray() as $existante) {
            // La ligne garde sa période : l'orphelin est supprimé, et son année reste connue à l'écriture.
            if (!\in_array($existante, $lignes, true)) { $this->periodesInterruption->removeElement($existante); }
        }
        foreach ($lignes as $ligne) { $this->addPeriodeInterruption($ligne); }

        return $this;
    }
    public function addPeriodeInterruption(StagePeriodeInterruption $v): static { if (!$this->periodesInterruption->contains($v)) { $this->periodesInterruption->add($v); $v->setStagePeriode($this); } return $this; }
    public function removePeriodeInterruption(StagePeriodeInterruption $v): static { if ($this->periodesInterruption->removeElement($v) && $v->getStagePeriode() === $this) { $v->setStagePeriode(null); } return $this; }
    public function getPeriodesSoutenance(): Collection { return $this->periodesSoutenance; }
    /** @param iterable<StagePeriodeSoutenance> $lignes remplace la liste ; une ligne d'une autre période est refusée */
    public function setPeriodesSoutenance(iterable $lignes): static
    {
        $lignes = [...$lignes];
        foreach ($lignes as $ligne) {
            if (!\in_array($ligne->getStagePeriode(), [null, $this], true)) {
                throw new UnexpectedValueException('Cette ligne appartient à une autre période.');
            }
        }
        foreach ($this->periodesSoutenance->toArray() as $existante) {
            // La ligne garde sa période : l'orphelin est supprimé, et son année reste connue à l'écriture.
            if (!\in_array($existante, $lignes, true)) { $this->periodesSoutenance->removeElement($existante); }
        }
        foreach ($lignes as $ligne) { $this->addPeriodeSoutenance($ligne); }

        return $this;
    }
    public function addPeriodeSoutenance(StagePeriodeSoutenance $v): static { if (!$this->periodesSoutenance->contains($v)) { $this->periodesSoutenance->add($v); $v->setStagePeriode($this); } return $this; }
    public function removePeriodeSoutenance(StagePeriodeSoutenance $v): static { if ($this->periodesSoutenance->removeElement($v) && $v->getStagePeriode() === $this) { $v->setStagePeriode(null); } return $this; }
    public function getStageEtudiants(): Collection { return $this->stageEtudiants; }
    /** @return Collection<int, StageEvaluationCritere> */
    public function getCriteresEvaluation(): Collection { return $this->criteresEvaluation; }
    public function addCritereEvaluation(StageEvaluationCritere $c): static { if (!$this->criteresEvaluation->contains($c)) { $this->criteresEvaluation->add($c); $c->setStagePeriode($this); } return $this; }
    public function addStageEtudiant(StageEtudiant $v): static { if (!$this->stageEtudiants->contains($v)) { $this->stageEtudiants->add($v); $v->setStagePeriode($this); } return $this; }
    public function removeStageEtudiant(StageEtudiant $v): static { if ($this->stageEtudiants->removeElement($v) && $v->getStagePeriode() === $this) { $v->setStagePeriode(null); } return $this; }

    #[Groups(['stage_periode:read'])]
    public function getDepartement(): ?StructureDepartement
    {
        return $this->semestreProgramme?->getAnnee()?->getDepartement();
    }

    #[Groups(['stage_periode:read'])]
    public function getOrdreAnnee(): ?int
    {
        return $this->semestreProgramme?->getAnnee()?->getOrdre();
    }
}
