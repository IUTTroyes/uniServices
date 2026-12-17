<?php

namespace App\Entity\Users;

use ApiPlatform\Doctrine\Orm\Filter\SearchFilter;
use ApiPlatform\Doctrine\Orm\Filter\OrderFilter;
use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\Metadata\Post;
use App\Entity\Edt\EdtEvent;
use App\Entity\Scolarite\ScolEvaluationRattrapage;
use App\Entity\Structure\StructureService;
use App\State\Provider\Personnel\PersonnelConfigProvider;
use App\State\Provider\Personnel\PersonnelCountProvider;
use HelpdeskBundle\Entity\HelpdeskTicket;
use IntranetBundle\Entity\Etudiant\EtudiantAbsence;
use App\Entity\Personnel\PersonnelEnseignantHrs;
use IntranetBundle\Entity\Previsionnel\Previsionnel;
use App\Entity\Scolarite\ScolEvaluation;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Structure\StructureDiplome;
use App\Entity\Contracts\TimestampableInterface;
use App\Entity\Traits\TimestampableTrait;
use App\Entity\Traits\OldIdTrait;
use App\Enum\CategoriePersonnelEnum;
use App\Enum\StatutEnum;
use App\Filter\PersonnelFilter;
use App\Repository\PersonnelRepository;
use App\ValueObject\Adresse;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity(repositoryClass: PersonnelRepository::class)]
#[UniqueEntity(fields: ['username'], message: 'Ce login est déjà utilisé par un autre personnel.')]
#[UniqueEntity(fields: ['mailUniv'], message: 'Ce mail universitaire est déjà utilisé par un autre personnel.')]
#[UniqueEntity(fields: ['numeroHarpege'], message: 'Ce code RH est déjà utilisé par un autre personnel.')]
#[ApiResource(
    operations: [
        // Les étudiants ne lisent pas les fiches du personnel (PersonnelVoter::canViewPersonnel).
        new Get(normalizationContext: ['groups' => ['personnel:detail']], security: "is_granted('CAN_VIEW_PERSONNEL')"),
        new Get(
            uriTemplate: '/count/personnels',
            paginationEnabled: false,
            security: "is_granted('CAN_VIEW_PERSONNEL')",
            provider: PersonnelCountProvider::class,
        ),
        new GetCollection(normalizationContext: ['groups' => ['personnel:detail']], security: "is_granted('CAN_VIEW_PERSONNEL')"),
        new GetCollection(
            uriTemplate: '/liste/personnels',
            normalizationContext: ['groups' => ['personnel:liste']],
            security: "is_granted('CAN_VIEW_PERSONNEL')",
        ),
        new GetCollection(
            uriTemplate: '/config/personnels',
            normalizationContext: ['groups' => ['personnel:config']],
            // Gestion des accès : super administrateur, ou ROLE_ETAB_ADMIN de l'établissement du contexte (PersonnelConfigProvider).
            security: "is_granted('CONFIGURATION_ACCES')",
            provider: PersonnelConfigProvider::class
        ),
        // Les affectations et leurs permissions ont des opérations dédiées.
        new Post(
            denormalizationContext: ['ignored_attributes' => ['departementsPersonnel', 'etablissementsPersonnel', 'structureServices', 'instancePermissions', 'instancePackages']],
            securityPostDenormalize: "is_granted('CAN_EDIT_PERSONNEL', object)",
        ),
        new Patch(
            denormalizationContext: ['ignored_attributes' => ['departementsPersonnel', 'etablissementsPersonnel', 'structureServices', 'instancePermissions', 'instancePackages']],
            security: "is_granted('CAN_EDIT_PERSONNEL', object)",
            securityPostDenormalize: "is_granted('CAN_EDIT_PERSONNEL', object)",
        ),
        new Delete(security: "is_granted('CAN_DELETE_PERSONNEL', object)"),
    ],
    order: ['nom' => 'ASC'],
    parameters: [
        'departement' => new QueryParameter(filter: PersonnelFilter::class),
        'enseignement' => new QueryParameter(filter: PersonnelFilter::class),
        'enseignant' => new QueryParameter(filter: PersonnelFilter::class),
        'biatss' => new QueryParameter(filter: PersonnelFilter::class),
        'nom' => new QueryParameter(filter: PersonnelFilter::class),
        'prenom' => new QueryParameter(filter: PersonnelFilter::class),
        'mailUniv' => new QueryParameter(filter: PersonnelFilter::class),
        'statut' => new QueryParameter(filter: PersonnelFilter::class),
        'username' => new QueryParameter(filter: PersonnelFilter::class),
        'numeroHarpege' => new QueryParameter(filter: PersonnelFilter::class),
        'structureServices' => new QueryParameter(filter: SearchFilter::class),
        'order[nom]' => new QueryParameter(filter: OrderFilter::class),
        'order[prenom]' => new QueryParameter(filter: OrderFilter::class),
        'order[mailUniv]' => new QueryParameter(filter: OrderFilter::class),
        'order[username]' => new QueryParameter(filter: OrderFilter::class),
        'order[numeroHarpege]' => new QueryParameter(filter: OrderFilter::class),
    ]
)]
class Personnel implements UserInterface, PasswordAuthenticatedUserInterface, TimestampableInterface {
    use TimestampableTrait;
    use OldIdTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['personnel:detail', 'personnel:light', 'departement:read', 'previsionnel:read', 'previsionnel_semestre:read', 'previsionnel_personnel:read', 'edt_event:read:agenda', 'evaluation:init', 'departement_personnel:read', 'stage_etudiant:read', 'personnel:config', 'stage_periode:read', 'finance:read'])]
    private ?int $id = null;

    #[ORM\Column(length: 75)]
    #[Groups(['personnel:detail', 'personnel:config'])]
    private string $username;

    #[ORM\Column(length: 255)]
    #[Groups(['personnel:detail', 'personnel:light', 'stage_periode:read', 'departement_personnel:read', 'personnel:config', 'finance:read'])]
    private string $mailUniv;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $password = null;

    #[ORM\Column(length: 75)]
    #[Groups(['personnel:detail', 'personnel:light', 'stage_periode:read', 'previsionnel:read', 'enseignement:read', 'previsionnel_semestre:read', 'previsionnel_enseignement:read', 'personnel:liste', 'departement_personnel:read', 'stage_etudiant:read', 'personnel:config', 'finance:read'])]
    private string $prenom;

    #[ORM\Column(length: 75)]
    #[Groups(['personnel:detail', 'personnel:light', 'stage_periode:read', 'previsionnel:read', 'enseignement:read', 'previsionnel_semestre:read', 'previsionnel_enseignement:read', 'personnel:liste', 'departement_personnel:read', 'stage_etudiant:read', 'personnel:config', 'finance:read'])]
    private string $nom;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['personnel:detail', 'edt_event:read:agenda', 'personnel:liste'])]
    private ?string $photoName = null;

    /**
     * @var Collection<int, StructureDiplome>
     */
    #[ORM\OneToMany(targetEntity: StructureDiplome::class, mappedBy: 'responsableDiplome')]
    #[Groups(['personnel:detail', 'personnel:config'])]
    private Collection $responsableDiplome;

    /**
     * @var Collection<int, StructureDiplome>
     */
    #[ORM\OneToMany(targetEntity: StructureDiplome::class, mappedBy: 'assistantDiplome')]
    #[Groups(['personnel:detail', 'personnel:config'])]
    private Collection $assistantDiplome;

    // Coordonnées personnelles : la personne elle-même et ceux qui peuvent modifier sa fiche.
    #[ApiProperty(security: "is_granted('CAN_EDIT_PERSONNEL', object)")]
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['personnel:detail'])]
    private ?array $adressePersonnelle = null;

    /**
     * @var Collection<int, StructureDepartementPersonnel>
     */
    #[ORM\OneToMany(targetEntity: StructureDepartementPersonnel::class, mappedBy: 'personnel', orphanRemoval: true)]
    #[Groups(['personnel:detail', 'personnel:config'])]
    private Collection $departementsPersonnel;

    /**
     * @var Collection<int, EtudiantAbsence>
     */
    // Relation inverse déclarée par IntranetBundle (Doctrine\AssociationsNoyauListener) quand le module est actif.
    private ?Collection $absences = null;

    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['personnel:detail'])]
    private ?array $idEduSign = null;

    /**
     * @var Collection<int, ScolEvaluation>
     */
    #[ORM\ManyToMany(targetEntity: ScolEvaluation::class, mappedBy: 'personnelAutorise')]
    #[Groups(['personnel:detail'])]
    private Collection $evaluations;

    /**
     * @var Collection<int, EdtEvent>
     */
    #[ORM\OneToMany(targetEntity: EdtEvent::class, mappedBy: 'personnel')]
    #[Groups(['edt:detail'])]
    private Collection $events;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['personnel:detail'])]
    private ?string $entreprise = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Groups(['personnel:detail'])]
    private ?string $telBureau = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['personnel:detail'])]
    private ?array $domaines = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['personnel:detail'])]
    private ?string $bureau = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['personnel:detail', 'personnel:liste', 'personnel:config'])]
    private ?int $numeroHarpege = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['personnel:detail', 'previsionnel_personnel:read', 'previsionnel_all_personnels:read'])]
    private ?int $nbHeuresService = null;

    // Coordonnées personnelles : la personne elle-même et ceux qui peuvent modifier sa fiche.
    #[ApiProperty(security: "is_granted('CAN_EDIT_PERSONNEL', object)")]
    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['personnel:detail'])]
    private ?string $mailPerso = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['personnel:detail'])]
    private ?string $sitePerso = null;

    #[ORM\Column(length: 255, nullable: true)]
    #[Groups(['personnel:detail'])]
    private ?string $siteUniv = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['personnel:detail', 'personnel:liste'])]
    private ?string $responsabilites = null;

    #[ORM\Column(length: 50, nullable: true)]
    #[Groups(['personnel:detail'])]
    private ?string $posteInterne = null;

    #[ORM\Column(length: 15, nullable: true, enumType: StatutEnum::class)]
    #[Groups(['personnel:detail', 'previsionnel_personnel:read', 'previsionnel_all_personnels:read', 'personnel:liste', 'departement_personnel:read', 'personnel:config'])]
    private ?StatutEnum $statut = null;

    /** Catégorie statutaire ; null tant qu'elle n'est pas renseignée. */
    #[ORM\Column(length: 15, nullable: true, enumType: CategoriePersonnelEnum::class)]
    #[ApiProperty(securityPostDenormalize: "is_granted('CAN_EDIT_PERSONNEL_CATEGORIE', object)")]
    #[Groups(['personnel:detail', 'personnel:liste', 'departement_personnel:read', 'personnel:config'])]
    private ?CategoriePersonnelEnum $categorie = null;

    #[ORM\Column(length: 10, nullable: true)]
    #[Groups(['personnel:detail'])]
    private ?string $initiales = null;

    #[ORM\Column(nullable: true)]
    #[Groups(['personnel:detail'])]
    private ?array $contraintesEdt = null;

    /**
     * @var Collection<int, Previsionnel>
     */
    // Relation inverse déclarée par IntranetBundle (Doctrine\AssociationsNoyauListener) quand le module est actif.
    #[Groups(['previsionnel:detail'])]
    private ?Collection $previsionnels = null;

    /**
     * @var Collection<int, PersonnelEnseignantHrs>
     */
    #[ORM\OneToMany(targetEntity: PersonnelEnseignantHrs::class, mappedBy: 'personnel', orphanRemoval: true)]
    #[Groups(['personnel:detail'])]
    private Collection $enseignantHrs;

    /**
     * @var Collection<int, HelpdeskTicket>
     */
    // Relation inverse déclarée par HelpdeskBundle (Doctrine\AssociationsNoyauListener) quand le module est actif.
    private ?Collection $helpdeskTickets = null;

    /**
     * @var Collection<int, StructureService>
     */
    #[ORM\ManyToMany(targetEntity: StructureService::class, mappedBy: 'personnel')]
    #[Groups(['personnel:detail', 'personnel:config'])]
    private Collection $structureServices;

    /**
     * @var Collection<int, ScolEvaluationRattrapage>
     */
    #[ORM\OneToMany(targetEntity: ScolEvaluationRattrapage::class, mappedBy: 'personnel')]
    private Collection $scolEvaluationRattrapages;

    /** @var Collection<int, \App\Entity\Personnel\PersonnelEtablissement> */
    #[ORM\OneToMany(mappedBy: 'personnel', targetEntity: \App\Entity\Personnel\PersonnelEtablissement::class)]
    private Collection $etablissementsPersonnel;

    #[ORM\Column(type: 'json')]
    private array $instancePermissions = [];

    #[ORM\Column(type: 'json')]
    private array $instancePackages = [];

    public function getEtablissementsPersonnel(): Collection
    {
        return $this->etablissementsPersonnel;
    }

    public function addEtablissementPersonnel(\App\Entity\Personnel\PersonnelEtablissement $affectation): static
    {
        if (!$this->etablissementsPersonnel->contains($affectation)) {
            $this->etablissementsPersonnel->add($affectation);
            $affectation->setPersonnel($this);
        }
        return $this;
    }

    public function appartientAEtablissement(\App\Entity\Etablissement $etablissement): bool
    {
        foreach ($this->etablissementsPersonnel as $affectation) {
            $assigned = $affectation->getEtablissement();
            if ($assigned === $etablissement || ($etablissement->getId() !== null
                && $assigned?->getId() === $etablissement->getId())) {
                return true;
            }
        }
        return false;
    }

    public function getInstancePermissions(): array { return $this->instancePermissions; }
    public function setInstancePermissions(array $permissions): static { $this->instancePermissions = $permissions; return $this; }
    public function getInstancePackages(): array { return $this->instancePackages; }
    public function setInstancePackages(array $packages): static { $this->instancePackages = $packages; return $this; }

    public function __construct()
    {
        $this->responsableDiplome = new ArrayCollection();
        $this->assistantDiplome = new ArrayCollection();
        $this->departementsPersonnel = new ArrayCollection();
        $this->etablissementsPersonnel = new ArrayCollection();
        $this->absences = new ArrayCollection();
        $this->evaluations = new ArrayCollection();
        $this->events = new ArrayCollection();
        $this->previsionnels = new ArrayCollection();
        $this->enseignantHrs = new ArrayCollection();
        $this->helpdeskTickets = new ArrayCollection();
        $this->structureServices = new ArrayCollection();
        $this->scolEvaluationRattrapages = new ArrayCollection();
    }

    public function getMails(): array
    {
        return [$this->mailUniv];
    }

    public function getTypeUser(): ?string
    {
        return 'personnel';
    }

    public function __toString(): string
    {
        return $this->prenom . ' ' . $this->nom;
    }

    public function eraseCredentials(): void {}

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
        $activeDepartementPersonnel = null;
        foreach ($this->departementsPersonnel as $departementPersonnel) {
            if ($departementPersonnel->isDefaut()) {
                $activeDepartementPersonnel = $departementPersonnel;
                break;
            }
        }

        if (null === $activeDepartementPersonnel) {
            $first = $this->departementsPersonnel->first();
            $activeDepartementPersonnel = false !== $first ? $first : null;
        }

        if (null === $activeDepartementPersonnel) {
            return [];
        }

        return array_values(array_unique(array_diff(array_map('strval', $activeDepartementPersonnel->getPermissions()), ['ROLE_RESP_PARCOURS'])));
    }

    public function getPrenom(): ?string
    {
        return $this->prenom;
    }

    public function setPrenom(string $prenom): static
    {
        $this->prenom = ucwords(mb_strtolower($prenom));

        return $this;
    }

    public function getNom(): ?string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = mb_strtoupper($nom);

        return $this;
    }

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
     * @return Collection<int, StructureDiplome>
     */
    public function getResponsableDiplome(): Collection
    {
        return $this->responsableDiplome;
    }

    public function addResponsableDiplome(StructureDiplome $responsableDiplome): static
    {
        if (!$this->responsableDiplome->contains($responsableDiplome)) {
            $this->responsableDiplome->add($responsableDiplome);
            $responsableDiplome->setResponsableDiplome($this);
        }

        return $this;
    }

    public function removeResponsableDiplome(StructureDiplome $responsableDiplome): static
    {
        if ($this->responsableDiplome->removeElement($responsableDiplome)) {
            // set the owning side to null (unless already changed)
            if ($responsableDiplome->getResponsableDiplome() === $this) {
                $responsableDiplome->setResponsableDiplome(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, StructureDiplome>
     */
    public function getAssistantDiplome(): Collection
    {
        return $this->assistantDiplome;
    }

    public function addAssistantDiplome(StructureDiplome $assistantDiplome): static
    {
        if (!$this->assistantDiplome->contains($assistantDiplome)) {
            $this->assistantDiplome->add($assistantDiplome);
            $assistantDiplome->setAssistantDiplome($this);
        }

        return $this;
    }

    public function removeAssistantDiplome(StructureDiplome $assistantDiplome): static
    {
        if ($this->assistantDiplome->removeElement($assistantDiplome)) {
            // set the owning side to null (unless already changed)
            if ($assistantDiplome->getAssistantDiplome() === $this) {
                $assistantDiplome->setAssistantDiplome(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, StructureDepartementPersonnel>
     */
    public function getDepartementsPersonnel(): Collection
    {
        return $this->departementsPersonnel;
    }

    public function addDepartementPersonnel(StructureDepartementPersonnel $departementPersonnel): static
    {
        if (!$this->departementsPersonnel->contains($departementPersonnel)) {
            $this->departementsPersonnel->add($departementPersonnel);
            $departementPersonnel->setPersonnel($this);
        }

        return $this;
    }

    public function removeDepartementPersonnel(StructureDepartementPersonnel $departementPersonnel): static
    {
        if ($this->departementsPersonnel->removeElement($departementPersonnel)) {
            // set the owning side to null (unless already changed)
            if ($departementPersonnel->getPersonnel() === $this) {
                $departementPersonnel->setPersonnel(null);
            }
        }

        return $this;
    }

    public function setAdressePersonnelle(Adresse|array|null $adresse): static
    {
        if ($adresse instanceof Adresse) {
            $this->adressePersonnelle = $adresse->toArray();
        } elseif (is_array($adresse)) {
            $this->adressePersonnelle = Adresse::fromArray($adresse)?->toArray();
        } else {
            $this->adressePersonnelle = null;
        }

        return $this;
    }

    public function getAdressePersonnelle(): ?Adresse
    {
        return Adresse::fromArray($this->adressePersonnelle);
    }

    /**
     * @return Collection<int, EtudiantAbsence>
     */
    public function getAbsences(): Collection
    {
        return $this->absences ??= new ArrayCollection();
    }

    public function addAbsence(EtudiantAbsence $absence): static
    {
        if (!$this->getAbsences()->contains($absence)) {
            $this->getAbsences()->add($absence);
            $absence->setPersonnel($this);
        }

        return $this;
    }

    public function removeAbsence(EtudiantAbsence $absence): static
    {
        if ($this->getAbsences()->removeElement($absence)) {
            // set the owning side to null (unless already changed)
            if ($absence->getPersonnel() === $this) {
                $absence->setPersonnel(null);
            }
        }

        return $this;
    }

    public function getIdEduSign(): ?array
    {
        return $this->idEduSign;
    }

    public function setIdEduSign(?array $idEduSign): void
    {
        $this->idEduSign = $idEduSign;
    }

    /**
     * @return Collection<int, ScolEvaluation>
     */
    public function getEvaluations(): Collection
    {
        return $this->evaluations;
    }

    public function addEvaluation(ScolEvaluation $evaluation): static
    {
        if (!$this->evaluations->contains($evaluation)) {
            $this->evaluations->add($evaluation);
            $evaluation->addPersonnelAutorise($this);
        }

        return $this;
    }

    public function removeEvaluation(ScolEvaluation $evaluation): static
    {
        if ($this->evaluations->removeElement($evaluation)) {
            $evaluation->removePersonnelAutorise($this);
        }

        return $this;
    }

    /**
     * @return Collection<int, EdtEvent>
     */
    public function getEvents(): Collection
    {
        return $this->events;
    }

    public function addEvent(EdtEvent $event): static
    {
        if (!$this->events->contains($event)) {
            $this->events->add($event);
            $event->setPersonnel($this);
        }

        return $this;
    }

    public function removeEvent(EdtEvent $event): static
    {
        if ($this->events->removeElement($event)) {
            // set the owning side to null (unless already changed)
            if ($event->getPersonnel() === $this) {
                $event->setPersonnel(null);
            }
        }

        return $this;
    }

    public function getEntreprise(): ?string
    {
        return $this->entreprise;
    }

    public function setEntreprise(?string $entreprise): static
    {
        $this->entreprise = $entreprise;

        return $this;
    }

    public function getTelBureau(): ?string
    {
        return $this->telBureau;
    }

    public function setTelBureau(?string $telBureau): static
    {
        $this->telBureau = $telBureau;

        return $this;
    }

    public function getDomaines(): ?array
    {
        return $this->domaines;
    }

    public function setDomaines(?array $domaines): static
    {
        $this->domaines = $domaines;

        return $this;
    }

    public function getBureau(): ?string
    {
        return $this->bureau;
    }

    public function setBureau(?string $bureau): static
    {
        $this->bureau = $bureau;

        return $this;
    }

    public function getNumeroHarpege(): ?int
    {
        return $this->numeroHarpege;
    }

    public function setNumeroHarpege(?int $numeroHarpege): static
    {
        $this->numeroHarpege = $numeroHarpege;

        return $this;
    }

    public function getNbHeuresService(): ?int
    {
        return $this->nbHeuresService;
    }

    public function setNbHeuresService(?int $nbHeuresService): static
    {
        $this->nbHeuresService = $nbHeuresService;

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

    public function getSitePerso(): ?string
    {
        return $this->sitePerso;
    }

    public function setSitePerso(?string $sitePerso): static
    {
        $this->sitePerso = $sitePerso;

        return $this;
    }

    public function getSiteUniv(): ?string
    {
        return $this->siteUniv;
    }

    public function setSiteUniv(?string $siteUniv): static
    {
        $this->siteUniv = $siteUniv;

        return $this;
    }

    public function getResponsabilites(): ?string
    {
        return $this->responsabilites;
    }

    public function setResponsabilites(?string $responsabilites): static
    {
        $this->responsabilites = $responsabilites;

        return $this;
    }

    public function getPosteInterne(): ?string
    {
        return $this->posteInterne;
    }

    public function setPosteInterne(?string $posteInterne): static
    {
        $this->posteInterne = $posteInterne;

        return $this;
    }

    public function getStatut(): ?StatutEnum
    {
        return $this->statut;
    }

    public function setStatut(?StatutEnum $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function getCategorie(): ?CategoriePersonnelEnum
    {
        return $this->categorie;
    }

    public function setCategorie(?CategoriePersonnelEnum $categorie): static
    {
        $this->categorie = $categorie;

        return $this;
    }

    #[Groups(['personnel:detail', 'previsionnel_semestre:read', 'personnel:liste'])]
    public function getDisplayStatut(): ?string
    {
        return $this->statut?->getLibelle() ?? '-';
    }

    #[Groups(['diplome:detail', 'maquette:detail', 'personnel:detail', 'personnel:light', 'previsionnel:read', 'previsionnel_enseignement:read', 'previsionnel_personnel:read', 'previsionnel_semestre:read', 'previsionnel_all_personnels:read', 'edt_event:read:agenda', 'ticket:read', 'evaluation:init', 'absence:administration', 'edt_pointage:read'])]
    public function getDisplay(): string
    {
        return $this->getPrenom() . ' ' . $this->getNom();
    }

    public function getDisplayPr(): string
    {
        return mb_strtoupper($this->getNom()) . ' ' . ucfirst($this->getPrenom());
    }

    public function getSignatureElectronique(): ?string
    {
        return null;
    }

    #[Groups(['diplome:detail', 'maquette:detail', 'personnel:detail', 'personnel:light', 'previsionnel:read', 'previsionnel_enseignement:read', 'previsionnel_personnel:read', 'previsionnel_semestre:read', 'previsionnel_all_personnels:read', 'edt_event:read:agenda'])]
    public function getDisplayCourt(): string
    {
        return mb_substr($this->getPrenom(), 0, 1) . '. ' . mb_substr($this->getNom(), 0, 3);
    }

    public function getInitiales(): ?string
    {
        return $this->initiales;
    }

    public function setInitiales(?string $initiales): static
    {
        $this->initiales = $initiales;

        return $this;
    }

    public function getContraintesEdt(): ?array
    {
        return $this->contraintesEdt ?? [];
    }

    public function setContraintesEdt(?array $contraintesEdt): static
    {
        $this->contraintesEdt = $contraintesEdt;

        return $this;
    }

    /**
     * @return Collection<int, Previsionnel>
     */
    public function getPrevisionnels(): Collection
    {
        return $this->previsionnels ??= new ArrayCollection();
    }

    public function addPrevisionnel(Previsionnel $previsionnel): static
    {
        if (!$this->getPrevisionnels()->contains($previsionnel)) {
            $this->getPrevisionnels()->add($previsionnel);
            $previsionnel->setPersonnel($this);
        }

        return $this;
    }

    public function removePrevisionnel(Previsionnel $previsionnel): static
    {
        if ($this->getPrevisionnels()->removeElement($previsionnel)) {
            // set the owning side to null (unless already changed)
            if ($previsionnel->getPersonnel() === $this) {
                $previsionnel->setPersonnel(null);
            }
        }

        return $this;
    }

    #[Groups(['personnel:detail', 'previsionnel_personnel:read', 'previsionnel_all_personnels:read', 'personnel:liste'])]
    public function getStatutSeverity(): string
    {
        return $this->statut?->getBadge() ?? 'secondary';
    }

    /**
     * @return Collection<int, PersonnelEnseignantHrs>
     */
    public function getEnseignantHrs(): Collection
    {
        return $this->enseignantHrs;
    }

    public function addEnseignantHr(PersonnelEnseignantHrs $enseignantHr): static
    {
        if (!$this->enseignantHrs->contains($enseignantHr)) {
            $this->enseignantHrs->add($enseignantHr);
            $enseignantHr->setPersonnel($this);
        }

        return $this;
    }

    public function removeEnseignantHr(PersonnelEnseignantHrs $enseignantHr): static
    {
        if ($this->enseignantHrs->removeElement($enseignantHr)) {
            // set the owning side to null (unless already changed)
            if ($enseignantHr->getPersonnel() === $this) {
                $enseignantHr->setPersonnel(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, HelpdeskTicket>
     */
    public function getHelpdeskTickets(): Collection
    {
        return $this->helpdeskTickets ??= new ArrayCollection();
    }

    public function addHelpdeskTicket(HelpdeskTicket $helpdeskTicket): static
    {
        if (!$this->getHelpdeskTickets()->contains($helpdeskTicket)) {
            $this->getHelpdeskTickets()->add($helpdeskTicket);
            $helpdeskTicket->setAuteur($this);
        }

        return $this;
    }

    public function removeHelpdeskTicket(HelpdeskTicket $helpdeskTicket): static
    {
        if ($this->getHelpdeskTickets()->removeElement($helpdeskTicket)) {
            // set the owning side to null (unless already changed)
            if ($helpdeskTicket->getAuteur() === $this) {
                $helpdeskTicket->setAuteur(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, StructureService>
     */
    public function getStructureServices(): Collection
    {
        return $this->structureServices;
    }

    public function addStructureService(StructureService $structureService): static
    {
        if (!$this->structureServices->contains($structureService)) {
            $this->structureServices->add($structureService);
            $structureService->addPersonnel($this);
        }

        return $this;
    }

    public function removeStructureService(StructureService $structureService): static
    {
        if ($this->structureServices->removeElement($structureService)) {
            $structureService->removePersonnel($this);
        }

        return $this;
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
            $scolEvaluationRattrapage->setPersonnel($this);
        }

        return $this;
    }

    public function removeScolEvaluationRattrapage(ScolEvaluationRattrapage $scolEvaluationRattrapage): static
    {
        if ($this->scolEvaluationRattrapages->removeElement($scolEvaluationRattrapage)) {
            // set the owning side to null (unless already changed)
            if ($scolEvaluationRattrapage->getPersonnel() === $this) {
                $scolEvaluationRattrapage->setPersonnel(null);
            }
        }

        return $this;
    }
}
