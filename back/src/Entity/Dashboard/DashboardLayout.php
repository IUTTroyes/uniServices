<?php

namespace App\Entity\Dashboard;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Entity\Etablissement;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureService;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Repository\Dashboard\DashboardLayoutRepository;
use App\Security\DashboardLayoutVoter;
use App\State\Processor\Dashboard\DashboardLayoutWriteProcessor;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Disposition des widgets choisie par une personne pour un de ses espaces (département, service ou établissement).
 * Sans disposition, l'espace affiche la disposition par défaut du tableau de bord. La personne et l'espace sont
 * fixés à la création par le processor, d'après l'utilisateur connecté et ses affectations.
 */
#[ORM\Entity(repositoryClass: DashboardLayoutRepository::class)]
#[ORM\UniqueConstraint(name: 'uniq_dashboard_layout_cle', columns: ['dashboard_code', 'cle'])]
#[ApiResource(
    operations: [
        new Get(
            normalizationContext: ['groups' => ['dashboard_layout:read']],
            security: "is_granted('".DashboardLayoutVoter::EDIT."', object)",
        ),
        new Post(
            normalizationContext: ['groups' => ['dashboard_layout:read']],
            denormalizationContext: ['groups' => ['dashboard_layout:create']],
            securityPostDenormalize: "is_granted('".DashboardLayoutVoter::EDIT."', object)",
            processor: DashboardLayoutWriteProcessor::class,
        ),
        new Patch(
            normalizationContext: ['groups' => ['dashboard_layout:read']],
            denormalizationContext: ['groups' => ['dashboard_layout:write']],
            security: "is_granted('".DashboardLayoutVoter::EDIT."', object)",
            processor: DashboardLayoutWriteProcessor::class,
        ),
        new Delete(
            security: "is_granted('".DashboardLayoutVoter::EDIT."', object)",
        ),
    ],
)]
class DashboardLayout
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['dashboard_layout:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Personnel $personnel = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Etudiant $etudiant = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?StructureDepartement $departement = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?StructureService $service = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'CASCADE')]
    private ?Etablissement $etablissement = null;

    #[ORM\Column(length: 60, options: ['default' => 'portail'])]
    #[Groups(['dashboard_layout:read', 'dashboard_layout:create'])]
    private string $dashboardCode = 'portail';

    /** Clé de l'espace : dep:<id>, srv:<id>, eta:<id>, aucun ou etudiant. */
    #[ORM\Column(length: 40)]
    #[Groups(['dashboard_layout:read', 'dashboard_layout:create'])]
    private string $espace = '';

    /** Propriétaire et espace (per:<id>/dep:<id>, etu:<id>/etudiant…) : une disposition par personne et par espace. */
    #[ORM\Column(length: 80)]
    private string $cle = '';

    /** @var list<array{code: string, colSpan: int, rowSpan: int}> widgets affichés, dans l'ordre */
    #[ORM\Column(type: Types::JSON)]
    #[Groups(['dashboard_layout:read', 'dashboard_layout:create', 'dashboard_layout:write'])]
    private array $widgets = [];

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['dashboard_layout:read'])]
    private ?\DateTimeImmutable $updatedAt = null;

    public function getId(): ?int { return $this->id; }

    public function getPersonnel(): ?Personnel { return $this->personnel; }

    public function getEtudiant(): ?Etudiant { return $this->etudiant; }

    public function getProprietaire(): Personnel|Etudiant|null { return $this->personnel ?? $this->etudiant; }

    public function setProprietaire(Personnel|Etudiant $user): static
    {
        $this->personnel = $user instanceof Personnel ? $user : null;
        $this->etudiant = $user instanceof Etudiant ? $user : null;
        return $this;
    }

    public function getDepartement(): ?StructureDepartement { return $this->departement; }

    public function getService(): ?StructureService { return $this->service; }

    public function getEtablissement(): ?Etablissement { return $this->etablissement; }

    /** Rattache la disposition à son espace ; la clé d'unicité en découle. */
    public function rattacher(string $espace, ?StructureDepartement $departement, ?StructureService $service, ?Etablissement $etablissement): static
    {
        $this->espace = $espace;
        $this->departement = $departement;
        $this->service = $service;
        $this->etablissement = $etablissement;
        $proprietaire = $this->personnel !== null ? 'per:'.$this->personnel->getId() : 'etu:'.$this->etudiant?->getId();
        $this->cle = $proprietaire.'/'.$espace;
        return $this;
    }

    public function getDashboardCode(): string { return $this->dashboardCode; }

    public function setDashboardCode(string $dashboardCode): static { $this->dashboardCode = $dashboardCode; return $this; }

    public function getEspace(): string { return $this->espace; }

    public function setEspace(string $espace): static { $this->espace = $espace; return $this; }

    public function getCle(): string { return $this->cle; }

    /** @return list<array{code: string, colSpan: int, rowSpan: int}> */
    public function getWidgets(): array { return $this->widgets; }

    public function setWidgets(array $widgets): static { $this->widgets = $widgets; return $this; }

    public function getUpdatedAt(): ?\DateTimeImmutable { return $this->updatedAt; }

    public function touch(): static { $this->updatedAt = new \DateTimeImmutable(); return $this; }
}
