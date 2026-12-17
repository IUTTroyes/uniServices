<?php

namespace App\Entity\Structure;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\State\Processor\Structure\StructureDeleteProcessor;
use App\State\Processor\Structure\StructureWriteProcessor;
use App\Entity\Users\Personnel;
use App\Repository\Structure\StructureServiceRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use HelpdeskBundle\Entity\HelpdeskCategorie;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: StructureServiceRepository::class)]
#[ApiResource(
    operations: [
        new GetCollection(
            normalizationContext: ['groups' => ['service:read']],
        ),
        new GetCollection(
            uriTemplate: '/mini/structure_services',
            normalizationContext: ['groups' => ['service:light']],
        ),
        new GetCollection(
            uriTemplate: '/form_ticket/structure_services',
            normalizationContext: ['groups' => ['service:form_ticket']],
        ),
        // Lecture d'un service : nécessaire pour l'IRI /api/structure_services/{id} (ex. service d'une demande d'achat).
        new Get(
            normalizationContext: ['groups' => ['service:light']],
        ),
        // Gestion de la liste (Configuration) : super administrateur ou ROLE_ETAB_ADMIN de l'établissement du service.
        new Post(
            processor: StructureWriteProcessor::class,
            normalizationContext: ['groups' => ['service:light']],
            denormalizationContext: ['groups' => ['service:write']],
            security: "is_granted('CONFIGURATION_ACCES')",
            securityPostDenormalize: "is_granted('ETABLISSEMENT_CONFIGURER', object.getEtablissement())",
        ),
        new Patch(
            processor: StructureWriteProcessor::class,
            normalizationContext: ['groups' => ['service:light']],
            denormalizationContext: ['groups' => ['service:write']],
            security: "is_granted('ETABLISSEMENT_CONFIGURER', object.getEtablissement())",
            securityPostDenormalize: "is_granted('ETABLISSEMENT_CONFIGURER', object.getEtablissement())",
        ),
        new Delete(
            security: "is_granted('ETABLISSEMENT_CONFIGURER', object.getEtablissement())",
            processor: StructureDeleteProcessor::class,
        ),
    ]
)]
#[UniqueEntity(fields: ['libelle', 'etablissement'], message: 'Ce service existe déjà.')]

class StructureService
{
    #[ORM\ManyToOne(targetEntity: \App\Entity\Etablissement::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[\ApiPlatform\Metadata\ApiProperty(securityPostDenormalize: "is_granted('ETABLISSEMENT_CONFIGURER', object.getEtablissement())")]
    #[Groups(['service:read', 'service:light', 'service:administration', 'service:write'])]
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
    #[Groups(['service:read','service:light','service:form_ticket','finance:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 50)]
    #[Groups(['service:read','service:light','service:form_ticket','finance:read','service:write'])]
    #[Assert\NotBlank(message: 'Le libellé est obligatoire.')]
    #[Assert\Length(max: 50, maxMessage: 'Le libellé ne doit pas dépasser {{ limit }} caractères.')]
    private ?string $libelle = null;

    /** Un service retiré est désactivé plutôt que supprimé, pour conserver son historique. */
    #[ORM\Column(options: ['default' => true])]
    #[Groups(['service:read', 'service:light', 'service:write'])]
    private bool $actif = true;

    /**
     * @var Collection<int, HelpdeskCategorie>
     */
    // Relation inverse déclarée par HelpdeskBundle (Doctrine\AssociationsNoyauListener) quand le module est actif.
    #[Groups(['service:read','service:form_ticket'])]
    private ?Collection $helpdeskCategories = null;

    /**
     * @var Collection<int, Personnel>
     */
    #[ORM\ManyToMany(targetEntity: Personnel::class, inversedBy: 'structureServices')]
    #[Groups(['service:read'])]
    private Collection $personnel;

    public function __construct()
    {
        $this->helpdeskCategories = new ArrayCollection();
        $this->personnel = new ArrayCollection();
    }

    #[Assert\Callback]
    public function validateRattachements(\Symfony\Component\Validator\Context\ExecutionContextInterface $context): void
    {
        if ($this->etablissement === null) {
            return;
        }
        foreach ($this->personnel as $personnel) {
            if (!$personnel->appartientAEtablissement($this->etablissement)) {
                $context->buildViolation('Chaque personnel du service doit appartenir à son établissement.')
                    ->atPath('personnel')->addViolation();
            }
        }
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

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }

    /**
     * @return Collection<int, HelpdeskCategorie>
     */
    public function getHelpdeskCategories(): Collection
    {
        return $this->helpdeskCategories ??= new ArrayCollection();
    }

    public function addHelpdeskCategory(HelpdeskCategorie $helpdeskCategory): static
    {
        if (!$this->getHelpdeskCategories()->contains($helpdeskCategory)) {
            $this->getHelpdeskCategories()->add($helpdeskCategory);
            $helpdeskCategory->setService($this);
        }

        return $this;
    }

    public function removeHelpdeskCategory(HelpdeskCategorie $helpdeskCategory): static
    {
        if ($this->getHelpdeskCategories()->removeElement($helpdeskCategory)) {
            // set the owning side to null (unless already changed)
            if ($helpdeskCategory->getService() === $this) {
                $helpdeskCategory->setService(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, Personnel>
     */
    public function getPersonnel(): Collection
    {
        return $this->personnel;
    }

    public function addPersonnel(Personnel $personnel): static
    {
        if (!$this->personnel->contains($personnel)) {
            $this->personnel->add($personnel);
        }

        return $this;
    }

    public function removePersonnel(Personnel $personnel): static
    {
        $this->personnel->removeElement($personnel);

        return $this;
    }
}
