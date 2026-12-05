<?php

namespace DocumentBundle\Entity;

use App\Entity\Etablissement;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

trait PerimetreDocumentTrait
{
    #[ORM\ManyToOne(targetEntity: Etablissement::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    #[Groups(['document:read', 'document:write', 'document_category:read', 'document_category:write'])]
    private ?Etablissement $etablissement = null;

    #[ORM\Column(options: ['default' => false])]
    #[Groups(['document:read', 'document:write', 'document_category:read', 'document_category:write'])]
    private bool $partageInstance = false;

    public function getEtablissement(): ?Etablissement { return $this->etablissement; }
    public function setEtablissement(Etablissement $value): static { $this->etablissement = $value; return $this; }
    public function isPartageInstance(): bool { return $this->partageInstance; }
    public function setPartageInstance(bool $value): static { $this->partageInstance = $value; return $this; }
}
