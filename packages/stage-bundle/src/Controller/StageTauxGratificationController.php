<?php

namespace StageBundle\Controller;

use App\Entity\Etablissement;
use App\Organisation\ContexteEtablissement;
use Doctrine\ORM\EntityManagerInterface;
use StageBundle\Entity\Stages\StagePeriode;
use StageBundle\Service\StageReglesLegales;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Taux horaire minimal de gratification : réglage de l'établissement, lu par les formulaires et la convention.
 * La lecture est ouverte à tout compte connecté (les autres réglages de l'établissement ne sont pas exposés).
 */
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Réglage de l\'établissement, commun à toutes les années.')]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
class StageTauxGratificationController extends AbstractController
{
    public function __construct(
        private readonly StageReglesLegales $regles,
        private readonly ContexteEtablissement $contexte,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /** Avec `periode`, le taux est celui de l'établissement de la période, sinon de l'établissement courant. */
    #[Route('/api/stage/taux-gratification', name: 'api_stage_taux_gratification', methods: ['GET'])]
    public function lire(Request $request): JsonResponse
    {
        $id = $request->query->getInt('periode');
        $periode = $id > 0 ? $this->em->find(StagePeriode::class, $id) : null;
        $etablissement = $periode !== null
            ? $periode?->getDepartement()?->getEtablissement()
            : $this->contexte->courant();

        return $this->reponse($etablissement);
    }

    #[Route('/api/stage/taux-gratification', name: 'api_stage_taux_gratification_modifier', methods: ['PUT'])]
    public function modifier(Request $request): JsonResponse
    {
        $etablissement = $this->contexte->courant() ?? throw $this->createAccessDeniedException();
        $this->denyAccessUnlessGranted('ETABLISSEMENT_CONFIGURER', $etablissement);

        $taux = json_decode($request->getContent(), true)['taux'] ?? null;
        if ((!is_int($taux) && !is_float($taux)) || $taux <= 0 || $taux >= 100) {
            return $this->json(['detail' => 'Le taux horaire doit être un nombre compris entre 0 et 100 €.'], 422);
        }

        // Seule cette clé est surchargée : le reste continue d'hériter de la configuration commune.
        $settings = $etablissement->getSettingsOverrides();
        $settings['stage']['gratification_minimale'] = round((float) $taux, 2);
        $etablissement->setSettings($settings);
        $this->em->flush();

        return $this->reponse($etablissement);
    }

    private function reponse(?Etablissement $etablissement): JsonResponse
    {
        return $this->json([
            'taux' => $this->regles->tauxDe($etablissement),
            'etablissement' => $etablissement?->getLibelle(),
            'modifiable' => $etablissement !== null && $this->isGranted('ETABLISSEMENT_CONFIGURER', $etablissement),
        ]);
    }
}
