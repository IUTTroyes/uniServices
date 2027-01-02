<?php

namespace App\Entity\Structure;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\QueryParameter;
use App\Entity\Apc\ApcReferentiel;
use App\Filter\PnFilter;
use App\Repository\Structure\StructurePnRepository;
use DateTime;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity(repositoryClass: StructurePnRepository::class)]
#[ORM\Table(uniqueConstraints: [
    new ORM\UniqueConstraint(name: 'UNIQ_STRUCTURE_PN_DIPLOME_ANNEE_UNIV', columns: ['diplome_id', 'annee_universitaire_id']),
])]
#[ApiResource(
    operations: [
        new Get(normalizationContext: ['groups' => ['pn:detail']]),
        new GetCollection(normalizationContext: ['groups' => ['pn:detail']]),
        new Delete(security: "is_granted('CAN_DELETE_PN', object)"),
    ],
    parameters: [
        'diplome' => new QueryParameter(filter: PnFilter::class),
        'anneeUniversitaire' => new QueryParameter(filter: PnFilter::class),
    ]
)]
class StructurePn
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['pn:detail', 'maquette:detail', 'pn:light', 'stage_periode:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Groups(['pn:detail', 'maquette:detail', 'pn:light', 'stage_periode:read'])]
    private string $libelle;

    #[ORM\Column]
    #[Groups(['pn:detail', 'maquette:detail'])]
    private int $anneePublication;

    /** Identifiant du parcours dans ORéOF pour cette année (ORéOF duplique les parcours chaque année). */
    #[ORM\Column(nullable: true)]
    #[Groups(['pn:detail', 'maquette:detail'])]
    private ?int $cleOreof = null;

    #[ORM\ManyToOne(inversedBy: 'pns')]
    #[Groups(['pn:detail', 'stage_periode:read', 'semestre:detail', 'annee:detail', 'maquette:detail', 'pn:light'])]
    private ?StructureDiplome $diplome = null;

    #[ORM\ManyToOne(inversedBy: 'pns')]
    #[Groups(['maquette:detail', 'pn:light'])]
    private ?StructureAnneeUniversitaire $anneeUniversitaire = null;

    #[ORM\ManyToOne(inversedBy: 'pn')]
    private ?ApcReferentiel $apcReferentiel = null;

    /**
     * @var Collection<int, StructureAnnee>
     */
    #[ORM\OneToMany(targetEntity: StructureAnnee::class, mappedBy: 'pn', orphanRemoval: true, cascade: ['remove'])]
    #[Groups(['pn:detail', 'maquette:detail', 'diplome:detail'])]
    private Collection $annees;

    public function __construct(StructureDiplome $diplome)
    {
        $this->anneePublication = (int)(new DateTime('now'))->format('Y');
        $this->setDiplome($diplome);
        $this->annees = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLibelle(): ?string
    {
        return $this->libelle;
    }

    public function setLibelle(string $libelle): static
    {
        $this->libelle = $libelle;

        return $this;
    }

    public function getCleOreof(): ?int
    {
        return $this->cleOreof;
    }

    public function setCleOreof(?int $cleOreof): static
    {
        $this->cleOreof = $cleOreof;

        return $this;
    }

    public function getAnneePublication(): ?int
    {
        return $this->anneePublication;
    }

    public function setAnneePublication(int $anneePublication): static
    {
        $this->anneePublication = $anneePublication;

        return $this;
    }

    public function getDiplome(): ?StructureDiplome
    {
        return $this->diplome;
    }

    public function setDiplome(?StructureDiplome $diplome): static
    {
        $this->diplome = $diplome;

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

    public function getApcReferentiel(): ?ApcReferentiel
    {
        return $this->apcReferentiel;
    }

    public function setApcReferentiel(?ApcReferentiel $apcReferentiel): static
    {
        $this->apcReferentiel = $apcReferentiel;

        return $this;
    }

    /**
     * @return Collection<int, StructureAnnee>
     */
    public function getAnnees(): Collection
    {
        return $this->annees;
    }

    public function addAnnee(StructureAnnee $annee): static
    {
        if (!$this->annees->contains($annee)) {
            $this->annees->add($annee);
            $annee->setPn($this);
        }

        return $this;
    }

    public function removeAnnee(StructureAnnee $annee): static
    {
        if ($this->annees->removeElement($annee)) {
            // set the owning side to null (unless already changed)
            if ($annee->getPn() === $this) {
                $annee->setPn(null);
            }
        }

        return $this;
    }

}
