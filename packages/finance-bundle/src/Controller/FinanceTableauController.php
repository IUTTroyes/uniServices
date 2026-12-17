<?php

namespace FinanceBundle\Controller;

use FinanceBundle\Doctrine\FinanceTableauCriteres as Criteres;
use FinanceBundle\Doctrine\FinanceTableauRequete;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Indicateurs du tableau de bord, calculés côté serveur sur les demandes visibles qui répondent aux critères du
 * tableau (mêmes paramètres que GET /api/finance_bon_commandes, cf. FinanceTableauCriteres).
 */
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Identité, paramétrage partagé ou données sans année universitaire.')]
class FinanceTableauController extends AbstractController
{
    public function __construct(private readonly FinanceTableauRequete $requete)
    {
    }

    #[Route('/api/finance_bon_commandes/indicateurs', name: 'api_finance_bon_commandes_indicateurs', methods: ['GET'], priority: 10)]
    public function indicateurs(Request $request): JsonResponse
    {
        // La visibilité de chaque demande est appliquée dans la requête (FinanceVisibiliteExtension).
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');
        $criteres = $request->query->all();
        unset($criteres['order']);

        $parStatut = $this->requete->creer($criteres)
            ->select('c.statut AS statut, COUNT(c.id) AS nombre, SUM(COALESCE(c.montantTtc, c.montantHt)) AS montant')
            ->groupBy('c.statut')
            ->getQuery()->getArrayResult();

        $total = 0;
        $montantEngage = 0.0;
        $enInstruction = 0;
        $attenteServiceFait = 0;
        $statuts = [];
        foreach ($parStatut as $ligne) {
            $statut = $ligne['statut'] instanceof \BackedEnum ? $ligne['statut']->value : (string) $ligne['statut'];
            $nombre = (int) $ligne['nombre'];
            $statuts[$statut] = $nombre;
            $total += $nombre;
            if (\in_array($statut, Criteres::valeurs(Criteres::STATUTS_ENGAGES), true)) $montantEngage += (float) $ligne['montant'];
            if (\in_array($statut, Criteres::valeurs(Criteres::STATUTS_INSTRUCTION), true)) $enInstruction += $nombre;
            if (\in_array($statut, Criteres::valeurs(Criteres::STATUTS_ATTENTE_SERVICE_FAIT), true)) $attenteServiceFait += $nombre;
        }

        // Départements proposés dans le filtre : ceux des demandes visibles, indépendamment des autres critères.
        $departements = $this->requete->creer([])
            ->select('DISTINCT d.id AS id, d.libelle AS libelle, d.couleur AS couleur')
            ->innerJoin('c.departement', 'd')
            ->orderBy('d.libelle', 'ASC')
            ->getQuery()->getArrayResult();

        return new JsonResponse([
            'total' => $total,
            'montantEngage' => round($montantEngage, 2),
            'enInstruction' => $enInstruction,
            'attenteServiceFait' => $attenteServiceFait,
            'parStatut' => $statuts,
            'departements' => $departements,
        ]);
    }
}
