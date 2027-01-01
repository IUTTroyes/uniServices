<?php

namespace FinanceBundle\Service;

use App\Entity\Etablissement;
use App\Entity\Users\Personnel;
use Doctrine\ORM\EntityManagerInterface;
use FinanceBundle\Doctrine\FinanceTableauCriteres as Criteres;
use FinanceBundle\Entity\FinanceBonCommande;
use FinanceBundle\Entity\FinanceBudget;
use FinanceBundle\Security\FinanceAccess;

/**
 * Consommation des enveloppes : montants (TTC, à défaut HT) des demandes de l'année civile, engagés ou en instruction.
 * Elle porte sur toutes les demandes de la structure : l'appelant vérifie que la personne peut voir cette structure.
 */
final class FinanceBudgetService
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly FinanceAccess $access)
    {
    }

    public function peutGerer(mixed $user, ?Etablissement $etablissement): bool
    {
        return $this->access->estGestionnaireInstance($user)
            || ($user instanceof Personnel && $etablissement !== null && \in_array($etablissement->getId(), $this->access->etablissementsGeres($user), true));
    }

    /** @return array<string, array{engage: float, instruction: float}> clés « d<id> » et « s<id> » */
    public function consommations(int $annee): array
    {
        $engages = Criteres::valeurs(Criteres::STATUTS_ENGAGES);
        $lignes = $this->em->getRepository(FinanceBonCommande::class)->createQueryBuilder('c')
            ->select('IDENTITY(c.departement) AS departement, IDENTITY(c.service) AS service, c.statut AS statut, SUM(COALESCE(c.montantTtc, c.montantHt)) AS montant')
            ->where('c.dateDemande >= :debut AND c.dateDemande < :fin AND c.statut IN (:statuts)')
            ->setParameter('debut', new \DateTime($annee.'-01-01'))
            ->setParameter('fin', new \DateTime(($annee + 1).'-01-01'))
            ->setParameter('statuts', [...$engages, ...Criteres::valeurs(Criteres::STATUTS_INSTRUCTION)])
            ->groupBy('c.departement, c.service, c.statut')
            ->getQuery()->getArrayResult();

        $totaux = [];
        foreach ($lignes as $ligne) {
            $cle = $ligne['service'] !== null ? 's'.$ligne['service'] : 'd'.$ligne['departement'];
            $statut = $ligne['statut'] instanceof \BackedEnum ? $ligne['statut']->value : $ligne['statut'];
            $totaux[$cle] ??= ['engage' => 0.0, 'instruction' => 0.0];
            $totaux[$cle][\in_array($statut, $engages, true) ? 'engage' : 'instruction'] += (float) $ligne['montant'];
        }

        return $totaux;
    }

    /**
     * Situation de l'enveloppe dont relève la demande, ou null si aucune n'est définie.
     *
     * @return array{annee: int, enveloppe: float, engage: float, reste: float, depassement: bool}|null
     */
    public function pour(FinanceBonCommande $commande): ?array
    {
        $annee = (int) ($commande->getDateDemande()?->format('Y') ?? date('Y'));
        $service = $commande->getService();
        $structure = $service ?? $commande->getDepartement();
        if ($structure === null) {
            return null;
        }
        $budget = $this->em->getRepository(FinanceBudget::class)->findOneBy(['annee' => $annee, $service !== null ? 'service' : 'departement' => $structure]);
        if ($budget === null) {
            return null;
        }
        $engage = $this->consommations($annee)[($service !== null ? 's' : 'd').$structure->getId()]['engage'] ?? 0.0;
        $reste = round((float) $budget->getMontant() - $engage, 2);

        return [
            'annee' => $annee,
            'enveloppe' => (float) $budget->getMontant(),
            'engage' => round($engage, 2),
            'reste' => $reste,
            // Cette demande, pas encore engagée, ferait-elle dépasser ?
            'depassement' => (float) ($commande->getMontantTtc() ?? $commande->getMontantHt() ?? 0) > $reste + 0.005,
        ];
    }
}
