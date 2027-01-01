<?php

namespace App\Entity\Users;

use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\QueryParameter;
use App\ApiDto\Etudiant\EtudiantTrombinoscopeDto;
use App\Entity\Etudiant\EtudiantScolarite;
use App\Entity\Scolarite\ScolBac;
use App\Entity\Scolarite\ScolEvaluationRattrapage;
use App\Entity\Structure\StructureGroupe;
use App\Entity\Traits\EduSignTrait;
use App\Entity\Contracts\TimestampableInterface;
use App\Entity\Traits\TimestampableTrait;
use App\Entity\Traits\OldIdTrait;
use App\Entity\Traits\OptionTrait;
use App\Filter\EtudiantFilter;
use App\Repository\EtudiantRepository;
use App\State\Provider\Etudiant\EtudiantTrombinoscopeProvider;
use App\ValueObject\Adresse;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\Ignore;
use Symfony\Component\Serializer\Attribute\MaxDepth;

#[ORM\Entity(repositoryClass: EtudiantRepository::class)]
#[ApiResource(
    operations: [
        new Get(security: "is_granted('CAN_VIEW_ETUDIANT', object)", requirements: ['id' => '\d+'], normalizationContext: ['groups' => ['etudiant:detail', 'scolarite:light', 'bac:light', 'semestre:light', 'groupe:light', 'annee_univ:light']]),
        new Get(
            uriTemplate: '/scolarite/etudiant/{id}',
            security: "is_granted('CAN_VIEW_ETUDIANT', object)",
            requirements: ['id' => '\d+'],
            normalizationContext: ['groups' => ['etudiant:scolarite']],
        ),
        new GetCollection(normalizationContext: ['groups' => ['etudiant:detail', 'scolarite:light', 'bac:light', 'semestre:light', 'groupe:light', 'annee_univ:light']]),
        // Un étudiant modifie sa propre fiche : seuls ses coordonnées et ses liens (etudiant:write) sont modifiables.
        new Patch(requirements: ['id' => '\d+'], normalizationContext: ['groups' => ['etudiant:write']], denormalizationContext: ['groups' => ['etudiant:write']], securityMessage: 'Le mail personnel sert à réinitialiser le mot de passe de ce compte : seul l’étudiant peut le modifier.', securityPostDenormalize: "is_granted('CAN_EDIT_ETUDIANT', object)"),
    ],
    order: ['nom' => 'ASC'],
    parameters: [
        'departement' => new QueryParameter(filter: EtudiantFilter::class),
        'anneeUniversitaire' => new QueryParameter(filter: EtudiantFilter::class),
        'semestre' => new QueryParameter(filter: EtudiantFilter::class),
        'annee' => new QueryParameter(filter: EtudiantFilter::class),
        'groupe' => new QueryParameter(filter: EtudiantFilter::class),
        'sansScolarite' => new QueryParameter(filter: EtudiantFilter::class),
        'actif' => new QueryParameter(filter: EtudiantFilter::class),
        'anneeSortie' => new QueryParameter(filter: EtudiantFilter::class),
        'annee_sortie' => new QueryParameter(filter: EtudiantFilter::class),
        'nom' => new QueryParameter(filter: SearchFilter::class),
        'start' => new QueryParameter(filter: SearchFilter::class),
        'prenom' => new QueryParameter(filter: SearchFilter::class),
        'mailUniv' => new QueryParameter(filter: SearchFilter::class),
    ]
)]
class Etudiant implements UserInterface, PasswordAuthenticatedUserInterface, TimestampableInterface {
    use TimestampableTrait;
    use EduSignTrait;
    use OldIdTrait; //a supprimer après transfert
    use OptionTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['etudiant:detail', 'etudiant:light', 'scolarite-semestre:manage-groupes'])]
    private ?int $id = null;

    #[ORM\Column(length: 75)]
    #[Groups(['etudiant:detail'])]
    private string $username;

    #[ORM\Column(length: 255)]
    #[Groups(['etudiant:detail', 'etudiant:light'])]
    private string $mailUniv;

    // Lecture protégée. En écriture, API Platform évalue `security` sans objet : l'opération et securityPostDenormalize contrôlent.
    #[ApiProperty(security: "object === null or is_granted('CAN_VIEW_ETUDIANT_SENSIBLE', object)", securityPostDenormalize: "is_granted('CAN_EDIT_ETUDIANT_MAIL_PERSO', object)", extraProperties: ['throw_on_access_denied' => true])]
    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['etudiant:detail', 'etudiant:light', 'etudiant:write'])]
    private ?string $mailPerso = null;

    /** Ni lu ni écrit par l'API : seule la réinitialisation (SecurityController) le modifie. */
    #[Ignore]
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $password = null;

    #[ORM\Column(type: Types::JSON)]
    #[Groups(['etudiant:detail'])]
    private array $roles = [];

    #[ORM\Column(length: 75)]
    #[Groups(['etudiant:detail', 'etudiant:light', 'scolarite-semestre:manage-groupes'])]
    private string $prenom;

    #[ORM\Column(length: 75)]
    #[Groups(['etudiant:detail', 'etudiant:light', 'scolarite-semestre:manage-groupes'])]
    private string $nom;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['etudiant:detail', 'etudiant:scolarite', 'etudiant:light'])]
    private ?string $photoName = null;

    /**
     * @var Collection<int, EtudiantScolarite>
     */
    #[ORM\OneToMany(targetEntity: EtudiantScolarite::class, mappedBy: 'etudiant', orphanRemoval: true)]
    #[Groups(['etudiant:detail', 'etudiant:scolarite'])]
    #[MaxDepth(1)]
    private Collection $scolarites;

    // Lecture protégée. En écriture, API Platform évalue `security` sans objet : l'opération et securityPostDenormalize contrôlent.
    #[ApiProperty(security: "object === null or is_granted('CAN_VIEW_ETUDIANT_SENSIBLE', object)")]
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['etudiant:detail', 'etudiant:write'])]
    private ?array $adresseEtudiante = null; //faire un valueobject ?

    #[ApiProperty(security: "object === null or is_granted('CAN_VIEW_ETUDIANT_SENSIBLE', object)")]
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['etudiant:detail', 'etudiant:write'])]
    private ?array $adresseParentale = null; //faire un valueobject ?

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['etudiant:detail', 'etudiant:write'])]
    private ?string $site_perso = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['etudiant:detail'])]
    private ?string $site_univ = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Groups(['etudiant:detail', 'scolarite-semestre:manage-groupes', 'etudiant:scolarite', 'etudiant:light'])]
    private ?string $num_etudiant = null;

    #[ApiProperty(security: "is_granted('CAN_VIEW_ETUDIANT_SENSIBLE', object)")]
    #[ORM\Column(length: 20, nullable: true)]
    #[Groups(['etudiant:detail', 'etudiant:scolarite'])]
    private ?string $num_ine = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['etudiant:detail'])]
    private ?int $annee_bac = null;

    #[ApiProperty(security: "is_granted('CAN_VIEW_ETUDIANT_SENSIBLE', object)")]
    #[ORM\Column]
    #[Groups(['etudiant:detail'])]
    private ?bool $boursier = null;

    #[ApiProperty(security: "is_granted('CAN_VIEW_ETUDIANT_SENSIBLE', object)")]
    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['etudiant:detail'])]
    private ?string $amenagements_particuliers = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['etudiant:detail', 'etudiant:scolarite'])]
    private ?int $promotion = null;

    #[ORM\Column()]
    #[Groups(['etudiant:detail'])]
    private ?int $annee_sortie = 0;

    #[ApiProperty(security: "is_granted('CAN_VIEW_ETUDIANT_SENSIBLE', object)")]
    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['etudiant:detail'])]
    private ?\DateTimeInterface $date_naissance = null;

    #[ApiProperty(security: "object === null or is_granted('CAN_VIEW_ETUDIANT_SENSIBLE', object)")]
    #[ORM\Column(length: 20, nullable: true)]
    #[Groups(['etudiant:detail', 'etudiant:write', 'etudiant:light'])]
    private ?string $tel1 = null;

    #[ApiProperty(security: "object === null or is_granted('CAN_VIEW_ETUDIANT_SENSIBLE', object)")]
    #[ORM\Column(length: 20, nullable: true)]
    #[Groups(['etudiant:detail', 'etudiant:write', 'etudiant:light'])]
    private ?string $tel2 = null;

    #[ApiProperty(security: "is_granted('CAN_VIEW_ETUDIANT_SENSIBLE', object)")]
    #[ORM\Column(length: 150, nullable: true)]
    #[Groups(['etudiant:detail'])]
    private ?string $lieu_naissance = null;

    /** Ouvre l'accès aux modules : attribué par EtudiantApplicationsController, jamais par l'étudiant. */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['etudiant:detail', 'etudiant:light'])]
    private ?array $applications = null;

    /**
     * @var Collection<int, StructureGroupe>
     */
    #[ORM\ManyToMany(targetEntity: StructureGroupe::class, inversedBy: 'etudiants')]
    #[Groups(['etudiant:detail'])]
    private Collection $groupes;

    #[ORM\ManyToOne(inversedBy: 'etudiants')]
    #[Groups(['etudiant:detail', 'etudiant:light', 'scolarite-semestre:manage-groupes'])]
    private ?ScolBac $bac = null;

    /**
     * @var Collection<int, ScolEvaluationRattrapage>
     */
    #[ORM\OneToMany(targetEntity: ScolEvaluationRattrapage::class, mappedBy: 'etudiant', orphanRemoval: true)]
    private Collection $scolEvaluationRattrapages;

    public function __construct()
    {
        $this->scolarites = new ArrayCollection();
        $this->groupes = new ArrayCollection();
        $this->scolEvaluationRattrapages = new ArrayCollection();
        $this->setOpt([]);
    }

    public function getMails(): array
    {
        return [$this->mailUniv];
    }

    public function getTypeUser(): ?string
    {
        return 'etudiant';
    }

    public function __toString(): string
    {
        return $this->prenom . ' ' . $this->nom;
    }

    public function eraseCredentials(): void
    {
    }

    public function getUserIdentifier(): string
    {
        return $this->username;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function setUsername(string $username): static
    {
        $this->username = $username;

        return $this;
    }

    public function getMailUniv(): ?string
    {
        return $this->mailUniv;
    }

    public function setMailUniv(string $mailUniv): static
    {
        $this->mailUniv = $mailUniv;

        return $this;
    }

    public function getMailPerso(): ?string
    {
        return $this->mailPerso;
    }

    public function setMailPerso(?string $mailPerso): static
    {
        $this->mailPerso = $mailPerso;

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(?string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function getRoles(): array
    {
        return array_values($this->roles);
    }

    public function setRoles(array $roles): static
    {
        $this->roles = array_values($roles);

        return $this;
    }

    public function getPrenom(): ?string
    {
        return $this->prenom;
    }

    public function setPrenom(string $prenom): static
    {
        $this->prenom = $prenom;

        return $this;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    #[Groups(['etudiant:detail', 'etudiant:light'])]
    public function getPhotoName(): ?string
    {
        return $this->photoName;
    }

    public function setPhotoName(?string $photoName): static
    {
        $this->photoName = $photoName;

        return $this;
    }

    /**
     * @return Collection<int, EtudiantScolarite>
     */
    public function getScolarites(): Collection
    {
        return $this->scolarites;
    }

    public function addScolarite(EtudiantScolarite $scolarite): static
    {
        if (!$this->scolarites->contains($scolarite)) {
            $this->scolarites->add($scolarite);
            $scolarite->setEtudiant($this);
        }

        return $this;
    }

    public function removeScolarite(EtudiantScolarite $scolarite): static
    {
        if ($this->scolarites->removeElement($scolarite)) {
            // set the owning side to null (unless already changed)
            if ($scolarite->getEtudiant() === $this) {
                $scolarite->setEtudiant(null);
            }
        }

        return $this;
    }

    public function setAdresseEtudiante(Adresse|array|null $adresse): static
    {
        if ($adresse instanceof Adresse) {
            $this->adresseEtudiante = $adresse->toArray();
        } elseif (is_array($adresse)) {
            $this->adresseEtudiante = Adresse::fromArray($adresse)?->toArray();
        } else {
            $this->adresseEtudiante = null;
        }

        return $this;
    }

    public function getAdresseEtudiante(): ?Adresse
    {
        return Adresse::fromArray($this->adresseEtudiante);
    }

    public function setAdresseParentale(Adresse|array|null $adresse): static
    {
        if ($adresse instanceof Adresse) {
            $this->adresseParentale = $adresse->toArray();
        } elseif (is_array($adresse)) {
            $this->adresseParentale = Adresse::fromArray($adresse)?->toArray();
        } else {
            $this->adresseParentale = null;
        }

        return $this;
    }

    public function getAdresseParentale(): ?Adresse
    {
        return Adresse::fromArray($this->adresseParentale);
    }

    #[Groups(['etudiant:detail', 'etudiant:light'])]
    public function getApplications(): ?array
    {
        $apps = $this->applications;
        if (is_string($apps)) {
            $apps = json_decode($apps, true);
        }
        if (!is_array($apps) || empty($apps)) {
            return ['intranet'];
        }
        return array_values(array_unique(array_map(function ($app) {
            $low = strtolower(trim((string) $app));
            return $low === 'intranet' ? 'intranet' : $low;
        }, $apps)));
    }

    public function setApplications(?array $applications): static
    {
        $this->applications = $applications;

        return $this;
    }

    public function getSitePerso(): ?string
    {
        return $this->site_perso;
    }

    public function setSitePerso(?string $site_perso): static
    {
        $this->site_perso = $site_perso;

        return $this;
    }

    public function getSiteUniv(): ?string
    {
        return $this->site_univ;
    }

    public function setSiteUniv(?string $site_univ): static
    {
        $this->site_univ = $site_univ;

        return $this;
    }

    #[Groups(['etudiant:detail', 'etudiant:light'])]
    public function getNumEtudiant(): ?string
    {
        return $this->num_etudiant;
    }

    public function setNumEtudiant(?string $num_etudiant): static
    {
        $this->num_etudiant = $num_etudiant;

        return $this;
    }

    public function getNumIne(): ?string
    {
        return $this->num_ine;
    }

    public function setNumIne(?string $num_ine): static
    {
        $this->num_ine = $num_ine;

        return $this;
    }

    public function getAnneeBac(): ?int
    {
        return $this->annee_bac;
    }

    public function setAnneeBac(?int $annee_bac): static
    {
        $this->annee_bac = $annee_bac;

        return $this;
    }

    public function isBoursier(): ?bool
    {
        return $this->boursier;
    }

    public function setBoursier(bool $boursier): static
    {
        $this->boursier = $boursier;

        return $this;
    }

    public function getAmenagementsParticuliers(): ?string
    {
        return $this->amenagements_particuliers;
    }

    public function setAmenagementsParticuliers(?string $amenagements_particuliers): static
    {
        $this->amenagements_particuliers = $amenagements_particuliers;

        return $this;
    }

    public function getPromotion(): ?int
    {
        return $this->promotion;
    }

    public function setPromotion(?int $promotion): static
    {
        $this->promotion = $promotion;

        return $this;
    }

    public function getAnneeSortie(): ?int
    {
        return $this->annee_sortie;
    }

    public function setAnneeSortie(?int $annee_sortie): static
    {
        $this->annee_sortie = $annee_sortie;

        return $this;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'demandeur_emploi' => false,
            'login_specifique' => null,
            'formation_continue' => false,
            'intitule_securite_sociale' => null,
            'adresse_securite_sociale' => null,
        ]);

        $resolver->setAllowedTypes('demandeur_emploi', 'bool');
        $resolver->setAllowedTypes('login_specifique', ['null', 'string']);
        $resolver->setAllowedTypes('formation_continue', 'bool');
        $resolver->setAllowedTypes('intitule_securite_sociale', ['null', 'string']);
        $resolver->setAllowedTypes('adresse_securite_sociale', ['null', 'string']);
    }

    public function getDateNaissance(): ?\DateTimeInterface
    {
        return $this->date_naissance;
    }

    public function setDateNaissance(?\DateTimeInterface $date_naissance): static
    {
        $this->date_naissance = $date_naissance;

        return $this;
    }

    public function getTel1(): ?string
    {
        return $this->tel1;
    }

    public function setTel1(?string $tel1): static
    {
        $this->tel1 = $tel1;

        return $this;
    }

    public function getTel2(): ?string
    {
        return $this->tel2;
    }

    public function setTel2(?string $tel2): static
    {
        $this->tel2 = $tel2;

        return $this;
    }

    public function getLieuNaissance(): ?string
    {
        return $this->lieu_naissance;
    }

    public function setLieuNaissance(?string $lieu_naissance): static
    {
        $this->lieu_naissance = $lieu_naissance;

        return $this;
    }

    /**
     * @return Collection<int, StructureGroupe>
     */
    public function getGroupes(): Collection
    {
        return $this->groupes;
    }

    public function addGroupe(StructureGroupe $groupe): static
    {
        if (!$this->groupes->contains($groupe)) {
            $this->groupes->add($groupe);
        }

        return $this;
    }

    public function removeGroupe(StructureGroupe $groupe): static
    {
        $this->groupes->removeElement($groupe);

        return $this;
    }

    public function getBac(): ?ScolBac
    {
        return $this->bac;
    }

    public function setBac(?ScolBac $bac): static
    {
        $this->bac = $bac;

        return $this;
    }

    #[Groups(['etudiant:detail', 'etudiant:light', 'scolarite-semestre:absence', 'absence:administration', 'justificatif:administration', 'etudiant:scolarite'])]
    public function getDisplay(): string
    {
        return $this->getPrenom() . ' ' . $this->getNom();
    }

    public function getDisplayPr(): string
    {
        return mb_strtoupper($this->getNom()) . ' ' . ucfirst($this->getPrenom());
    }

    public function getAdresse(): ?Adresse
    {
        return $this->getAdresseEtudiante() ?? $this->getAdresseParentale();
    }


    public function getIntituleSecuriteSociale(): ?string
    {
        return $this->getOpt()['intitule_securite_sociale'] ?? null;
    }

    public function getAdresseSecuriteSociale(): ?string
    {
        return $this->getOpt()['adresse_securite_sociale'] ?? null;
    }

    public function getCivilite(): ?string
    {
        return $this->getOpt()['civilite'] ?? 'M.';
    }

    /**
     * @return Collection<int, ScolEvaluationRattrapage>
     */
    public function getScolEvaluationRattrapages(): Collection
    {
        return $this->scolEvaluationRattrapages;
    }

    public function addScolEvaluationRattrapage(ScolEvaluationRattrapage $scolEvaluationRattrapage): static
    {
        if (!$this->scolEvaluationRattrapages->contains($scolEvaluationRattrapage)) {
            $this->scolEvaluationRattrapages->add($scolEvaluationRattrapage);
            $scolEvaluationRattrapage->setEtudiant($this);
        }

        return $this;
    }

    public function removeScolEvaluationRattrapage(ScolEvaluationRattrapage $scolEvaluationRattrapage): static
    {
        if ($this->scolEvaluationRattrapages->removeElement($scolEvaluationRattrapage)) {
            // set the owning side to null (unless already changed)
            if ($scolEvaluationRattrapage->getEtudiant() === $this) {
                $scolEvaluationRattrapage->setEtudiant(null);
            }
        }

        return $this;
    }
}
