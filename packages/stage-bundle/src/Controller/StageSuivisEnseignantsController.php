<?php

namespace StageBundle\Controller;

use App\AnneeUniversitaire\AnneeUniversitaireContext;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Users\Personnel;
use Doctrine\ORM\EntityManagerInterface;
use StageBundle\Entity\Stages\StageEtudiant;
use StageBundle\Entity\Stages\StagePeriode;
use StageBundle\Enum\EtatStageEnum;
use StageBundle\Security\StageAccess;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Nombre d'étudiants suivis par chaque tuteur universitaire, sur toutes les périodes d'un département pour l'année
 * demandée. Réservé aux gestionnaires des stages du département : un responsable d'une seule période n'y a pas accès.
 */
#[\App\AnneeUniversitaire\ContexteAnnuel('annuel', 'Périodes de stage de l’année demandée.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
class StageSuivisEnseignantsController extends AbstractController
{
    /** Dossiers avec une demande en cours ou aboutie : un tuteur est attendu. */
    private const ETATS_ATTENDANT_UN_TUTEUR = [
        EtatStageEnum::DEPOSE, EtatStageEnum::VALIDE, EtatStageEnum::CONVENTION_IMPRIMEE,
        EtatStageEnum::CONVENTION_ENVOYEE, EtatStageEnum::CONVENTION_RECUE,
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StageAccess $access,
        private readonly AnneeUniversitaireContext $annee,
    ) {
    }

    #[Route('/api/stage/suivis-enseignants', name: 'api_stage_suivis_enseignants', methods: ['GET'])]
    public function __invoke(Request $request): JsonResponse
    {
        $user = $this->getUser();
        if (!$user instanceof Personnel) {
            throw $this->createAccessDeniedException();
        }

        $repository = $this->em->getRepository(StructureDepartement::class);
        $departements = $this->access->estSuperAdmin($user)
            ? $repository->findBy(['actif' => true], ['libelle' => 'ASC'])
            : $repository->findBy(['id' => $this->access->departementsGeres($user)], ['libelle' => 'ASC']);
        if ($departements === []) {
            throw $this->createAccessDeniedException('Vous ne gérez les stages d’aucun département.');
        }

        $demande = $request->query->getInt('departement');
        $departement = $demande === 0
            ? $departements[0]
            : (array_values(array_filter($departements, static fn (StructureDepartement $d): bool => $d->getId() === $demande))[0]
                ?? throw $this->createAccessDeniedException());

        /** @var list<StageEtudiant> $dossiers */
        $dossiers = $this->em->createQueryBuilder()
            ->select('s', 'p', 't')
            ->from(StageEtudiant::class, 's')
            ->join('s.stagePeriode', 'p')
            ->join('p.semestreProgramme', 'semestre')
            ->join('semestre.annee', 'a')
            ->join('a.pn', 'pn')
            ->join('pn.diplome', 'diplome')
            ->leftJoin('s.tuteurUniversitaire', 't')
            ->where('diplome.departement = :departement')
            ->andWhere('p.anneeUniversitaire = :annee')
            ->setParameter('departement', $departement)
            ->setParameter('annee', $this->annee->requireId($request))
            ->getQuery()
            ->getResult();

        $periodes = [];
        $enseignants = [];
        $sansTuteur = 0;
        foreach ($dossiers as $dossier) {
            $etat = $dossier->getEtatStage();
            $tuteur = $dossier->getTuteurUniversitaire();
            if ($tuteur === null) {
                if (\in_array($etat, self::ETATS_ATTENDANT_UN_TUTEUR, true)) {
                    ++$sansTuteur;
                }
                continue;
            }
            if ($etat === EtatStageEnum::REFUS) {
                continue;
            }

            /** @var StagePeriode $periode */
            $periode = $dossier->getStagePeriode();
            $periodes[$periode->getId()] = ['id' => $periode->getId(), 'libelle' => $periode->getLibelle()];
            $enseignants[$tuteur->getId()] ??= ['id' => $tuteur->getId(), 'nom' => $tuteur->getNom(), 'prenom' => $tuteur->getPrenom(), 'total' => 0, 'periodes' => []];
            ++$enseignants[$tuteur->getId()]['total'];
            $enseignants[$tuteur->getId()]['periodes'][$periode->getId()] ??= ['id' => $periode->getId(), 'libelle' => $periode->getLibelle(), 'nombre' => 0];
            ++$enseignants[$tuteur->getId()]['periodes'][$periode->getId()]['nombre'];
        }

        usort($enseignants, static fn (array $a, array $b): int => [$b['total'], $a['nom']] <=> [$a['total'], $b['nom']]);

        return $this->json([
            'departement' => $departement->getId(),
            'enseignants' => array_map(static fn (array $e): array => [...$e, 'periodes' => array_values($e['periodes'])], $enseignants),
            'nbPeriodes' => \count($periodes),
            'sansTuteur' => $sansTuteur,
        ]);
    }
}
