<?php

namespace FinanceBundle\Entity;

use App\Entity\Users\Personnel;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/** Journal d'une demande d'achat : qui a fait quoi, quand, avec quel commentaire. Écrit par le serveur seulement. */
#[ORM\Entity]
class FinanceHistorique
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['finance:detail'])]
    private ?int $id = null;

    public function __construct(
        #[ORM\ManyToOne(inversedBy: 'historique')]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        private FinanceBonCommande $bonCommande,
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(onDelete: 'SET NULL')]
        private ?Personnel $auteur,
        /** Nom conservé même si la personne est retirée de l'annuaire. */
        #[ORM\Column(length: 255)]
        #[Groups(['finance:detail'])]
        private string $auteurNom,
        #[ORM\Column(length: 40)]
        #[Groups(['finance:detail'])]
        private string $action,
        #[ORM\Column(length: 255)]
        #[Groups(['finance:detail'])]
        private string $libelle,
        /** Statut de la demande après l'action. */
        #[ORM\Column(length: 30)]
        #[Groups(['finance:detail'])]
        private string $statut,
        #[ORM\Column(type: Types::TEXT, nullable: true)]
        #[Groups(['finance:detail'])]
        private ?string $commentaire,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        #[Groups(['finance:detail'])]
        private \DateTimeImmutable $date = new \DateTimeImmutable(),
    ) {
    }

    public function getId(): ?int { return $this->id; }
    public function getBonCommande(): FinanceBonCommande { return $this->bonCommande; }
    public function getAuteur(): ?Personnel { return $this->auteur; }
    public function getAuteurNom(): string { return $this->auteurNom; }
    public function getAction(): string { return $this->action; }
    public function getLibelle(): string { return $this->libelle; }
    public function getStatut(): string { return $this->statut; }
    public function getCommentaire(): ?string { return $this->commentaire; }
    public function getDate(): \DateTimeImmutable { return $this->date; }
}
