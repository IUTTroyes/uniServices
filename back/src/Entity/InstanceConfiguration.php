<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class InstanceConfiguration
{
    #[ORM\Id, ORM\Column]
    private int $id = 1;

    #[ORM\Column(type: 'json')]
    private array $settings = [];

    #[ORM\Column(type: 'json')]
    private array $bundles = [];

    public function getId(): int { return $this->id; }
    public function getSettings(): array { return $this->settings; }
    public function setSettings(array $settings): static { $this->settings = $settings; return $this; }
    public function getBundles(): array { return $this->bundles; }
    public function setBundles(array $bundles): static { $this->bundles = $bundles; return $this; }
}
