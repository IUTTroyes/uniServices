<?php

namespace FinanceBundle\Entity;

use Doctrine\ORM\Mapping as ORM;

/** Événement du circuit activé ou coupé par le service financier (commun à l'instance, comme les taux de TVA). */
#[ORM\Entity]
class FinanceNotificationReglage
{
    #[ORM\Id]
    #[ORM\Column(length: 60)]
    private string $type;

    #[ORM\Column]
    private bool $actif = true;

    public function __construct(string $type) { $this->type = $type; }
    public function getType(): string { return $this->type; }
    public function isActif(): bool { return $this->actif; }
    public function setActif(bool $actif): static { $this->actif = $actif; return $this; }
}
