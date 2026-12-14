<?php

namespace App\Entity\Structure;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\Metadata\Post;
use App\Entity\Apc\ApcReferentiel;
use App\Entity\DepartementActualite;
use App\Entity\Etudiant\EtudiantScolarite;
use App\Entity\Contracts\TimestampableInterface;
use App\Entity\Traits\TimestampableTrait;
use App\Entity\Traits\OldIdTrait;
use App\Entity\Traits\OptionTrait;
use App\Entity\Traits\UuidTrait;
use App\Filter\DepartementFilter;
use App\Repository\Structure\StructureDepartementRepository;
use App\State\Processor\Structure\StructureDeleteProcessor;
use App\State\Processor\Structure\StructureWriteProcessor;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: StructureDepartementRepository::class)]
#[ApiResource(
    operations: [
        new GetCollection(
            normalizationContext: ['groups' => ['departement:read']],
            paginationEnabled: false
        ),
        new GetCollection(
            uriTemplate: '/administration/structure_departements',
            normalizationContext: ['groups' => ['departement:administration']],
        ),
        new Get(normalizationContext: ['groups' => ['departement:read']]),
        // Création, libellé, statut et suppression relèvent de la configuration de l'établissement (super administrateur ou ROLE_ETAB_ADMIN de cet établissement).
        new Post(
            normalizationContext: ['groups' => ['departement:administration']],
            denormalizationContext: ['groups' => ['departement:write']],
            security: "is_granted('CONFIGURATION_ACCES')",
            securityPostDenormalize: "is_granted('ETABLISSEMENT_CONFIGURER', object.getEtablissement())",
            processor: StructureWriteProcessor::class
        ),
        new Patch(
            normalizationContext: ['groups' => ['departement:administration']],
            denormalizationContext: ['groups' => ['departement:write']],
            security: "is_granted('CAN_EDIT_DEPARTEMENT', object) or is_granted('ETABLISSEMENT_CONFIGURER', object.getEtablissement())", securityPostDenormalize: "is_granted('CAN_EDIT_DEPARTEMENT', object) or is_granted('ETABLISSEMENT_CONFIGURER', object.getEtablissement())",
            processor: StructureWriteProcessor::class
        ),
        new Delete(security: "is_granted('ETABLISSEMENT_CONFIGURER', object.getEtablissement())", processor: StructureDeleteProcessor::class),
    ],
    parameters: [
        'personnel' => new QueryParameter(filter: DepartementFilter::class),
        'actif' => new QueryParameter(filter: DepartementFilter::class),
    ]
)]
#[UniqueEntity(fields: ['libelle', 'etablissement'], message: 'Ce département existe déjà.')]
class StructureDepartement implements TimestampableInterface
{
    use UuidTrait;
    use TimestampableTrait;
    use OptionTrait;
    use OldIdTrait; //a supprimer après transfert

    #[ORM\ManyToOne(targetEntity: \App\Entity\Etablissement::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[\ApiPlatform\Metadata\ApiProperty(securityPostDenormalize: "is_granted('ETABLISSEMENT_CONFIGURER', object.getEtablissement())")]
    #[Groups(['departement:read', 'departement:light', 'departement:administration', 'departement:write'])]
    private ?\App\Entity\Etablissement $etablissement = null;

    public function getEtablissement(): ?\App\Entity\Etablissement
    {
        return $this->etablissement;
    }

    public function setEtablissement(\App\Entity\Etablissement $etablissement): static
    {
        $this->etablissement = $etablissement;
        return $this;
    }

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(groups: ['departement:administration', 'departement:read', 'personnel:read', 'departement_personnel:read', 'scoralite:read', 'diplome:detail', 'pn:detail', 'pn:light', 'scolarite:user', 'stage_periode:read', 'questionnaire:read', 'finance:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[\ApiPlatform\Metadata\ApiProperty(securityPostDenormalize: "is_granted('ETABLISSEMENT_CONFIGURER', object.getEtablissement())")]
    #[Assert\NotBlank(message: 'Le libellé est obligatoire.', normalizer: 'trim')]
    #[Assert\Length(max: 255, maxMessage: 'Le libellé ne doit pas dépasser {{ limit }} caractères.')]
    #[Groups(groups: ['departement:administration', 'departement:read', 'personnel:read', 'etudiant:read', 'departement_personnel:read', 'scolarite:read', 'diplome:detail', 'pn:detail', 'pn:light', 'scolarite:user', 'departement:write', 'stage_periode:read', 'questionnaire:read', 'finance:read'])]
    private ?string $libelle = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(groups: ['departement:administration', 'departement:read', 'departement:write'])]
    private ?string $logoName = null;

    #[ORM\Column(length: 16, nullable: true)]
    #[Groups(groups: ['departement:administration', 'departement:read', 'departement:write'])]
    private ?string $telContact = null;

    #[ORM\Column(length: 16, nullable: true)]
    #[Groups(groups: ['departement:administration', 'departement:read', 'departement:write', 'questionnaire:read', 'finance:read', 'departement_personnel:read', 'stage_periode:read'])]
    private ?string $couleur = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(groups: ['departement:administration', 'departement:read', 'departement:write'])]
    private ?string $siteWeb = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(groups: ['departement:administration', 'departement:read', 'departement:write'])]
    private ?string $description = null;

    #[ORM\Column]
    #[\ApiPlatform\Metadata\ApiProperty(securityPostDenormalize: "is_granted('ETABLISSEMENT_CONFIGURER', object.getEtablissement())")]
    #[Groups(groups: ['departement:administration', 'departement:read', 'diplome:detail', 'pn:detail', 'pn:light', 'departement:write', 'departement_personnel:read', 'scolarite:user'])]
    private ?bool $actif = null;

    /**
     * @var Collection<int, StructureDiplome>
     */
    #[ORM\OneToMany(targetEntity: StructureDiplome::class, mappedBy: 'departement')]
    private Collection $diplomes;

    /**
     * @var Collection<int, StructureDepartementPersonnel>
     */
    #[ORM\OneToMany(targetEntity: StructureDepartementPersonnel::class, mappedBy: 'departement')]
    #[Groups(groups: ['departement:read'])]
    private Collection $departementPersonnels;

    /**
     * @var Collection<int, ApcReferentiel>
     */
    #[ORM\OneToMany(targetEntity: ApcReferentiel::class, mappedBy: 'departement')]
    private Collection $referentiels;

    /**
     * @var Collection<int, EtudiantScolarite>
     */
    #[ORM\OneToMany(targetEntity: EtudiantScolarite::class, mappedBy: 'departement')]
    private Collection $scolarites;

    /**
     * @var Collection<int, DepartementActualite>
     */
    #[ORM\OneToMany(targetEntity: DepartementActualite::class, mappedBy: 'departement', orphanRemoval: true)]
    private Collection $departementActualites;

    public function __construct()
    {
        $this->setUuid();
        $this->diplomes = new ArrayCollection();
        $this->departementPersonnels = new ArrayCollection();
        $this->setOpt([]);
        $this->referentiels = new ArrayCollection();
        $this->scolarites = new ArrayCollection();
        $this->departementActualites = new ArrayCollection();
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

    public function getLogoName(): ?string
    {
        return $this->logoName;
    }

    public function setLogoName(?string $logoName): static
    {
        $this->logoName = $logoName;

        return $this;
    }

    public function getTelContact(): ?string
    {
        return $this->telContact;
    }

    public function setTelContact(?string $telContact): static
    {
        $this->telContact = $telContact;

        return $this;
    }

    public function getCouleur(): ?string
    {
        return $this->couleur;
    }

    public function setCouleur(?string $couleur): static
    {
        $this->couleur = $couleur;

        return $this;
    }

    public function getSiteWeb(): ?string
    {
        return $this->siteWeb;
    }

    public function setSiteWeb(?string $siteWeb): static
    {
        $this->siteWeb = $siteWeb;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function isActif(): ?bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }

    /**
     * @return Collection<int, StructureDiplome>
     */
    public function getStructureDiplomes(): Collection
    {
        return $this->diplomes;
    }

    public function addStructureDiplome(StructureDiplome $structureDiplome): static
    {
        if (!$this->diplomes->contains($structureDiplome)) {
            $this->diplomes->add($structureDiplome);
            $structureDiplome->setDepartement($this);
        }

        return $this;
    }

    public function removeStructureDiplome(StructureDiplome $structureDiplome): static
    {
        if ($this->diplomes->removeElement($structureDiplome)) {
            // set the owning side to null (unless already changed)
            if ($structureDiplome->getDepartement() === $this) {
                $structureDiplome->setDepartement(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, StructureDepartementPersonnel>
     */
    public function getDepartementPersonnels(): Collection
    {
        return $this->departementPersonnels;
    }

    public function addDepartementPersonnel(StructureDepartementPersonnel $departementPersonnel): static
    {
        if (!$this->departementPersonnels->contains($departementPersonnel)) {
            $this->departementPersonnels->add($departementPersonnel);
            $departementPersonnel->setDepartement($this);
        }

        return $this;
    }

    public function removeDepartementPersonnel(StructureDepartementPersonnel $departementPersonnel): static
    {
        if ($this->departementPersonnels->removeElement($departementPersonnel)) {
            // set the owning side to null (unless already changed)
            if ($departementPersonnel->getDepartement() === $this) {
                $departementPersonnel->setDepartement(null);
            }
        }

        return $this;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setIgnoreUndefined(true);
        $resolver->setDefaults([
            'materiel' => false,
            'edt' => false,
            'stage' => false,
            'resp_ri' => '',
            // Réglages du package questionnaire (politique du département), gérés par QuestionnaireBundle\Services\QuestionnaireReglages.
            'questionnaire' => [],
        ]);

        $resolver->setAllowedTypes('materiel', 'bool');
        $resolver->setAllowedTypes('edt', 'bool');
        $resolver->setAllowedTypes('stage', 'bool');
        $resolver->setAllowedTypes('resp_ri', ['string', 'int', 'null']);
        $resolver->setAllowedTypes('questionnaire', 'array'); //todo: sauvegarder l'IRI de la personne ? pour faire le lien en front ?
    }

    /**
     * @return Collection<int, ApcReferentiel>
     */
    public function getReferentiels(): Collection
    {
        return $this->referentiels;
    }

    public function addReferentiel(ApcReferentiel $referentiel): static
    {
        if (!$this->referentiels->contains($referentiel)) {
            $this->referentiels->add($referentiel);
            $referentiel->setDepartement($this);
        }

        return $this;
    }

    public function removeReferentiel(ApcReferentiel $referentiel): static
    {
        if ($this->referentiels->removeElement($referentiel)) {
            // set the owning side to null (unless already changed)
            if ($referentiel->getDepartement() === $this) {
                $referentiel->setDepartement(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, EtudiantScolarite>
     */
    public function getScolarites(): Collection
    {
        return $this->scolarites;
    }

    public function addScolarite(EtudiantScolarite $scolarite): static
    {
        if (!$this->scolarites->contains($scolarite)) {
            $this->scolarites->add($scolarite);
            $scolarite->setDepartement($this);
        }

        return $this;
    }

    public function removeScolarite(EtudiantScolarite $scolarite): static
    {
        if ($this->scolarites->removeElement($scolarite)) {
            // set the owning side to null (unless already changed)
            if ($scolarite->getDepartement() === $this) {
                $scolarite->setDepartement(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, DepartementActualite>
     */
    public function getDepartementActualites(): Collection
    {
        return $this->departementActualites;
    }

    public function addDepartementActualite(DepartementActualite $departementActualite): static
    {
        if (!$this->departementActualites->contains($departementActualite)) {
            $this->departementActualites->add($departementActualite);
            $departementActualite->setDepartement($this);
        }

        return $this;
    }

    public function removeDepartementActualite(DepartementActualite $departementActualite): static
    {
        if ($this->departementActualites->removeElement($departementActualite)) {
            // set the owning side to null (unless already changed)
            if ($departementActualite->getDepartement() === $this) {
                $departementActualite->setDepartement(null);
            }
        }

        return $this;
    }
}
