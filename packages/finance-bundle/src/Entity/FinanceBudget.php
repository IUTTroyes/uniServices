<?php

namespace FinanceBundle\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureService;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use FinanceBundle\State\FinanceBudgetProcessor;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Enveloppe annuelle (année civile) d'un département ou d'un service. La consommation se calcule depuis les demandes
 * (FinanceBudgetService) ; la lecture passe par GET /api/finance/budgets.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_finance_budget_departement', columns: ['annee', 'departement_id'])]
#[ORM\UniqueConstraint(name: 'uniq_finance_budget_service', columns: ['annee', 'service_id'])]
#[UniqueEntity(fields: ['annee', 'departement'], message: 'Ce département a déjà une enveloppe pour cette année.', ignoreNull: true)]
#[UniqueEntity(fields: ['annee', 'service'], message: 'Ce service a déjà une enveloppe pour cette année.', ignoreNull: true)]
#[ApiResource(
    operations: [
        new Post(security: "is_granted('FINANCE_SERVICE_FINANCIER')", processor: FinanceBudgetProcessor::class),
        new Patch(security: "is_granted('FINANCE_SERVICE_FINANCIER')", processor: FinanceBudgetProcessor::class, denormalizationContext: ['groups' => ['budget:update']]),
        new Delete(security: "is_granted('FINANCE_SERVICE_FINANCIER')", processor: FinanceBudgetProcessor::class),
    ],
    normalizationContext: ['groups' => ['budget:read']],
    denormalizationContext: ['groups' => ['budget:write']],
)]
class FinanceBudget
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['budget:read'])]
    private ?int $id = null;

    #[ORM\Column(type: Types::SMALLINT)]
    #[Groups(['budget:read', 'budget:write'])]
    #[Assert\Range(min: 2000, max: 2100)]
    private int $annee = 0;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    #[Groups(['budget:write'])]
    private ?StructureDepartement $departement = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    #[Groups(['budget:write'])]
    private ?StructureService $service = null;

    #[ORM\Column(type: Types::DECIMAL, precision: 12, scale: 2)]
    #[Groups(['budget:read', 'budget:write', 'budget:update'])]
    #[Assert\NotBlank]
    #[Assert\PositiveOrZero(message: 'L\'enveloppe doit être positive.')]
    private ?string $montant = null;

    #[Assert\IsTrue(message: 'Une enveloppe porte sur un département ou sur un service.')]
    public function isImputationValide(): bool
    {
        return ($this->departement === null) !== ($this->service === null);
    }

    public function getId(): ?int { return $this->id; }
    public function getAnnee(): int { return $this->annee; }
    public function setAnnee(int $annee): static { $this->annee = $annee; return $this; }
    public function getDepartement(): ?StructureDepartement { return $this->departement; }
    public function setDepartement(?StructureDepartement $departement): static { $this->departement = $departement; return $this; }
    public function getService(): ?StructureService { return $this->service; }
    public function setService(?StructureService $service): static { $this->service = $service; return $this; }
    public function getMontant(): ?string { return $this->montant; }
    public function setMontant(?string $montant): static { $this->montant = $montant; return $this; }
}
