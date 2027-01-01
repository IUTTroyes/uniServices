<?php

namespace DocumentBundle\Entity;

use App\Entity\Traits\OldIdTrait;
use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use App\Entity\Contracts\TimestampableInterface;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureSemestre;
use App\Enum\StatutEnum;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use DocumentBundle\Filter\DocumentListeFilter;
use DocumentBundle\Repository\DocumentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity(repositoryClass: DocumentRepository::class)]
#[ApiResource(
    operations: [
        new Get(security: "is_granted('CAN_VIEW_DOCUMENT', object)", normalizationContext: ['groups' => ['document:read']]),
        new GetCollection(
            normalizationContext: ['groups' => ['document:read']],
            order: ['updatedAt' => 'DESC', 'id' => 'DESC'],
            parameters: [
                'q' => new QueryParameter(filter: DocumentListeFilter::class),
                'categorie' => new QueryParameter(filter: DocumentListeFilter::class),
                'favori' => new QueryParameter(filter: DocumentListeFilter::class),
                'departement' => new QueryParameter(filter: DocumentListeFilter::class),
            ],
        ),
        new Post(
            processor: \DocumentBundle\State\DocumentProcessor::class,
            denormalizationContext: ['groups' => ['document:write']],
            securityPostDenormalize: "is_granted('CAN_MANAGE_DOCUMENT', object)"
        ),
        new Patch(
            processor: \DocumentBundle\State\DocumentProcessor::class,
            denormalizationContext: ['groups' => ['document:write']],
            security: "is_granted('CAN_EDIT_DOCUMENT', object)",
            securityPostDenormalize: "is_granted('CAN_EDIT_DOCUMENT', object)"
        ),
        new Delete(
            security: "is_granted('CAN_MANAGE_DOCUMENT', object)"
        ),
    ],
    normalizationContext: ['groups' => ['document:read']],
    denormalizationContext: ['groups' => ['document:write']]
)]
#[ApiFilter(OrderFilter::class, properties: ['titre', 'updatedAt', 'fileSize', 'type'])]
class Document implements TimestampableInterface
{
    use OldIdTrait;
    use PerimetreDocumentTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['document:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Groups(['document:read', 'document:write'])]
    private ?string $titre = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['document:read', 'document:write'])]
    private ?string $description = null;

    #[ORM\Column(length: 255)]
    /** Chemin du fichier déposé (« documents/… ») ou nom repris de l'intranet V3 ; jamais exposé. */
    private ?string $filename = '';

    #[ORM\Column(length: 100)]
    #[Groups(['document:read'])]
    private ?string $mimeType = 'application/pdf';

    #[ORM\Column]
    #[Groups(['document:read'])]
    private int $fileSize = 0;

    #[ORM\Column(length: 50)]
    #[Groups(['document:read'])]
    private string $type = 'pdf'; // pdf, excel, word, powerpoint, image, video, audio, text, archive

    #[ORM\Column(length: 150, nullable: true)]
    #[Groups(['document:read', 'document:write'])]
    private ?string $author = null;

    /** Compte qui a déposé le document : posé par le serveur, il peut le modifier. */
    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'SET NULL')]
    private ?\App\Entity\Users\Personnel $deposePar = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Groups(['document:read'])]
    private ?string $version = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['document:read', 'document:write'])]
    private ?array $tags = [];

    #[ORM\Column(length: 50)]
    #[Groups(['document:read', 'document:write'])]
    private string $visibility = 'PUBLIC'; // PUBLIC, ETUDIANT, PERSONNEL, DEPARTEMENT

    #[ORM\ManyToOne(targetEntity: DocumentCategory::class, inversedBy: 'documents')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[Groups(['document:read', 'document:write'])]
    private ?DocumentCategory $category = null;

    #[ORM\ManyToOne(targetEntity: StructureDepartement::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    #[Groups(['document:read', 'document:write'])]
    private ?StructureDepartement $departement = null;

    /** Semestres visés quand le document s'adresse aux étudiants ; vide : tous. @var Collection<int, StructureSemestre> */
    #[ORM\ManyToMany(targetEntity: StructureSemestre::class)]
    #[ORM\JoinTable(name: 'document_semestre')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(onDelete: 'CASCADE')]
    #[Groups(['document:write'])]
    private Collection $semestres;

    /** Types de personnel (StatutEnum) visés quand le document s'adresse aux personnels ; null : tous. @var list<string>|null */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['document:read', 'document:write'])]
    private ?array $typesPersonnel = null;

    #[ORM\Column]
    #[Groups(['document:read'])]
    private ?\DateTimeImmutable $createdAt = null;

    #[ORM\Column]
    #[Groups(['document:read'])]
    private ?\DateTimeImmutable $updatedAt = null;


    public function __construct()
    {
        $this->semestres = new ArrayCollection();
    }

    /** @return Collection<int, StructureSemestre> */
    public function getSemestres(): Collection
    {
        return $this->semestres;
    }

    public function addSemestre(StructureSemestre $semestre): static
    {
        if (!$this->semestres->contains($semestre)) $this->semestres->add($semestre);
        return $this;
    }

    public function removeSemestre(StructureSemestre $semestre): static
    {
        $this->semestres->removeElement($semestre);
        return $this;
    }

    /** @return list<string>|null */
    public function getTypesPersonnel(): ?array
    {
        return $this->typesPersonnel;
    }

    /** @param list<string>|null $types */
    public function setTypesPersonnel(?array $types): static
    {
        $this->typesPersonnel = $types === null || $types === [] ? null : array_values(array_unique($types));
        return $this;
    }

    /** @return list<string> libellés des semestres ou des types de personnel visés ; vide : pas de restriction. */
    #[Groups(['document:read'])]
    public function getCiblage(): array
    {
        if ($this->visibility === 'ETUDIANT') {
            return array_values($this->semestres->map(static fn (StructureSemestre $s): string => $s->getLibelle())->toArray());
        }

        return array_map(static fn (string $t): string => StatutEnum::tryFrom($t)?->getLibelle() ?? $t, $this->typesPersonnel ?? []);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public const VISIBILITES = ['PUBLIC', 'ETUDIANT', 'PERSONNEL', 'DEPARTEMENT'];

    #[Groups(['document:read'])]
    public function getFichierDisponible(): bool
    {
        return str_contains((string) $this->filename, '/') || ($this->getOldId() !== null && (string) $this->filename !== '');
    }

    /** Chemin relatif dans le stockage : les fichiers repris de V3 sont copiés dans « documents/v3 ». */
    public function getCheminFichier(): ?string
    {
        if (!$this->getFichierDisponible()) {
            return null;
        }

        return str_starts_with((string) $this->filename, 'documents/') ? $this->filename : 'documents/v3/'.basename((string) $this->filename);
    }

    public function getTitre(): ?string
    {
        return $this->titre;
    }

    public function setTitre(string $titre): static
    {
        $this->titre = $titre;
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

    public function getFilename(): ?string
    {
        return $this->filename;
    }

    public function setFilename(string $filename): static
    {
        $this->filename = $filename;
        return $this;
    }

    public function getMimeType(): ?string
    {
        return $this->mimeType;
    }

    public function setMimeType(string $mimeType): static
    {
        $this->mimeType = $mimeType;
        return $this;
    }

    public function getFileSize(): int
    {
        return $this->fileSize;
    }

    public function setFileSize(int $fileSize): static
    {
        $this->fileSize = $fileSize;
        return $this;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function setType(string $type): static
    {
        $this->type = $type;
        return $this;
    }

    public function getDeposePar(): ?\App\Entity\Users\Personnel
    {
        return $this->deposePar;
    }

    public function setDeposePar(?\App\Entity\Users\Personnel $deposePar): static
    {
        $this->deposePar = $deposePar;

        return $this;
    }

    public function getAuthor(): ?string
    {
        return $this->author;
    }

    public function setAuthor(?string $author): static
    {
        $this->author = $author;
        return $this;
    }

    public function getVersion(): ?string
    {
        return $this->version;
    }

    /** Un fichier déposé : « v1.0 » la première fois, puis un numéro de plus à chaque remplacement. */
    public function numeroterDepot(): static
    {
        $this->version = $this->version === null ? 'v1.0' : 'v'.((int) ltrim($this->version, 'vV') + 1).'.0';

        return $this;
    }

    public function setVersion(?string $version): static
    {
        $this->version = $version;
        return $this;
    }

    public function getTags(): ?array
    {
        return $this->tags ?? [];
    }

    public function setTags(?array $tags): static
    {
        $this->tags = $tags;
        return $this;
    }

    public function getVisibility(): string
    {
        return $this->visibility;
    }

    public function setVisibility(string $visibility): static
    {
        $this->visibility = $visibility;
        return $this;
    }

    public function getCategory(): ?DocumentCategory
    {
        return $this->category;
    }

    public function setCategory(?DocumentCategory $category): static
    {
        $this->category = $category;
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
}
