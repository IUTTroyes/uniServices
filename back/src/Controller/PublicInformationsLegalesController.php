<?php

namespace App\Controller;

use App\Repository\EtablissementRepository;
use App\Service\Etablissement\EtablissementSettingsService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;

/** Données des pages légales (mentions, données personnelles, accessibilité), consultables sans connexion. */
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Identité, paramétrage partagé ou données sans année universitaire.')]
final class PublicInformationsLegalesController
{
    #[Route('/api/public/informations-legales', name: 'api_public_informations_legales', methods: ['GET'])]
    public function __invoke(EtablissementRepository $repository, EtablissementSettingsService $settings): JsonResponse
    {
        $etablissement = $repository->findSingleEtablissement();
        if ($etablissement === null) {
            return new JsonResponse(['etablissement' => null]);
        }
        $reglages = $settings->getSettings($etablissement);
        $pages = $reglages['pages_legales'] ?? [];

        // Liste explicite : ne jamais sérialiser les paramètres privés de l'établissement.
        return new JsonResponse([
            'etablissement' => [
                'libelle' => $etablissement->getLibelle(),
                'universite' => $etablissement->getUniversite()->getLibelle(),
                'adresse' => $etablissement->getAdresse()?->toArray(),
                'telephone' => $etablissement->getTelephone(),
                'site_web' => $etablissement->getSiteWeb(),
                'directeur' => $etablissement->getDirecteurNom(),
            ],
            'contact_support' => $reglages['contact_support'] ?? null,
            'contact_rgpd' => $reglages['emails']['contact_rgpd'] ?? null,
            'mentions_legales' => $pages['mentions_legales'] ?? null,
            'donnees_personnelles' => $pages['donnees_personnelles'] ?? null,
            'accessibilite' => $pages['accessibilite'] ?? null,
            'accessibilite_statut' => $pages['accessibilite_statut'] ?? 'non',
        ]);
    }
}
