<?php

namespace StageBundle\Controller;

use App\Entity\Etudiant\EtudiantScolariteSemestre;
use App\Entity\Users\Etudiant;
use Doctrine\ORM\EntityManagerInterface;
use StageBundle\Entity\Stages\StageEtudiant;
use StageBundle\Entity\Stages\StagePeriode;
use StageBundle\Enum\EtatStageEnum;
use StageBundle\Security\StageVoter;
use StageBundle\Service\Notification\StageNotifier;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/** Rappel à un étudiant de la période qui n'a pas encore déposé de demande de convention. */
#[\App\AnneeUniversitaire\ContexteAnnuel('ressource', 'Opération rattachée à une ressource identifiée et contrôlée par le métier.')]
class StageRappelController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StageNotifier $notifier,
    ) {
    }

    #[Route('/api/stage_periodes/{id}/rappel-recherche', name: 'api_stage_periodes_rappel_recherche', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function rappelRecherche(int $id, Request $request): JsonResponse
    {
        $periode = $this->em->find(StagePeriode::class, $id);
        if ($periode === null || $periode->isBrouillon()) {
            throw $this->createNotFoundException('Période de stage non trouvée.');
        }
        $this->denyAccessUnlessGranted(StageVoter::STAGE_PERIODE_MANAGE, $periode);

        $etudiant = $this->em->find(Etudiant::class, (int) (json_decode($request->getContent(), true)['etudiant'] ?? 0));
        $dossier = $etudiant === null ? null : $this->em->getRepository(StageEtudiant::class)->findOneBy(['stagePeriode' => $periode, 'etudiant' => $etudiant]);
        // Le responsable d'une période ne relance que ses étudiants.
        if ($etudiant === null || ($dossier === null && !$this->inscrit($etudiant, $periode))) {
            return $this->json(['error' => 'Cet étudiant ne fait pas partie de la période.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($dossier !== null && !\in_array($dossier->getEtatStage(), [EtatStageEnum::INCOMPLET, EtatStageEnum::AUTORISE], true)) {
            return $this->json(['error' => 'Cet étudiant a déjà déposé une demande ou est dispensé.'], Response::HTTP_CONFLICT);
        }
        if (!$this->notifier->rappelRecherche($etudiant, $periode, $dossier?->getEtatStage() === EtatStageEnum::AUTORISE)) {
            return $this->json(['error' => 'Le rappel n\'a pas pu être enregistré.'], Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        return $this->json(['success' => true]);
    }

    private function inscrit(Etudiant $etudiant, StagePeriode $periode): bool
    {
        $semestres = array_filter([$periode->getSemestreProgramme(), ...$periode->getSemestresSaisie()->toArray()]);

        return $semestres !== [] && (int) $this->em->createQueryBuilder()
            ->select('COUNT(i.id)')->from(EtudiantScolariteSemestre::class, 'i')->join('i.scolarite', 's')
            ->where('s.etudiant = :etudiant')->andWhere('i.semestre IN (:semestres)')->andWhere('s.anneeUniversitaire = :annee')
            ->setParameter('etudiant', $etudiant)->setParameter('semestres', $semestres)->setParameter('annee', $periode->getAnneeUniversitaire())
            ->getQuery()->getSingleScalarResult() > 0;
    }
}
