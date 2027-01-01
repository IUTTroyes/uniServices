<?php

declare(strict_types=1);

namespace App\Entity;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Patch;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Repository\PreferenceAffichageRepository;
use App\Security\PreferenceAffichageVoter;
use App\State\Provider\PreferenceAffichageProvider;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Réglages d'affichage (confort de lecture) de la personne connectée, sur toutes les applications.
 * Seuls des réglages sont enregistrés : jamais un handicap ni le profil choisi, qui seraient des données de santé.
 */
#[ORM\Entity(repositoryClass: PreferenceAffichageRepository::class)]
#[ApiResource(
    operations: [
        new Get(
            uriTemplate: '/preference_affichage/moi',
            security: "is_granted('".PreferenceAffichageVoter::EDIT."', object)",
            provider: PreferenceAffichageProvider::class,
        ),
        // Sans identifiant dans l’URL, API Platform ne lit pas l’objet avant une écriture : read le force.
        new Patch(
            uriTemplate: '/preference_affichage/moi',
            read: true,
            security: "is_granted('".PreferenceAffichageVoter::EDIT."', object)",
            provider: PreferenceAffichageProvider::class,
        ),
    ],
    normalizationContext: ['groups' => ['preference_affichage:read'], 'skip_null_values' => false],
    denormalizationContext: ['groups' => ['preference_affichage:write']],
)]
class PreferenceAffichage
{
    public const THEMES = ['clair', 'sombre'];
    public const TAILLES_TEXTE = ['normale', 'grande', 'tres_grande'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(unique: true, nullable: true, onDelete: 'CASCADE')]
    private ?Personnel $personnel = null;

    #[ORM\OneToOne]
    #[ORM\JoinColumn(unique: true, nullable: true, onDelete: 'CASCADE')]
    private ?Etudiant $etudiant = null;

    /** null : aucun thème choisi. */
    #[ORM\Column(length: 10, nullable: true)]
    #[Assert\Choice(choices: self::THEMES)]
    #[Groups(['preference_affichage:read', 'preference_affichage:write'])]
    private ?string $theme = null;

    #[ORM\Column(length: 12)]
    #[Assert\Choice(choices: self::TAILLES_TEXTE)]
    #[Groups(['preference_affichage:read', 'preference_affichage:write'])]
    private string $tailleTexte = 'normale';

    #[ORM\Column]
    #[Groups(['preference_affichage:read', 'preference_affichage:write'])]
    private bool $liensSoulignes = false;

    #[ORM\Column]
    #[Groups(['preference_affichage:read', 'preference_affichage:write'])]
    private bool $espacementTexte = false;

    #[ORM\Column]
    #[Groups(['preference_affichage:read', 'preference_affichage:write'])]
    private bool $reduireAnimations = false;

    public static function pour(Personnel|Etudiant $proprietaire): self
    {
        $preference = new self();
        $preference->personnel = $proprietaire instanceof Personnel ? $proprietaire : null;
        $preference->etudiant = $proprietaire instanceof Etudiant ? $proprietaire : null;

        return $preference;
    }

    public function getId(): ?int { return $this->id; }

    public function getProprietaire(): Personnel|Etudiant|null { return $this->personnel ?? $this->etudiant; }

    /** Faux tant que la personne n'a rien enregistré : l'interface garde alors ses réglages locaux. */
    #[Groups(['preference_affichage:read'])]
    public function isEnregistre(): bool { return $this->id !== null; }

    public function getTheme(): ?string { return $this->theme; }
    public function setTheme(?string $theme): static { $this->theme = $theme; return $this; }

    public function getTailleTexte(): string { return $this->tailleTexte; }
    public function setTailleTexte(string $tailleTexte): static { $this->tailleTexte = $tailleTexte; return $this; }

    public function isLiensSoulignes(): bool { return $this->liensSoulignes; }
    public function setLiensSoulignes(bool $liensSoulignes): static { $this->liensSoulignes = $liensSoulignes; return $this; }

    public function isEspacementTexte(): bool { return $this->espacementTexte; }
    public function setEspacementTexte(bool $espacementTexte): static { $this->espacementTexte = $espacementTexte; return $this; }

    public function isReduireAnimations(): bool { return $this->reduireAnimations; }
    public function setReduireAnimations(bool $reduireAnimations): static { $this->reduireAnimations = $reduireAnimations; return $this; }
}
