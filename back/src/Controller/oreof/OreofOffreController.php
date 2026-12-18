<?php

namespace App\Controller\oreof;

use App\AnneeUniversitaire\ContexteAnnuel;
use App\Repository\Structure\StructureAnneeUniversitaireRepository;
use App\Repository\Structure\StructureDiplomeRepository;
use App\Service\OReOF\OreofClient;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpExceptionInterface;

/**
 * Parcours de l'offre ORéOF, à plat, pour choisir celui à rattacher à un diplôme.
 * Seuls les parcours dont `annee` correspond à l'année universitaire sélectionnée sont renvoyés. Paramètres : `diplome` (obligatoire : diplôme à rattacher, sert au contrôle d'accès et à l'établissement), `q` (texte libre sur la formation ou le parcours), `type` (défaut « Bachelor Universitaire de Technologie »).
 * 
 */
#[Route(path: '/api/oreof/offre', name: 'oreof_offre', methods: ['GET'])]
#[IsGranted('IS_AUTHENTICATED_FULLY')]
#[ContexteAnnuel('annuel', 'Seuls les parcours ORéOF de l’année universitaire sélectionnée sont proposés.')]
class OreofOffreController extends AbstractController
{
    public function __invoke(Request $request, OreofClient $client, StructureDiplomeRepository $diplomes, StructureAnneeUniversitaireRepository $annees): Response
    {
        $diplome = $diplomes->find((int) $request->query->get('diplome'));
        if ($diplome === null) {
            throw $this->createNotFoundException();
        }
        $this->denyAccessUnlessGranted('CAN_EDIT_DIPLOME', $diplome);

        // L'API ORéOF date chaque parcours (`annee`, ex. 2026 pour 2026-2027) : on ne garde que celui de l'année sélectionnée.
        $anneeUniv = $annees->find((int) $request->attributes->get('_annee_universitaire_id'));
        if ($anneeUniv === null) {
            return new JsonResponse(['message' => 'Aucune année universitaire sélectionnée.'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $q = mb_strtolower(trim((string) $request->query->get('q', '')));
        $type = mb_strtolower((string) $request->query->get('type', 'Bachelor Universitaire de Technologie'));

        try {
            $offre = $client->offre($diplome->getDepartement()?->getEtablissement());
        } catch (HttpExceptionInterface|\RuntimeException) {
            return new JsonResponse(['message' => 'ORéOF est injoignable, réessayez plus tard.'], Response::HTTP_BAD_GATEWAY);
        }

        $parcours = [];
        foreach ($offre as $formation) {
            $libelleFormation = (string) ($formation['libelle'] ?? '');
            if ($type !== '' && !str_contains(mb_strtolower($libelleFormation), $type)) {
                continue;
            }
            foreach ($formation['parcours'] ?? [] as $p) {
                $ligne = [
                    'id' => $p['id'],
                    'uuid' => $p['uuid_parcours'] ?? null,
                    'idPrecedent' => $p['id_old'] ?? null,
                    'formation' => $libelleFormation,
                    'parcours' => $p['libelle'] ?? '',
                    'annee' => $p['annee'] ?? null,
                ];
                if ((int) ($p['annee'] ?? 0) !== $anneeUniv->getAnnee()) {
                    continue;
                }
                if ($q === '' || str_contains(mb_strtolower($libelleFormation . ' ' . $ligne['parcours']), $q)) {
                    $parcours[] = $ligne;
                }
            }
        }

        return new JsonResponse($parcours);
    }
}
