<?php

namespace StageBundle\Controller;

use Doctrine\ORM\EntityManagerInterface;
use StageBundle\Entity\Stages\StagePeriode;
use StageBundle\Service\StageDuree;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/** Durée d'une plage de stage, calculée pour les formulaires (responsable et étudiant) avant enregistrement. */
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Calcul sur des dates fournies.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
class StageDureeController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /**
     * `debut`, `fin` (AAAA-MM-JJ) ; interruptions de la `periode` enregistrée, ou saisies : `interruptions[]=début_fin`.
     * `semaines` : durée minimale à contrôler.
     */
    #[Route('/api/stage/duree', name: 'api_stage_duree', methods: ['GET'])]
    public function calculer(Request $request): JsonResponse
    {
        $debut = self::date($request->query->getString('debut'));
        $fin = self::date($request->query->getString('fin'));
        if ($debut === null || $fin === null || $fin < $debut) {
            return $this->json(['detail' => 'Dates de début et de fin invalides.'], 422);
        }
        // Borne de travail : une saisie erronée (année 9999) ne doit pas faire boucler le serveur.
        if ($debut->diff($fin)->days > 1100) {
            return $this->json(['detail' => 'La plage de dates est trop longue.'], 422);
        }

        $id = $request->query->getInt('periode');
        $periode = $id > 0 ? $this->em->find(StagePeriode::class, $id) : null;
        if ($periode !== null && !$periode->isBrouillon()) {
            $interruptions = $periode->getPeriodesInterruption();
        } else {
            $interruptions = [];
            foreach ($request->query->all('interruptions') as $plage) {
                [$du, $au] = array_pad(explode('_', (string) $plage, 2), 2, '');
                $interruptions[] = [self::date($du), self::date($au)];
            }
        }

        $jours = StageDuree::joursOuvres($debut, $fin, $interruptions);
        $semaines = max(0, $request->query->getInt('semaines'));

        return $this->json([
            'jours' => $jours,
            'gratificationObligatoire' => $jours > StageDuree::JOURS_GRATIFICATION,
            'alerteMinimum' => StageDuree::alerteMinimum($jours, $semaines),
            'alerteMaximum' => StageDuree::alerteMaximum($jours),
        ]);
    }

    private static function date(string $valeur): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $valeur);

        return $date !== false && $date->format('Y-m-d') === $valeur ? $date : null;
    }
}
