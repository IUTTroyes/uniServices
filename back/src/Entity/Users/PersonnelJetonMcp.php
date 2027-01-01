<?php

declare(strict_types=1);

namespace App\Entity\Users;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use App\Repository\PersonnelJetonMcpRepository;
use App\Security\PersonnelJetonMcpVoter;
use App\State\Processor\Personnel\PersonnelJetonMcpProcessor;
use App\State\Processor\Personnel\RevocationJetonsMcpProcessor;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Jeton personnel qui ouvre le serveur MCP, et lui seul, avec les droits courants de son propriétaire. Seule son
 * empreinte est conservée : le jeton n'est renvoyé qu'à sa création. Révoquer un jeton, c'est le supprimer.
 */
#[ORM\Entity(repositoryClass: PersonnelJetonMcpRepository::class)]
#[ORM\Table(name: 'personnel_jeton_mcp')]
#[ORM\UniqueConstraint(name: 'uniq_personnel_jeton_mcp_empreinte', columns: ['empreinte'])]
#[ApiResource(
    operations: [
        // Limitée aux jetons de la personne connectée par PersonnelJetonMcpExtension.
        new GetCollection(
            uriTemplate: '/jetons_mcp',
            order: ['creeLe' => 'DESC', 'id' => 'DESC'],
            normalizationContext: ['groups' => ['jeton_mcp:read']],
            security: "is_granted('IS_PERSONNEL')",
        ),
        new Get(
            uriTemplate: '/jetons_mcp/{id}',
            normalizationContext: ['groups' => ['jeton_mcp:read']],
            security: "is_granted('".PersonnelJetonMcpVoter::GERER."', object)",
        ),
        new Post(
            uriTemplate: '/jetons_mcp',
            normalizationContext: ['groups' => ['jeton_mcp:read', 'jeton_mcp:creation']],
            denormalizationContext: ['groups' => ['jeton_mcp:write']],
            security: "is_granted('IS_PERSONNEL')",
            processor: PersonnelJetonMcpProcessor::class,
        ),
        new Delete(
            uriTemplate: '/jetons_mcp/{id}',
            security: "is_granted('".PersonnelJetonMcpVoter::GERER."', object)",
        ),
        // Compte compromis : révoque tous les jetons d'une personne, sans donner à les lire.
        new Delete(
            uriTemplate: '/personnels/{personnelId}/jetons_mcp',
            uriVariables: ['personnelId' => new Link(toProperty: 'personnel', fromClass: Personnel::class)],
            security: "is_granted('SUPER_ADMIN')",
            read: false,
            processor: RevocationJetonsMcpProcessor::class,
        ),
    ],
)]
class PersonnelJetonMcp
{
    public const DUREES = [7, 30, 90];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['jeton_mcp:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Personnel $personnel = null;

    #[ORM\Column(length: 80)]
    #[Assert\NotBlank(message: 'Indiquez un nom pour reconnaître ce jeton.', normalizer: 'trim')]
    #[Assert\Length(max: 80, maxMessage: 'Le nom ne peut pas dépasser {{ limit }} caractères.')]
    #[Groups(['jeton_mcp:read', 'jeton_mcp:write'])]
    private string $libelle = '';

    #[ORM\Column(length: 64, options: ['fixed' => true])]
    private string $empreinte = '';

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Groups(['jeton_mcp:read'])]
    private ?\DateTimeImmutable $creeLe = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    #[Groups(['jeton_mcp:read'])]
    private ?\DateTimeImmutable $expireLe = null;

    /** À l'heure près : voir JetonMcpHandler. */
    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['jeton_mcp:read'])]
    private ?\DateTimeImmutable $utiliseLe = null;

    /** Durée demandée à la création, en jours ; non conservée. */
    #[Assert\Choice(choices: self::DUREES, message: 'Choisissez une durée de 7, 30 ou 90 jours.')]
    #[Groups(['jeton_mcp:write'])]
    private int $dureeJours = 30;

    /** Jeton en clair, connu seulement pendant la requête de création. */
    #[Groups(['jeton_mcp:creation'])]
    private ?string $jeton = null;

    public static function calculerEmpreinte(#[\SensitiveParameter] string $jeton): string
    {
        return hash('sha256', $jeton);
    }

    /** Attribue le jeton à son propriétaire et tire sa valeur. */
    public function emettre(Personnel $personnel, \DateTimeImmutable $maintenant): static
    {
        $this->personnel = $personnel;
        $this->jeton = 'usmcp_'.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->empreinte = self::calculerEmpreinte($this->jeton);
        $this->creeLe = $maintenant;
        $this->expireLe = $maintenant->modify(sprintf('+%d days', $this->dureeJours));

        return $this;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPersonnel(): ?Personnel
    {
        return $this->personnel;
    }

    public function getLibelle(): string
    {
        return $this->libelle;
    }

    public function setLibelle(string $libelle): static
    {
        $this->libelle = trim($libelle);

        return $this;
    }

    public function getCreeLe(): ?\DateTimeImmutable
    {
        return $this->creeLe;
    }

    public function getExpireLe(): ?\DateTimeImmutable
    {
        return $this->expireLe;
    }

    public function getUtiliseLe(): ?\DateTimeImmutable
    {
        return $this->utiliseLe;
    }

    public function getDureeJours(): int
    {
        return $this->dureeJours;
    }

    public function setDureeJours(int $dureeJours): static
    {
        $this->dureeJours = $dureeJours;

        return $this;
    }

    public function getJeton(): ?string
    {
        return $this->jeton;
    }
}
