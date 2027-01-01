<?php

namespace IntranetBundle\Entity\Etudiant;

use App\Extension\RattachementPerimetreInterface;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\QueryParameter;
use App\Entity\Edt\EdtEvent;
use App\Entity\Etudiant\EtudiantScolariteSemestre;
use App\Entity\Traits\EduSignTrait;
use App\Entity\Contracts\TimestampableInterface;
use App\Entity\Traits\TimestampableTrait;
use App\Entity\Traits\UuidTrait;
use App\Entity\Users\Personnel;
use IntranetBundle\Enum\EtatJustificatifEnum;
use IntranetBundle\Filter\AbsenceFilter;
use IntranetBundle\Repository\Etudiant\EtudiantAbsenceRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use IntranetBundle\State\Provider\Absence\AbsenceEpisodeProvider;
use IntranetBundle\State\Provider\Absence\AbsenceStatsProvider;
use IntranetBundle\State\Processor\Absence\EtudiantAbsenceCreateProcessor;
use Symfony\Component\Serializer\Attribute\Groups;

#[ORM\Entity(repositoryClass: EtudiantAbsenceRepository::class)]
#[ApiResource(
    operations: [
        new GetCollection(
            security: "is_granted('IS_PERSONNEL')",
            uriTemplate: '/administration/etudiant_absences',
            normalizationContext: ['groups' => ['absence:administration']],
            provider: AbsenceEpisodeProvider::class,
        ),
        new GetCollection(
            security: "is_granted('IS_PERSONNEL')",
            uriTemplate: '/administration/last/etudiant_absences',
            normalizationContext: ['groups' => ['absence:administration']],
        ),
        new GetCollection(
            security: "is_granted('IS_PERSONNEL')",
            uriTemplate: '/administration/stats/etudiant_absences',
            paginationEnabled: false,
            normalizationContext: ['groups' => ['absence:administration']],
            provider: AbsenceStatsProvider::class
        ),
        new GetCollection(
            security: "is_granted('IS_PERSONNEL')",
            uriTemplate: '/administration/repartition/etudiant_absences',
            normalizationContext: ['groups' => ['absence:administration']],
        ),
        new Post(
            securityPostDenormalize: "is_granted('CAN_EDIT_ABSENCE', object)",
            uriTemplate: '/administration/etudiant_absences',
            denormalizationContext: ['groups' => ['absence:write:administration']],
            processor: EtudiantAbsenceCreateProcessor::class,
        ),
        new Patch(
            security: "is_granted('CAN_EDIT_ABSENCE', object)",
            securityPostDenormalize: "is_granted('CAN_EDIT_ABSENCE', object)",
            uriTemplate: '/administration/etudiant_absences/{id}',
            denormalizationContext: ['groups' => ['absence:write:administration']],
        ),
        new Delete(
            security: "is_granted('CAN_DELETE_ABSENCE', object)",
            uriTemplate: '/administration/etudiant_absences/{id}',
        )
    ],
    order: ['createdAt' => 'ASC'],
    parameters: [
        'annee' => new QueryParameter(filter: AbsenceFilter::class),
        'anneeUniversitaire' => new QueryParameter(filter: AbsenceFilter::class),
        'justifiee' => new QueryParameter(filter: AbsenceFilter::class),
        'enseignement' => new QueryParameter(filter: AbsenceFilter::class),
        'event' => new QueryParameter(filter: AbsenceFilter::class),
        'personnel' => new QueryParameter(filter: AbsenceFilter::class),
        'scolariteSemestre' => new QueryParameter(filter: AbsenceFilter::class),
        'etudiant' => new QueryParameter(filter: AbsenceFilter::class),
        'groupe' => new QueryParameter(filter: AbsenceFilter::class),
    ]
)]
class EtudiantAbsence implements TimestampableInterface, RattachementPerimetreInterface
{
    use UuidTrait;
    use EduSignTrait;
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    #[Groups(['absence:administration', 'justificatif:administration'])]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[Groups(['absence:administration', 'justificatif:administration'])]
    private ?Personnel $personnel = null;

    #[ORM\Column(type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['absence:administration'])]
    private ?\DateTimeInterface $dateJustification = null;

    #[ORM\ManyToOne(inversedBy: 'absence')]
    #[ORM\JoinColumn(nullable: true)]
    #[Groups(['absence:administration'])]
    private ?EtudiantAbsenceJustificatif $absenceJustificatif = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    #[Groups(['absence:administration'])]
    private ?EtudiantScolariteSemestre $scolariteSemestre = null;

    #[ORM\ManyToOne]
    #[Groups(['absence:administration', 'absence:write:administration', 'justificatif:administration'])]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?EdtEvent $event = null;

    /** Date et enseignement V3 conservés si aucun EDT V4 n'existe. */
    #[ORM\Column(type: Types::JSON, nullable: true)]
    #[Groups(['absence:administration', 'justificatif:administration'])]
    private ?array $legacyContext = null;

    public function getLegacyContext(): ?array
    {
        return $this->legacyContext;
    }

    public function setLegacyContext(?array $legacyContext): static
    {
        $this->legacyContext = $legacyContext;
        return $this;
    }

    /** Date civile de l'absence, même sans événement EDT importé. */
    public function getDateReference(): ?\DateTimeImmutable
    {
        if (null !== $this->event?->getDate()) {
            return \DateTimeImmutable::createFromInterface($this->event->getDate());
        }
        $value = $this->legacyContext['dateHeure'] ?? null;
        return is_string($value) && '' !== $value ? new \DateTimeImmutable($value) : null;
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

    public function getDateJustification(): ?\DateTimeInterface
    {
        return $this->dateJustification;
    }

    public function setDateJustification(?\DateTimeInterface $dateJustification): static
    {
        $this->dateJustification = $dateJustification;

        return $this;
    }

    public function getAbsenceJustificatif(): ?EtudiantAbsenceJustificatif
    {
        return $this->absenceJustificatif;
    }

    public function setAbsenceJustificatif(?EtudiantAbsenceJustificatif $absenceJustificatif): static
    {
        $this->absenceJustificatif = $absenceJustificatif;

        return $this;
    }

    public function getScolariteSemestre(): ?EtudiantScolariteSemestre
    {
        return $this->scolariteSemestre;
    }

    public function setScolariteSemestre(?EtudiantScolariteSemestre $scolariteSemestre): static
    {
        $this->scolariteSemestre = $scolariteSemestre;

        return $this;
    }

    public function getEvent(): ?EdtEvent
    {
        return $this->event;
    }

    public function setEvent(?EdtEvent $event): static
    {
        $this->event = $event;

        return $this;
    }

    public function isJustifiee(): bool
    {
        return $this->absenceJustificatif !== null
            && $this->absenceJustificatif->getEtat() === EtatJustificatifEnum::VALIDE;
    }

    public function getSujetDePerimetre(): mixed
    {
        return $this->getScolariteSemestre();
    }
}
