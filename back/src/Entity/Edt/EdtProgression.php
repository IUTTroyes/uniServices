<?php

namespace App\Entity\Edt;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use App\Repository\Edt\EdtProgressionRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity(repositoryClass: EdtProgressionRepository::class)]
// ajouter une option de type Post qui va dupliquer une ressource sur l'URL /edt_progressions/{id}/duplicate

#[ApiResource(
    operations: [
        new GetCollection(),
        new Post(securityPostDenormalize: "is_granted('CAN_EDIT_EDT_PROGRESSION', object)"),
        new Get(security: "is_granted('CAN_VIEW_EDT_PROGRESSION', object)"),
        new Put(security: "is_granted('CAN_EDIT_EDT_PROGRESSION', object)", securityPostDenormalize: "is_granted('CAN_EDIT_EDT_PROGRESSION', object)"),
        new Delete(security: "is_granted('CAN_DELETE_EDT_PROGRESSION', object)"),
    ],
)]
class EdtProgression
{
    #[ORM\OneToOne(mappedBy: 'progression', targetEntity: \IntranetBundle\Entity\Previsionnel\Previsionnel::class)]
    private ?\IntranetBundle\Entity\Previsionnel\Previsionnel $previsionnel = null;

    public function getPrevisionnel(): ?\IntranetBundle\Entity\Previsionnel\Previsionnel { return $this->previsionnel; }
    public function setPrevisionnel(?\IntranetBundle\Entity\Previsionnel\Previsionnel $previsionnel): static
    {
        $this->previsionnel = $previsionnel;
        return $this;
    }

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['previsionnel:read'])]
    private ?int $id = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['previsionnel:read'])]
    private ?array $progression = null;

    #[ORM\Column]
    #[Groups(['previsionnel:read'])]
    private ?string $grTd = '';

    #[ORM\Column]
    #[Groups(['previsionnel:read'])]
    private ?string $grTp = '';

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getGrTd(): ?string
    {
        return $this->grTd ?? '';
    }

    public function setGrTd(string $grTd): static
    {
        $this->grTd = $grTd;

        return $this;
    }

    public function getGrTp(): ?string
    {
        return $this->grTp ?? '';
    }

    public function setGrTp(string $grTp): static
    {
        $this->grTp = $grTp;

        return $this;
    }

    public function getProgression(): ?array
    {
        return $this->progression ?? [];
    }

    public function setProgression(array $progression): static
    {
        $this->progression = $progression;

        return $this;
    }
}
