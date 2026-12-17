<?php

namespace IntranetBundle\Entity\Previsionnel;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\QueryParameter;
use IntranetBundle\Dto\Previsionnel\PrevisionnelAllPersonnelsDto;
use IntranetBundle\Dto\Previsionnel\PrevisionnelEnseignementDto;
use IntranetBundle\Dto\Previsionnel\PrevisionnelPersonnelDto;
use IntranetBundle\Dto\Previsionnel\PrevisionnelSemestreDto;
use IntranetBundle\Dto\Previsionnel\PrevisionnelSemestreTestDto;
use IntranetBundle\Dto\Previsionnel\PreviStatsEdtDto;
use App\Entity\Edt\EdtProgression;
use App\Entity\Scolarite\ScolEnseignement;
use App\Entity\Structure\StructureAnneeUniversitaire;
use App\Entity\Users\Personnel;
use IntranetBundle\Filter\PrevisionnelFilter;
use IntranetBundle\Repository\Previsionnel\PrevisionnelRepository;
use IntranetBundle\State\Provider\Previsionnel\PrevisionnelAllPersonnelsProvider;
use IntranetBundle\State\Provider\Previsionnel\PrevisionnelEnseignementProvider;
use IntranetBundle\State\Provider\Previsionnel\PrevisionnelPersonnelProvider;
use IntranetBundle\State\Provider\Previsionnel\PrevisionnelSemestreProvider;
use IntranetBundle\State\Provider\Previsionnel\PrevisionnelSemestreTestProvider;
use IntranetBundle\State\Provider\Previsionnel\PreviStatsEdtProvider;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

#[ORM\Entity(repositoryClass: PrevisionnelRepository::class)]
#[ApiResource(
    operations: [
        // Lectures réservées au personnel : un étudiant ne consulte pas les services des enseignants. Les collections
        // sont restreintes aux lignes visibles (PrevisionnelCollectionAccessExtension, décision du 16/12/2026).
        new Get(normalizationContext: ['groups' => ['previsionnel:read']], security: "is_granted('CAN_VIEW_PREVISIONNEL', object)"),
        new GetCollection(
            security: "is_granted('IS_PERSONNEL')",
            normalizationContext: ['groups' => ['previsionnel:read']]
        ),
        new GetCollection(
            security: "is_granted('IS_PERSONNEL')",
            uriTemplate: '/previsionnels_semestre',
            normalizationContext: ['groups' => ['previsionnel_semestre:read']],
            output: PrevisionnelSemestreDto::class,
            provider: PrevisionnelSemestreProvider::class,
        ),
        new GetCollection(
            security: "is_granted('IS_PERSONNEL')",
            uriTemplate: '/previsionnels_semestre_test',
            normalizationContext: ['groups' => ['previsionnel_semestre:read']],
            output: PrevisionnelSemestreTestDto::class,
            provider: PrevisionnelSemestreTestProvider::class,
        ),
        new GetCollection(
            security: "is_granted('IS_PERSONNEL')",
            uriTemplate: '/previsionnels_enseignement',
            normalizationContext: ['groups' => ['previsionnel_enseignement:read']],
            output: PrevisionnelEnseignementDto::class,
            provider: PrevisionnelEnseignementProvider::class,
        ),
        new GetCollection(
            security: "is_granted('IS_PERSONNEL')",
            uriTemplate: '/previsionnels_all_personnels',
            normalizationContext: ['groups' => ['previsionnel_all_personnels:read']],
            output: PrevisionnelAllPersonnelsDto::class,
            provider: PrevisionnelAllPersonnelsProvider::class,
        ),
        new GetCollection(
            security: "is_granted('IS_PERSONNEL')",
            uriTemplate: '/previsionnels_personnel',
            normalizationContext: ['groups' => ['previsionnel_personnel:read']],
            output: PrevisionnelPersonnelDto::class,
            provider: PrevisionnelPersonnelProvider::class,
        ),
        new GetCollection(
            security: "is_granted('IS_PERSONNEL')",
            uriTemplate: '/stats_edt/previsionnels',
            normalizationContext: ['groups' => ['previsionnel_stats_edt:read']],
            provider: PreviStatsEdtProvider::class,
            output: PreviStatsEdtDto::class,
        ),
        new Patch(normalizationContext: ['groups' => ['previsionnel:read']], security: "is_granted('CAN_EDIT_PREVISIONNEL', object)", securityPostDenormalize: "is_granted('CAN_EDIT_PREVISIONNEL', object)"),
        new Post(normalizationContext: ['groups' => ['previsionnel:read']], securityPostDenormalize: "is_granted('CAN_EDIT_PREVISIONNEL', object)"),
        new Delete(normalizationContext: ['groups' => ['previsionnel:read']], security: "is_granted('CAN_DELETE_PREVISIONNEL', object)"),
    ],
    paginationEnabled: false,
    parameters: [
        'personnel' => new QueryParameter(filter: PrevisionnelFilter::class),
        'anneeUniversitaire' => new QueryParameter(filter: PrevisionnelFilter::class),
        'departement' => new QueryParameter(filter: PrevisionnelFilter::class),
        'annee' => new QueryParameter(filter: PrevisionnelFilter::class),
        'semestre' => new QueryParameter(filter: PrevisionnelFilter::class),
        'enseignement' => new QueryParameter(filter: PrevisionnelFilter::class),
        'diplome' => new QueryParameter(filter: PrevisionnelFilter::class),
    ]
)]
class Previsionnel
{
    public const DUREE_SEANCE = 1;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['previsionnel:read'])]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'previsionnels')]
    #[Groups(['previsionnel:read', 'enseignement:read', 'previsionnel_semestre:read', 'previsionnel_enseignement:read', 'previsionnel_personnel:read', 'previsionnel_all_personnels:read', 'edt_event:read:agenda'])]
    #[Assert\NotNull]
    private ?Personnel $personnel = null;

    #[ORM\ManyToOne(inversedBy: 'previsionnels')]
    #[Groups(['previsionnel:read', 'previsionnel_personnel:read'])]
    private ?StructureAnneeUniversitaire $anneeUniversitaire = null;

    #[ORM\Column]
    #[Groups(['previsionnel:read'])]
    private ?bool $referent = false;

    #[ORM\Column(type: Types::JSON)]
    #[Groups(['previsionnel:read', 'enseignement:read', 'previsionnel_semestre:read','previsionnel_all_personnels:read', 'previsionnel_personnel:read'])]
    private array $heures = [];

    #[ORM\Column(type: Types::JSON)]
    #[Groups(['previsionnel:read', 'enseignement:read', 'previsionnel_semestre:read'])]
    private array $groupes = [];

    #[ORM\ManyToOne(inversedBy: 'previsionnels')]
    #[Groups(['previsionnel:read', 'previsionnel_semestre:read', 'previsionnel_all_personnels:read', 'previsionnel_personnel:read'])]
    #[Assert\NotNull]
    private ?ScolEnseignement $enseignement = null;

    #[ORM\OneToOne(inversedBy: 'previsionnel', cascade: ['persist', 'remove'], fetch: 'EAGER')]
    #[Groups(['previsionnel:read'])]
    private ?EdtProgression $progression = null;

    public function __construct()
    {

    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPersonnel(): ?Personnel
    {
        return $this->personnel;
    }

    public function setPersonnel(?Personnel $personnel): static
    {
        $this->personnel = $personnel;

        return $this;
    }

    public function getAnneeUniversitaire(): ?StructureAnneeUniversitaire
    {
        return $this->anneeUniversitaire;
    }

    public function setAnneeUniversitaire(?StructureAnneeUniversitaire $anneeUniversitaire): static
    {
        $this->anneeUniversitaire = $anneeUniversitaire;

        return $this;
    }

    public function isReferent(): ?bool
    {
        return $this->referent;
    }

    public function setReferent(bool $referent): static
    {
        $this->referent = $referent;

        return $this;
    }

    public function getEnseignement(): ?ScolEnseignement
    {
        return $this->enseignement;
    }

    public function setEnseignement(?ScolEnseignement $enseignement): static
    {
        $this->enseignement = $enseignement;

        return $this;
    }

    public function getProgression(): ?EdtProgression
    {
        return $this->progression;
    }

    public function setProgression(?EdtProgression $progression): static
    {
        if ($this->progression !== null && $this->progression !== $progression) {
            $this->progression->setPrevisionnel(null);
        }
        $this->progression = $progression;
        $progression?->setPrevisionnel($this);

        return $this;
    }

    public function getNbSeanceCm(): ?float
    {
        return $this->heures['CM'] / self::DUREE_SEANCE;
    }

    public function getNbSeanceTd(): ?float
    {
        return $this->heures['TD'] / self::DUREE_SEANCE;
    }

    public function getNbSeanceTp(): ?float
    {
        return $this->heures['TP'] / self::DUREE_SEANCE;
    }

    public function getHeures(): array
    {
        return $this->heures;
    }

    #[Assert\Callback]
    public function verifierSaisie(ExecutionContextInterface $context): void
    {
        foreach ($this->heures as $type => $heures) {
            if (!is_numeric($heures) || !is_finite((float) $heures) || $heures < 0) {
                $context->buildViolation('Le nombre d’heures doit être positif ou nul.')
                    ->atPath('heures['.$type.']')->addViolation();
            }
        }
        foreach ($this->groupes as $type => $groupes) {
            if ($groupes < 0) {
                $context->buildViolation('Le nombre de groupes doit être positif ou nul.')
                    ->atPath('groupes['.$type.']')->addViolation();
            }
        }

        if ($this->anneeUniversitaire === null || $this->enseignement === null) {
            return;
        }
        foreach ($this->enseignement->getEnseignementUes() as $lien) {
            if ($lien->getUe()?->getSemestre()?->getAnnee()?->getPn()?->getAnneeUniversitaire() === $this->anneeUniversitaire) {
                return;
            }
        }
        $context->buildViolation('L’enseignement doit appartenir à la maquette de l’année universitaire.')
            ->atPath('enseignement')->addViolation();
    }

    public function getRepartitionHeures(): array
    {
        $repartition = [];
        foreach (['CM', 'TD', 'TP', 'Projet'] as $type) {
            $heures = $this->heures[$type] ?? 0;
            $groupes = (int) ($this->groupes[$type] ?? 0);
            $repartition[$type] = [
                'NbHrGrp' => $type !== 'Projet' && $groupes > 0 ? $heures / $groupes : $heures,
                'NbGrp' => $groupes,
                'NbSeanceGrp' => round($heures / self::DUREE_SEANCE, 1),
            ];
        }

        return $repartition;
    }

    public function setHeures(array $heures): static
    {
        $resolver = new OptionsResolver();
        $this->configureOptionsHeures($resolver);

        // Convertir toutes les valeurs en float
        $heures = array_map(function($value) {
            return (float) $value;
        }, $heures);

        $this->heures = $resolver->resolve($heures);

        return $this;
    }

    public function configureOptionsHeures(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'CM' => 0.0,
            'TD' => 0.0,
            'TP' => 0.0,
            'Projet' => 0.0,
        ]);

        $resolver->setAllowedTypes('CM', 'float');
        $resolver->setAllowedTypes('TD', 'float');
        $resolver->setAllowedTypes('TP', 'float');
        $resolver->setAllowedTypes('Projet', 'float');
    }

    public function getGroupes(): array
    {
        return $this->groupes;
    }

    public function setGroupes(?array $groupes): static
    {
        $resolver = new OptionsResolver();
        $this->configureOptionsGroupes($resolver);
        $this->groupes = $resolver->resolve($groupes ?? []);

        return $this;
    }

    public function configureOptionsGroupes(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'CM' =>  0,
            'TD' => 0,
            'TP' => 0,
            'Projet' => 0,
        ]);

        $resolver->setAllowedTypes('CM', 'int');
        $resolver->setAllowedTypes('TD', 'int');
        $resolver->setAllowedTypes('TP', 'int');
        $resolver->setAllowedTypes('Projet', 'int');
    }
}
