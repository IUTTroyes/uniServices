<?php

namespace App\Entity\Etudiant;

use ApiPlatform\Doctrine\Orm\Filter\BooleanFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\QueryParameter;
use App\Entity\Structure\StructureAnnee;
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Traits\UuidTrait;
use App\Entity\Users\Etudiant;
use App\Filter\EtudiantScolariteFilter;
use App\Repository\EtudiantScolariteRepository;
use App\State\Provider\Etudiant\EtudiantCountProvider;
use App\State\Provider\Etudiant\EtudiantListeProvider;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity(repositoryClass: EtudiantScolariteRepository::class)]
#[ORM\UniqueConstraint(name: 'UNIQ_SCOLARITE_ETUDIANT_ANNEE', columns: ['etudiant_id', 'annee_universitaire_id'])]
#[ApiResource(
    operations: [
        new Get(security: "is_granted('CAN_VIEW_ETUDIANT_SCOLARITE', object)", normalizationContext: ['groups' => ['scolarite:detail', 'etudiant:light', 'annee:light', 'annee-univ:light']]),
        new GetCollection(normalizationContext: ['groups' => ['scolarite:detail', 'etudiant:light', 'annee:light', 'annee-univ:light']]),
        new GetCollection(
            uriTemplate: '/all/etudiant_scolarites',
            normalizationContext: ['groups' => ['scolarite:all']],
        ),
        new GetCollection(
            uriTemplate: '/user/etudiant_scolarites',
            normalizationContext: ['groups' => ['scolarite:user']],
        ),
        new GetCollection(
            uriTemplate: '/mini/etudiant_scolarites',
            normalizationContext: ['groups' => ['scolarite:light']],
        ),
        new GetCollection(
            uriTemplate: '/liste/etudiant_scolarites',
            security: "is_granted('IS_PERSONNEL')",
            normalizationContext: ['groups' => ['scolarite:liste']],
            provider: EtudiantListeProvider::class
        ),
        new Get(
            uriTemplate: '/count/etudiant_scolarites',
            security: "is_granted('IS_PERSONNEL')",
            paginationEnabled: false,
            provider: EtudiantCountProvider::class,
        ),

    ],
    order: ['etudiant.nom' => 'ASC', 'etudiant.prenom' => 'ASC'],
    parameters: [
        'actif' => new QueryParameter(filter: EtudiantScolariteFilter::class),
        'departement' => new QueryParameter(filter: EtudiantScolariteFilter::class),
        'anneeUniversitaire' => new QueryParameter(filter: EtudiantScolariteFilter::class),
        'etudiant' => new QueryParameter(filter: EtudiantScolariteFilter::class),
        'annee' => new QueryParameter(filter: EtudiantScolariteFilter::class),
        'search' => new QueryParameter(filter: EtudiantScolariteFilter::class),
        'nom' => new QueryParameter(filter: EtudiantScolariteFilter::class),
        'prenom' => new QueryParameter(filter: EtudiantScolariteFilter::class),
        'mailUniv' => new QueryParameter(filter: EtudiantScolariteFilter::class),
        'enFormation' => new QueryParameter(filter: EtudiantScolariteFilter::class),
        'anneeSortie' => new QueryParameter(filter: EtudiantScolariteFilter::class),
        'annee_sortie' => new QueryParameter(filter: EtudiantScolariteFilter::class),
    ]
)]
class EtudiantScolarite
{
    use UuidTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['scolarite:detail', 'scolarite:light', 'scolarite:user'])]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'scolarites')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['scolarite:detail', 'scolarite-semestre:manage-groupes', 'scolarite-semestre:absence', 'absence:administration'])]
    private ?Etudiant $etudiant = null;

    #[ORM\Column]
    #[Groups(['scolarite:detail', 'scolarite:light', 'etudiant:scolarite'])]
    private int $ordre = 1;

    #[ORM\Column]
    #[Groups(['scolarite:detail', 'scolarite-semestre:absence', 'etudiant:scolarite'])]
    private int $nbAbsences = 0;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['scolarite:detail', 'etudiant:scolarite'])]
    private ?string $commentaire = null;

    #[ORM\Column]
    #[Groups(['scolarite:detail', 'scolarite:light'])]
    private bool $public = false;

    /**
     * valeur définie seulement après jury et seulement si diplome !APC
     */
    #[ORM\Column(nullable: true)]
    #[Groups(['scolarite:detail', 'etudiant:scolarite'])]
    private ?float $moyenne = null;

    #[ORM\ManyToOne(inversedBy: 'scolarites')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['scolarite:detail', 'scolarite:light', 'scolarite:user', 'etudiant:scolarite'])]
    private ?StructureAnneeUniversitaire $anneeUniversitaire = null;

    #[ORM\ManyToOne(inversedBy: 'scolarites')]
    #[Groups(['scolarite:detail', 'scolarite:user', 'etudiant:scolarite'])]
    private ?StructureDepartement $departement = null;

    /**
     * @var Collection<int, EtudiantScolariteSemestre>
     */
    #[ORM\OneToMany(targetEntity: EtudiantScolariteSemestre::class, mappedBy: 'scolarite', orphanRemoval: true, cascade: ['remove'])]
    #[Groups(['scolarite:detail', 'etudiant:scolarite', 'scolarite:light', 'scolarite:user'])]
    private Collection $scolariteSemestre;

    #[ORM\Column]
    #[Groups(['scolarite:detail', 'scolarite:light', 'scolarite:user', 'etudiant:scolarite'])]
    private bool $actif = false;

    #[ORM\Column(nullable: true)]
    #[Groups(['scolarite:detail', 'etudiant:scolarite'])]
    private ?bool $decision = null;

    #[ORM\ManyToOne(inversedBy: 'etudiantScolaritesPropositions')]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?StructureAnnee $proposition = null;

    #[ORM\Column]
    #[Groups(groups: ['scolarite:detail', 'scolarite:user'])]
    private array $packages = ["intranet"];

    public function __construct()
    {
        $this->scolariteSemestre = new ArrayCollection();
        $this->setUuid();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEtudiant(): ?Etudiant
    {
        return $this->etudiant;
    }

    public function setEtudiant(?Etudiant $etudiant): static
    {
        $this->etudiant = $etudiant;

        return $this;
    }

    public function getOrdre(): ?int
    {
        return $this->ordre;
    }

    public function setOrdre(int $ordre = 1): static
    {
        $this->ordre = $ordre;

        return $this;
    }

    public function getMoyenne(): ?float
    {
        return $this->moyenne;
    }

    public function setMoyenne(?float $moyenne): static
    {
        $this->moyenne = $moyenne;

        return $this;
    }

    public function getNbAbsences(): ?int
    {
        return $this->nbAbsences;
    }

    public function setNbAbsences(int $nbAbsences = 0): static
    {
        $this->nbAbsences = $nbAbsences;

        return $this;
    }

    public function getCommentaire(): ?string
    {
        return $this->commentaire;
    }

    public function setCommentaire(?string $commentaire): static
    {
        $this->commentaire = $commentaire;

        return $this;
    }

    public function isPublic(): ?bool
    {
        return $this->public;
    }

    public function setPublic(bool $public): static
    {
        $this->public = $public;

        return $this;
    }

    public function getAnneeUniversitaire(): ?StructureAnneeUniversitaire
    {
        return $this->anneeUniversitaire;
    }

    public function setAnneeUniversitaire(?StructureAnneeUniversitaire $anneeUniversitaire): static
    {
        $this->anneeUniversitaire = $anneeUniversitaire;

        return $this;
    }

    public function getDepartement(): ?StructureDepartement
    {
        return $this->departement;
    }

    public function setDepartement(?StructureDepartement $departement): static
    {
        $this->departement = $departement;

        return $this;
    }

    /**
     * @return Collection<int, EtudiantScolariteSemestre>
     */
    public function getScolariteSemestre(): Collection
    {
        return $this->scolariteSemestre;
    }

    public function addScolariteSemestre(EtudiantScolariteSemestre $scolariteSemestre): static
    {
        if (!$this->scolariteSemestre->contains($scolariteSemestre)) {
            $this->scolariteSemestre->add($scolariteSemestre);
            $scolariteSemestre->setScolarite($this);
        }

        return $this;
    }

    public function removeScolariteSemestre(EtudiantScolariteSemestre $scolariteSemestre): static
    {
        if ($this->scolariteSemestre->removeElement($scolariteSemestre)) {
            // set the owning side to null (unless already changed)
            if ($scolariteSemestre->getScolarite() === $this) {
                $scolariteSemestre->setScolarite(null);
            }
        }

        return $this;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): void
    {
        $this->actif = $actif;
    }

    public function getDecision(): ?bool
    {
        return $this->decision;
    }

    public function setDecision(?bool $decision): void
    {
        $this->decision = $decision;
    }

    public function getProposition(): ?StructureAnnee
    {
        return $this->proposition;
    }

    public function setProposition(?StructureAnnee $proposition): static
    {
        $this->proposition = $proposition;

        return $this;
    }

    /**
     * @return array<StructureAnnee>
     */
    #[Groups(['scolarite:detail'])]
    public function getAnnee(): array
    {
        $annees = [];
        foreach ($this->getScolariteSemestre() as $scolariteSemestre) {
            $semestre = $scolariteSemestre->getSemestre();
            if ($semestre !== null) {
                $annee = $semestre->getAnnee();
                if ($annee !== null && !in_array($annee, $annees, true)) {
                    $annees[] = $annee;
                }
            }
        }
        return $annees;
    }

    public function getPackages(): array
    {
        return $this->packages;
    }

    public function setPackages(array $packages): void
    {
        $this->packages = $packages;
    }
}
