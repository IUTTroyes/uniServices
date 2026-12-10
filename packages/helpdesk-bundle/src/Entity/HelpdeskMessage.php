<?php

namespace HelpdeskBundle\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Post;
use App\Entity\Contracts\TimestampableInterface;
use App\Entity\Traits\TimestampableTrait;
use App\Entity\Users\Personnel;
use App\State\Processor\EtablissementProcessor;
use HelpdeskBundle\Repository\HelpDeskMessageRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity(repositoryClass: HelpDeskMessageRepository::class)]
#[ApiResource(
    operations: [
        new Get(
        security: "is_granted('CAN_VIEW_TICKET', object.getTicket())",
        normalizationContext: ['groups' => ['message:read']],
    ),
        new Post(
            securityPostDenormalize: "is_granted('CAN_EDIT_TICKET', object.getTicket())",
            processor: \HelpdeskBundle\State\Processor\MessageProcessor::class,
            denormalizationContext: ['groups' => ['message:write']],
        )
        ]
)
]
class HelpdeskMessage implements TimestampableInterface
{
    use TimestampableTrait;
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['message:read','message:write'])]

    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Groups(['message:read','message:write','ticket:read'])]
    private ?string $content = null;

    #[ORM\ManyToOne(inversedBy: 'helpdeskMessages')]
    #[ORM\JoinColumn(nullable: false)]
    #[Groups(['message:read','message:write'])]

    private ?HelpdeskTicket $ticket = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['message:read','ticket:read'])]
    private ?Personnel $auteur = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getContent(): ?string
    {
        return $this->content;
    }

    public function setContent(string $content): static
    {
        $this->content = $content;

        return $this;
    }

    public function getTicket(): ?HelpdeskTicket
    {
        return $this->ticket;
    }

    public function setTicket(?HelpdeskTicket $ticket): static
    {
        $this->ticket = $ticket;

        return $this;
    }

    public function getAuteur(): ?Personnel
    {
        return $this->auteur;
    }

    public function setAuteur(?Personnel $auteur): static
    {
        $this->auteur = $auteur;

        return $this;
    }
}
