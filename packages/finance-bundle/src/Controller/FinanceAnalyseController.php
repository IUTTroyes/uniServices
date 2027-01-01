<?php

namespace FinanceBundle\Controller;

use FinanceBundle\Doctrine\FinanceTableauRequete;
use FinanceBundle\Service\FinanceAnalyse;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Analyse des demandes d'achat visibles par la personne connectée (même visibilité que la liste).
 * Paramètres : « annee » (année civile de la demande, « toutes » ; par défaut la plus récente) et « departement ».
 */
#[\App\AnneeUniversitaire\ContexteAnnuel('independant', 'Identité, paramétrage partagé ou données sans année universitaire.')]
class FinanceAnalyseController extends AbstractController
{
    public function __construct(
        private readonly FinanceTableauRequete $requete,
        private readonly FinanceAnalyse $analyse,
    ) {
    }

    #[Route('/api/finance_bon_commandes/analyse', name: 'api_finance_bon_commandes_analyse', methods: ['GET'], priority: 10)]
    public function analyse(Request $request): JsonResponse
    {
        // La visibilité de chaque demande est appliquée dans la requête (FinanceVisibiliteExtension).
        $this->denyAccessUnlessGranted('IS_AUTHENTICATED_FULLY');

        $lignes = $this->requete->creer(['departement' => $request->query->get('departement')])
            ->select('c.statut AS statut, c.montantTtc AS montantTtc, c.montantHt AS montantHt, c.prestation AS prestation, c.commandeSurMarche AS commandeSurMarche')
            ->addSelect('c.dateDemande AS dateDemande, c.dateVisaEngagement AS dateVisaEngagement, c.dateArriveeFacture AS dateArriveeFacture, c.datePaiement AS datePaiement')
            ->addSelect('ad.id AS departementId, ad.libelle AS departementLibelle, ase.id AS serviceId, ase.libelle AS serviceLibelle')
            ->addSelect('af.id AS fournisseurId, af.nomFournisseur AS fournisseurNom, af.numeroFournisseur AS fournisseurNumero')
            ->leftJoin('c.departement', 'ad')
            ->leftJoin('c.service', 'ase')
            ->leftJoin('c.fournisseur', 'af')
            ->getQuery()->getArrayResult();

        $anneeDe = static fn (array $l): ?int => $l['dateDemande'] instanceof \DateTimeInterface ? (int) $l['dateDemande']->format('Y') : null;
        $annees = array_values(array_unique(array_filter(array_map($anneeDe, $lignes))));
        rsort($annees);

        $choix = $request->query->get('annee');
        $annee = $choix === 'toutes' ? null : (ctype_digit((string) $choix) ? (int) $choix : ($annees[0] ?? null));
        if ($annee !== null) {
            $lignes = array_values(array_filter($lignes, static fn (array $l): bool => $anneeDe($l) === $annee));
        }

        // Départements proposés dans le filtre : ceux des demandes visibles, indépendamment du filtre choisi.
        $departements = $this->requete->creer([])
            ->select('DISTINCT d.id AS id, d.libelle AS libelle, d.couleur AS couleur')
            ->innerJoin('c.departement', 'd')
            ->orderBy('d.libelle', 'ASC')
            ->getQuery()->getArrayResult();

        return new JsonResponse([
            'annee' => $annee,
            'annees' => $annees,
            'departements' => $departements,
            ...$this->analyse->calculer($lignes, $annee),
        ]);
    }
}
