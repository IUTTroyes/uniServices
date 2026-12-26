<?php

declare(strict_types=1);

namespace StageBundle\Assistant;

use App\Assistant\AccesOutil;
use App\Assistant\Exception\OutilRefuseException;
use App\Entity\Users\Personnel;
use App\Extension\OutilAssistantInterface;
use Doctrine\ORM\EntityManagerInterface;
use StageBundle\Entity\Stages\StageEtudiant;
use StageBundle\Entity\Stages\StagePeriode;
use StageBundle\Entity\Stages\StageSoutenance;
use StageBundle\Enum\EtatStageEnum;

/** Comptages d'une période ; aucun nom d'étudiant, de tuteur ou d'entreprise. */
final readonly class EtatStagesOutil implements OutilAssistantInterface
{
    public function __construct(private EntityManagerInterface $em, private AccesOutil $acces)
    {
    }

    public function nom(): string
    {
        return 'etat_stages';
    }

    public function libelle(): string
    {
        return 'État des stages';
    }

    public function description(): string
    {
        return 'Compte, pour une période de stage, les dossiers par état, ceux sans tuteur universitaire et les soutenances sans jury ou sans salle. Ne compte que les dossiers existants : un étudiant sans dossier n’apparaît pas.';
    }

    public function parametres(): array
    {
        return ['periodeId' => ['description' => 'Identifiant donné par lister_periodes_stage.', 'requis' => true]];
    }

    public function executer(Personnel $personnel, array $arguments): array
    {
        $periode = $this->em->find(StagePeriode::class, $arguments['periodeId']);
        $departement = $periode?->getDepartement();
        if ($periode === null || !$this->acces->autorise($personnel, ListerPeriodesStageOutil::ROLES_LECTURE, $departement, 'stage')) {
            throw OutilRefuseException::ressource();
        }

        $comptes = [];
        $sansTuteur = 0;
        foreach ($this->em->createQueryBuilder()
            ->select('s.etatStage AS etat', 'COUNT(s.id) AS total', 'SUM(CASE WHEN s.tuteurUniversitaire IS NULL THEN 1 ELSE 0 END) AS sansTuteur')
            ->from(StageEtudiant::class, 's')->where('s.stagePeriode = :periode')->setParameter('periode', $periode)
            ->groupBy('s.etatStage')->getQuery()->getArrayResult() as $ligne) {
            $etat = $ligne['etat'] instanceof EtatStageEnum ? $ligne['etat'] : EtatStageEnum::tryFrom((string) $ligne['etat']);
            if ($etat !== null) {
                $comptes[$etat->value] = (int) $ligne['total'];
            }
            $sansTuteur += (int) $ligne['sansTuteur'];
        }
        $soutenances = $this->em->createQueryBuilder()
            ->select('COUNT(o.id) AS total', 'SUM(CASE WHEN o.enseignantJury IS NULL THEN 1 ELSE 0 END) AS sansJury', "SUM(CASE WHEN o.salle IS NULL OR o.salle = '' THEN 1 ELSE 0 END) AS sansSalle")
            ->from(StageSoutenance::class, 'o')->where('o.stagePeriode = :periode')->setParameter('periode', $periode)
            ->getQuery()->getSingleResult();

        return [
            'contexte' => $this->acces->contexte($departement, $periode->getAnneeUniversitaire(), $periode->getLibelle()),
            'nbDossiers' => array_sum($comptes),
            'dossiersParEtat' => array_map(static fn (EtatStageEnum $e) => ['etat' => $e->getLibelle(), 'nombre' => $comptes[$e->value] ?? 0], EtatStageEnum::cases()),
            'dossiersSansTuteur' => $sansTuteur,
            'soutenances' => ['total' => (int) $soutenances['total'], 'sansJury' => (int) $soutenances['sansJury'], 'sansSalle' => (int) $soutenances['sansSalle']],
        ];
    }
}
