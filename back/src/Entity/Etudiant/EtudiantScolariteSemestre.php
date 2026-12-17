<?php

namespace App\Entity\Etudiant;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use App\ApiDto\EtudiantScolariteSemestre\EtudiantScolariteSemestreDto;
use App\Entity\Structure\StructureGroupe;
use App\Entity\Structure\StructureSemestre;
use App\Filter\EtudiantScolariteSemestreFilter;
use App\Repository\EtudiantScolariteSemestreRepository;
use App\State\Processor\EtudiantScolariteSemestre\SynchroSemestrePreviousProcessor;
use App\State\Provider\EtudiantScolariteSemestre\EtudiantScolariteSemestreProvider;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Doctrine\DBAL\Types\Types;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity(repositoryClass: EtudiantScolariteSemestreRepository::class)]
#[ApiResource(
    operations: [
        new Get(security: "is_granted('CAN_VIEW_SCOL', object)", normalizationContext: ['groups' => ['scolarite-semestre:detail']]),
        new GetCollection(
            uriTemplate: '/manage-groupes/etudiant_scolarite_semestres',
            normalizationContext: ['groups' => ['scolarite-semestre:manage-groupes']],
            provider: EtudiantScolariteSemestreProvider::class,
            output: EtudiantScolariteSemestreDto::class
        ),
        new GetCollection(
            uriTemplate: '/absence/etudiant_scolarite_semestres',
            normalizationContext: ['groups' => ['scolarite-semestre:absence']],
        ),
        new Post(
            uriTemplate: '/manage-groupes/synchro-semestre-previous/etudiant_scolarite_semestres',
            processor: SynchroSemestrePreviousProcessor::class,
            // Pas d'objet lu (read: false) : le processor contrôle CAN_EDIT_SEMESTRE sur le semestre visé.
            security: "is_granted('IS_PERSONNEL')",
            read: false,
            deserialize: false,
            validate: false,
            output: false,
        ),
        new GetCollection(normalizationContext: ['groups' => ['scolarite-semestre:detail', 'semestre:light', 'annee:light', 'groupe:light']]),
        new Patch(normalizationContext: ['groups' => ['scolarite-semestre:write']], security: "is_granted('CAN_EDIT_SCOL', object)", securityPostDenormalize: "is_granted('CAN_EDIT_SCOL', object)"),
    ],
    parameters: [
        'scolarite' => new QueryParameter(filter: EtudiantScolariteSemestreFilter::class),
        'groupe' => new QueryParameter(filter: EtudiantScolariteSemestreFilter::class),
        'semestre' => new QueryParameter(filter: EtudiantScolariteSemestreFilter::class),
        'etudiant' => new QueryParameter(filter: EtudiantScolariteSemestreFilter::class),
        'anneeUniversitaire' => new QueryParameter(filter: EtudiantScolariteSemestreFilter::class),
    ]
)]
class EtudiantScolariteSemestre
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['scolarite-semestre:detail', 'etudiant:read', 'scolarite-semestre:manage-groupes', 'scolarite-semestre:absence', 'scolarite:light', 'scolarite:user'])]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'scolariteSemestre')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[Groups(['scolarite-semestre:detail', 'etudiant:read', 'scolarite-semestre:absence', 'scolarite:light', 'scolarite:user'])]
    private ?StructureSemestre $semestre = null;

    /**
     * Immutable context imported from intranet V3 when no historical PN exists in V4.
     * Null for native V4 scolarities (2026-2027 and later).
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['scolarite-semestre:detail', 'etudiant:read', 'scolarite:light', 'scolarite:user'])]
    private ?array $legacyContext = null;

    /**
     * @var Collection<int, \IntranetBundle\Entity\Etudiant\EtudiantAbsence>
     */
    // Relation inverse déclarée par IntranetBundle (Doctrine\AssociationsNoyauListener) quand le module est actif.
    #[Groups(['scolarite-semestre:absence'])]
    private ?Collection $absence = null;

    /**
     * @var Collection<int, EtudiantNote>
     */
    #[ORM\OneToMany(targetEntity: EtudiantNote::class, mappedBy: 'scolariteSemestre')]
    private Collection $note;

    #[ORM\ManyToOne(inversedBy: 'scolariteSemestre')]
    #[Groups(['scolarite-semestre:manage-groupes', 'scolarite-semestre:absence', 'absence:administration'])]
    private ?EtudiantScolarite $scolarite = null;

    /**
     * @var Collection<int, StructureGroupe>
     */
    #[ORM\ManyToMany(targetEntity: StructureGroupe::class, inversedBy: 'scolariteSemestres')]
    #[Groups(['scolarite-semestre:detail', 'scolarite-semestre:manage-groupes', 'scolarite-semestre:write', 'scolarite-semestre:absence', 'scolarite:light'])]
    private Collection $groupes;

    #[ORM\Column(nullable: true)]
    #[Groups(['scolarite-semestre:detail'])]
    private ?float $moyenne = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['scolarite-semestre:detail'])]
    private ?int $rang = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['scolarite-semestre:detail'])]
    private ?bool $decision = null;

    #[ORM\Column(options: ['default' => 0])]
    #[Groups(['scolarite-semestre:detail', 'scolarite-semestre:absence'])]
    private int $nbAbsences = 0;

    #[ORM\ManyToOne(inversedBy: 'scolariteSemestrePropositions')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[Groups(['scolarite-semestre:detail', 'etudiant:read'])]
    private ?StructureSemestre $proposition = null;

    public function __construct()
    {
        $this->absence = new ArrayCollection();
        $this->note = new ArrayCollection();
        $this->groupes = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSemestre(): ?StructureSemestre
    {
        return $this->semestre;
    }

    public function setSemestre(?StructureSemestre $semestre): static
    {
        $this->semestre = $semestre;

        return $this;
    }

    public function getLegacyContext(): ?array
    {
        return $this->legacyContext;
    }

    public function setLegacyContext(?array $legacyContext): static
    {
        $this->legacyContext = $legacyContext;

        return $this;
    }

    public function getAbsence(): Collection
    {
        return $this->absence ??= new ArrayCollection();
    }

    public function addAbsence(\IntranetBundle\Entity\Etudiant\EtudiantAbsence $absence): static
    {
        if (!$this->getAbsence()->contains($absence)) {
            $this->getAbsence()->add($absence);
            $absence->setScolariteSemestre($this);
        }

        return $this;
    }

    public function removeAbsence(\IntranetBundle\Entity\Etudiant\EtudiantAbsence $absence): static
    {
        if ($this->getAbsence()->removeElement($absence)) {
            if ($absence->getScolariteSemestre() === $this) {
                $absence->setScolariteSemestre(null);
            }
        }

        return $this;
    }

    public function getNote(): Collection
    {
        return $this->note;
    }

    public function addNote(EtudiantNote $note): static
    {
        if (!$this->note->contains($note)) {
            $this->note->add($note);
            $note->setScolariteSemestre($this);
        }

        return $this;
    }

    public function removeNote(EtudiantNote $note): static
    {
        if ($this->note->removeElement($note)) {
            if ($note->getScolariteSemestre() === $this) {
                $note->setScolariteSemestre(null);
            }
        }

        return $this;
    }

    public function getScolarite(): ?EtudiantScolarite
    {
        return $this->scolarite;
    }

    public function setScolarite(?EtudiantScolarite $scolarite): static
    {
        $this->scolarite = $scolarite;

        return $this;
    }

    public function getGroupes(): Collection
    {
        return $this->groupes;
    }

    public function addGroupe(StructureGroupe $groupe): static
    {
        if (!$this->groupes->contains($groupe)) {
            $this->groupes->add($groupe);
        }

        return $this;
    }

    public function removeGroupe(StructureGroupe $groupe): static
    {
        $this->groupes->removeElement($groupe);

        return $this;
    }

    public function getRang(): ?int { return $this->rang; }
    public function setRang(?int $rang): static { $this->rang = $rang; return $this; }

    public function getMoyenne(): ?float
    {
        return $this->moyenne;
    }

    public function setMoyenne(?float $moyenne): void
    {
        $this->moyenne = $moyenne;
    }

    public function getNbAbsences(): int
    {
        return $this->nbAbsences;
    }

    public function setNbAbsences(int $nbAbsences): static
    {
        $this->nbAbsences = $nbAbsences;

        return $this;
    }

    public function getDecision(): ?bool
    {
        return $this->decision;
    }

    public function setDecision(?bool $decision): static
    {
        $this->decision = $decision;

        return $this;
    }

    public function getProposition(): ?StructureSemestre
    {
        return $this->proposition;
    }

    public function setProposition(?StructureSemestre $proposition): void
    {
        $this->proposition = $proposition;
    }
}
