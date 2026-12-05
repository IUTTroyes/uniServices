<?php

namespace App\Entity\Personnel;

use App\Entity\Structure\StructureService;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_personnel_service', columns: ['rattachement_id', 'service_id'])]
class PersonnelService
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'services')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?PersonnelEtablissement $rattachement = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private ?StructureService $service = null;

    #[ORM\Column(type: 'json')]
    private array $permissions = [];

    #[ORM\Column(type: 'json')]
    private array $packages = [];

    public function getId(): ?int { return $this->id; }
    public function getRattachement(): ?PersonnelEtablissement { return $this->rattachement; }
    public function setRattachement(PersonnelEtablissement $rattachement): static { $this->rattachement = $rattachement; return $this; }
    public function getService(): ?StructureService { return $this->service; }
    public function setService(StructureService $service): static { $this->service = $service; return $this; }
    public function getPermissions(): array { return $this->permissions; }
    public function setPermissions(array $permissions): static { $this->permissions = $permissions; return $this; }
    public function getPackages(): array { return $this->packages; }
    public function setPackages(array $packages): static { $this->packages = $packages; return $this; }

    public function coherent(): bool
    {
        $e = $this->rattachement?->getEtablissement();
        $other = $this->service?->getEtablissement();
        return $e !== null && ($e === $other || ($e->getId() !== null && $e->getId() === $other?->getId()));
    }
}
