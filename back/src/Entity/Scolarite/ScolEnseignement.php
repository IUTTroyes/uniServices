<?php

namespace App\Entity\Scolarite;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\QueryParameter;
use ApiPlatform\Metadata\Post;
use App\Entity\Apc\ApcApprentissageCritique;
use App\Entity\Edt\EdtEvent;
use App\Entity\Structure\StructureDiplome;
use App\Entity\Traits\ApogeeTrait;
use App\Entity\Traits\OldIdTrait;
use App\Enum\TypeEnseignementEnum;
use App\Filter\EnseignementFilter;
use App\Repository\ScolEnseignementRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity(repositoryClass: ScolEnseignementRepository::class)]
#[ApiResource(
    operations: [
        new Get(normalizationContext: ['groups' => ['enseignement:detail', 'enseignement_ue:read', 'enseignement:fiche']]),
        new GetCollection(normalizationContext: ['groups' => ['enseignement:detail']]),
        new GetCollection(
            normalizationContext: ['groups' => ['enseignement:dashboard']],
            uriTemplate: 'dashboard/scol_enseignements',
        ),
        new GetCollection(
            normalizationContext: ['groups' => ['enseignement:light']],
            uriTemplate: 'mini/scol_enseignements',
        ),
        new Post(securityPostDenormalize: "is_granted('CAN_EDIT_ENSEIGNEMENT', object)"),
        new Patch(security: "is_granted('CAN_EDIT_ENSEIGNEMENT', object)", securityPostDenormalize: "is_granted('CAN_EDIT_ENSEIGNEMENT', object)"),
        new Delete(security: "is_granted('CAN_DELETE_ENSEIGNEMENT', object)"),
    ],
    parameters: [
        'semestre' => new QueryParameter(filter: EnseignementFilter::class),
        'personnel' => new QueryParameter(filter: EnseignementFilter::class),
        'departement' => new QueryParameter(filter: EnseignementFilter::class),
        'ue' => new QueryParameter(filter: EnseignementFilter::class),
        'actif' => new QueryParameter(filter: EnseignementFilter::class),
        'annee' => new QueryParameter(filter: EnseignementFilter::class),
        'anneeUniversitaire' => new QueryParameter(filter: EnseignementFilter::class),
    ]
)]
class ScolEnseignement
{
    use ApogeeTrait;
    use OldIdTrait;

    public const MAJORATION_CM = 1.5;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['maquette:detail', 'enseignement:detail', 'enseignement:light', 'enseignement_ue:read', 'previsionnel_personnel:read', 'edt_event:read:agenda', 'evaluation:init', 'absence:administration', 'enseignement:dashboard'])]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    #[Groups(['maquette:detail', 'previsionnel:read', 'enseignement:detail', 'previsionnel_semestre:read', 'previsionnel_personnel:read', 'enseignement_ue:read', 'evaluation:init', 'enseignement:dashboard'])]
    private ?string $libelle = null;

    #[ORM\Column(length: 25, nullable: true)]
    #[Groups(['maquette:detail', 'previsionnel:read', 'enseignement:detail', 'enseignement:dashboard'])]
    private ?string $libelle_court = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['enseignement:detail',  'scol:detail'])]
    private ?string $preRequis = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['enseignement:detail'])]
    private ?string $objectif = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['enseignement:detail'])]
    private ?string $description = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['enseignement:detail',  'scol:detail'])]
    private ?string $motsCles = null;

    #[ORM\Column(type: Types::JSON)]
    #[Groups(['enseignement:detail'])]
    private array $opt = [];

    /**
     * Modalités de contrôle des connaissances et des compétences (MCCC), telles que publiées par ORéOF.
     * Structure volontairement libre : le niveau de détail dépend du type de diplôme (BUT, licence, master…).
     * Null = non renseignées (la synchro ORéOF ne l'écrase alors pas).
     *
     * @var array<string, mixed>|list<mixed>|null
     */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['enseignement:detail', 'maquette:detail'])]
    private ?array $mccc = null;

    #[ORM\Column(length: 20, nullable: true)]
    #[Groups(['maquette:detail', 'enseignement:detail', 'previsionnel:read', 'previsionnel_semestre:read', 'previsionnel_personnel:read', 'enseignement_ue:read', 'edt_event:read:agenda', 'evaluation:init', 'enseignement:dashboard'])]
    private ?string $codeEnseignement = null;

    #[ORM\Column]
    #[Groups(['enseignement:detail'])]
    private ?bool $suspendu = false;

    #[ORM\Column(type: Types::JSON)]
    #[Groups(['previsionnel:read', 'enseignement:detail', 'previsionnel_semestre:read'])]
    private array $heures = [];

    #[ORM\Column(type: 'string', enumType: TypeEnseignementEnum::class)]
    #[Groups(['maquette:detail', 'previsionnel:read', 'enseignement:detail', 'enseignement:light', 'enseignement_ue:read', 'edt_event:read:agenda', 'evaluation:init', 'enseignement:dashboard'])]
    private TypeEnseignementEnum $type = TypeEnseignementEnum::TYPE_RESSOURCE;

    #[ORM\Column]
    #[Groups(['enseignement:detail'])]
    private ?int $nbNotes = 2;

    #[ORM\Column]
    #[Groups(['maquette:detail', 'enseignement:detail'])]
    private ?bool $mutualisee = false;

    /**
     * @var Collection<int, self>
     */
    #[ORM\OneToMany(targetEntity: self::class, mappedBy: 'parent', cascade: ['remove'], orphanRemoval: true)]
    #[Groups(['maquette:detail', 'enseignement_ue:read', 'enseignement:detail'])]
    private Collection $enfants;

    #[ORM\ManyToOne(targetEntity: self::class, inversedBy: 'enfants', cascade: ['remove'])]
    #[Groups(['maquette:detail', 'enseignement_ue:read', 'enseignement:detail'])]
    private ?self $parent = null;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[Groups(['maquette:detail', 'enseignement:detail'])]
    private ?self $sae = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Groups(['enseignement_ue:read'])]
    private ?string $livrables = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $exemple = null;

    #[ORM\Column]
    #[Groups(['enseignement:detail'])]
    private ?bool $bonification = false;

    /**
     * @var Collection<int, ApcApprentissageCritique>
     */
    #[ORM\ManyToMany(targetEntity: ApcApprentissageCritique::class, inversedBy: 'enseignements')]
    #[Groups(['enseignement:detail'])]
    private Collection $apprentissageCritique;

    /**
     * @var Collection<int, ScolEvaluation>
     */
    #[ORM\OneToMany(targetEntity: ScolEvaluation::class, mappedBy: 'enseignement', cascade: ['remove'], orphanRemoval: true)]
    #[Groups(['enseignement:detail'])]
    private Collection $evaluations;

    /**
     * @var Collection<int, EdtEvent>
     */
    #[ORM\OneToMany(targetEntity: EdtEvent::class, mappedBy: 'enseignement', cascade: ['remove'], orphanRemoval: true)]
    private Collection $edtEvents;

    /**
     * @var Collection<int, ScolEnseignementUe>
     */
    #[ORM\OneToMany(targetEntity: ScolEnseignementUe::class, mappedBy: 'enseignement', cascade: ['persist', 'remove'])]
    #[Groups(['enseignement:detail'])]
    private Collection $enseignementUes;

    public function __construct()
    {
        $this->enfants = new ArrayCollection();
        $this->apprentissageCritique = new ArrayCollection();
        $this->evaluations = new ArrayCollection();
        $this->edtEvents = new ArrayCollection();
        $this->enseignementUes = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getLibelle(): ?string
    {
        return $this->libelle;
    }

    public function setLibelle(string $libelle): static
    {
        $this->libelle = $libelle;

        return $this;
    }

    #[Groups(['enseignement:detail', 'enseignement:light', 'edt_pointage:read'])]
    public function getDisplay(): string
    {
        return $this->codeEnseignement . ' - ' . $this->libelle;
    }

    public function getLibelleCourt(): ?string
    {
        return $this->libelle_court;
    }

    public function setLibelleCourt(?string $libelle_court): static
    {
        $this->libelle_court = $libelle_court;

        return $this;
    }

    public function getPreRequis(): ?string
    {
        return $this->preRequis;
    }

    public function setPreRequis(?string $preRequis): static
    {
        $this->preRequis = $preRequis;

        return $this;
    }

    public function getObjectif(): ?string
    {
        return $this->objectif;
    }

    public function setObjectif(?string $objectif): static
    {
        $this->objectif = $objectif;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function getMotsCles(): ?string
    {
        return $this->motsCles;
    }

    public function setMotsCles(?string $motsCles): static
    {
        $this->motsCles = $motsCles;

        return $this;
    }

    public function getCodeEnseignement(): ?string
    {
        return $this->codeEnseignement;
    }

    public function setCodeEnseignement(?string $codeEnseignement): static
    {
        $this->codeEnseignement = $codeEnseignement;

        return $this;
    }

    public function isSuspendu(): ?bool
    {
        return $this->suspendu;
    }

    public function setSuspendu(bool $suspendu): static
    {
        $this->suspendu = $suspendu;

        return $this;
    }

    public function getHeures(): array
    {
        return $this->heures;
    }

    public function setHeures(array $heures): static
    {
        $resolver = new OptionsResolver();
        $this->configureOptions($resolver);
        $this->heures = $resolver->resolve($heures);

        return $this;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'CM' => ['PN' => 0, 'IUT' => 0],
            'TD' => ['PN' => 0, 'IUT' => 0],
            'TP' => ['PN' => 0, 'IUT' => 0],
            'Projet' => ['PN' => 0, 'IUT' => 0],
        ]);

        $resolver->setAllowedTypes('CM', 'array');
        $resolver->setAllowedTypes('TD', 'array');
        $resolver->setAllowedTypes('TP', 'array');
        $resolver->setAllowedTypes('Projet', 'array');
    }

    /** @return array<string, mixed>|list<mixed>|null */
    public function getMccc(): ?array
    {
        return $this->mccc;
    }

    /** @param array<string, mixed>|list<mixed>|null $mccc */
    public function setMccc(?array $mccc): static
    {
        $this->mccc = $mccc;

        return $this;
    }

    public function setOpt(array $opt): static
    {
        $resolver = new OptionsResolver();
        $this->configureTeachingOptions($resolver);
        $this->opt = $resolver->resolve($opt);

        return $this;
    }

    public function getOpt(): array
    {
        return $this->opt;
    }

    private function configureTeachingOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'competences_visees' => null,
            'contenu' => null,
            'modalites' => null,
            'prolongements' => null,
            'pac' => false,
            'ppn_old_id' => null,
            'parcours_old_id' => null,
            'ressource_parent' => false,
            'has_coefficient_different' => false,
        ]);

        foreach (['competences_visees', 'contenu', 'modalites', 'prolongements'] as $key) {
            $resolver->setAllowedTypes($key, ['null', 'string']);
        }
        foreach (['ppn_old_id', 'parcours_old_id'] as $key) {
            $resolver->setAllowedTypes($key, ['null', 'int']);
        }
        $resolver->setAllowedTypes('pac', 'bool');
        $resolver->setAllowedTypes('ressource_parent', 'bool');
        $resolver->setAllowedTypes('has_coefficient_different', 'bool');
    }

    public function getType(): TypeEnseignementEnum
    {
        return $this->type;
    }

    public function setType(TypeEnseignementEnum $type): static
    {
        $this->type = $type;

        return $this;
    }

    public function getNbNotes(): ?int
    {
        return $this->nbNotes;
    }

    public function setNbNotes(int $nbNotes): static
    {
        $this->nbNotes = $nbNotes;

        return $this;
    }

    public function isMutualisee(): ?bool
    {
        return $this->mutualisee;
    }

    public function setMutualisee(bool $mutualisee): static
    {
        $this->mutualisee = $mutualisee;

        return $this;
    }

    public function getParent(): ?self
    {
        return $this->parent;
    }

    public function setParent(?self $parent): static
    {
        $this->parent = $parent;

        return $this;
    }

    public function getLivrables(): ?string
    {
        return $this->livrables;
    }

    public function setLivrables(?string $livrables): static
    {
        $this->livrables = $livrables;

        return $this;
    }

    public function getExemple(): ?string
    {
        return $this->exemple;
    }

    public function setExemple(?string $exemple): static
    {
        $this->exemple = $exemple;

        return $this;
    }

    public function isBonification(): ?bool
    {
        return $this->bonification;
    }

    public function setBonification(bool $bonification): static
    {
        $this->bonification = $bonification;

        return $this;
    }

    /**
     * @return Collection<int, ApcApprentissageCritique>
     */
    public function getApprentissageCritique(): Collection
    {
        return $this->apprentissageCritique;
    }

    public function addApprentissageCritique(ApcApprentissageCritique $apprentissageCritique): static
    {
        if (!$this->apprentissageCritique->contains($apprentissageCritique)) {
            $this->apprentissageCritique->add($apprentissageCritique);
        }

        return $this;
    }

    public function removeApprentissageCritique(ApcApprentissageCritique $apprentissageCritique): static
    {
        $this->apprentissageCritique->removeElement($apprentissageCritique);

        return $this;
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
            $evaluation->setEnseignement($this);
        }

        return $this;
    }

    public function removeEvaluation(ScolEvaluation $evaluation): static
    {
        if ($this->evaluations->removeElement($evaluation)) {
            // set the owning side to null (unless already changed)
            if ($evaluation->getEnseignement() === $this) {
                $evaluation->setEnseignement(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, EdtEvent>
     */
    public function getEdtEvents(): Collection
    {
        return $this->edtEvents;
    }

    public function addEdtEvent(EdtEvent $edtEvent): static
    {
        if (!$this->edtEvents->contains($edtEvent)) {
            $this->edtEvents->add($edtEvent);
            $edtEvent->setEnseignement($this);
        }

        return $this;
    }

    public function removeEdtEvent(EdtEvent $edtEvent): static
    {
        if ($this->edtEvents->removeElement($edtEvent)) {
            // set the owning side to null (unless already changed)
            if ($edtEvent->getEnseignement() === $this) {
                $edtEvent->setEnseignement(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, ScolEnseignementUe>
     */
    public function getEnseignementUes(): Collection
    {
        return $this->enseignementUes;
    }

    public function addEnseignementUe(ScolEnseignementUe $enseignementUe): static
    {
        if (!$this->enseignementUes->contains($enseignementUe)) {
            $this->enseignementUes->add($enseignementUe);
            $enseignementUe->setEnseignement($this);
        }

        return $this;
    }

    public function removeEnseignementUe(ScolEnseignementUe $enseignementUe): static
    {
        if ($this->enseignementUes->removeElement($enseignementUe)) {
            // set the owning side to null (unless already changed)
            if ($enseignementUe->getEnseignement() === $this) {
                $enseignementUe->setEnseignement(null);
            }
        }

        return $this;
    }

    /**
     * @return Collection<int, ScolEnseignement>
     */
    public function getEnfants(): Collection
    {
        return $this->enfants;
    }

    public function addEnfant(ScolEnseignement $enfant): static
    {
        if (!$this->enfants->contains($enfant)) {
            $this->enfants->add($enfant);
            $enfant->setParent($this);
        }

        return $this;
    }

    public function removeEnfant(ScolEnseignement $enfant): static
    {
        if ($this->enfants->removeElement($enfant)) {
            // set the owning side to null (unless already changed)
            if ($enfant->getParent() === $this) {
                $enfant->setParent(null);
            }
        }

        return $this;
    }

    public function getSae(): ?ScolEnseignement
    {
        return $this->sae;
    }

    public function setSae(?ScolEnseignement $sae): void
    {
        $this->sae = $sae;
    }

    #[Groups(['enseignement:dashboard'])]
    public function getDiplome(): ?StructureDiplome
    {
        $enseignementUe = $this->enseignementUes->first();
        if ($enseignementUe) {
            return $enseignementUe->getUe()->getSemestre()->getDiplome();
        }
        return null;
    }

    /** @return list<string> semestres où l'enseignement figure, pour sa fiche (pas pour les collections) */
    #[Groups(['enseignement:fiche'])]
    public function getSemestresLibelles(): array
    {
        $libelles = [];
        foreach ($this->enseignementUes as $lien) {
            $libelle = $lien->getUe()?->getSemestre()?->getLibelle();
            if ($libelle !== null) {
                $libelles[$libelle] = true;
            }
        }
        $libelles = array_map(strval(...), array_keys($libelles));
        natsort($libelles);

        return array_values($libelles);
    }

    #[Groups(['enseignement:dashboard'])]
    public function getSemestre()
    {
        $enseignementUe = $this->enseignementUes->first();
        if ($enseignementUe) {
            return $enseignementUe->getUe()->getSemestre();
        }
        return null;
    }
    #[Groups(['enseignement:dashboard'])]
    public function getAnneeId(): ?int
    {
        return $this->getSemestre()?->getAnnee()?->getId();
    }
}
