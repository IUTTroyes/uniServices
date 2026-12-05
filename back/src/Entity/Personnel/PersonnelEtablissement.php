<?php

namespace App\Entity\Personnel;

use App\Entity\Etablissement;
use App\Entity\Users\Personnel;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/** Rattachement direct, indépendant de toute structure pédagogique. */
#[ORM\Entity]
#[ORM\UniqueConstraint(name: 'uniq_personnel_etablissement', columns: ['personnel_id', 'etablissement_id'])]
class PersonnelEtablissement
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'etablissementsPersonnel')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?Personnel $personnel = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull]
    private ?Etablissement $etablissement = null;

    #[ORM\Column(type: 'json')]
    private array $permissions = [];

    #[ORM\Column(type: 'json')]
    private array $packages = [];

    #[ORM\OneToMany(mappedBy: 'rattachement', targetEntity: PersonnelService::class)]
    private \Doctrine\Common\Collections\Collection $services;

    public function __construct() { $this->services = new \Doctrine\Common\Collections\ArrayCollection(); }
    public function getServices(): \Doctrine\Common\Collections\Collection { return $this->services; }
    public function addService(PersonnelService $service): static
    {
        if (!$this->services->contains($service)) { $this->services->add($service); $service->setRattachement($this); }
        return $this;
    }

    public function getId(): ?int { return $this->id; }
    public function getPersonnel(): ?Personnel { return $this->personnel; }
    public function setPersonnel(Personnel $personnel): static { $this->personnel = $personnel; return $this; }
    public function getEtablissement(): ?Etablissement { return $this->etablissement; }
    public function setEtablissement(Etablissement $etablissement): static { $this->etablissement = $etablissement; return $this; }
    public function getPermissions(): array { return $this->permissions; }
    public function setPermissions(array $permissions): static { $this->permissions = $permissions; return $this; }
    public function getPackages(): array { return $this->packages; }
    public function setPackages(array $packages): static { $this->packages = $packages; return $this; }
}
