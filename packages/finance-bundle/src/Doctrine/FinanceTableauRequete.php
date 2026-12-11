<?php

namespace FinanceBundle\Doctrine;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use Doctrine\ORM\QueryBuilder;
use FinanceBundle\Entity\FinanceBonCommande;
use FinanceBundle\Repository\FinanceBonCommandeRepository;

/**
 * Requête des demandes visibles par l'utilisateur courant (FinanceVisibiliteExtension, contexte d'établissement compris)
 * restreinte aux critères du tableau : base commune des indicateurs et de l'export.
 */
final class FinanceTableauRequete
{
    public function __construct(
        private readonly FinanceBonCommandeRepository $commandes,
        private readonly FinanceVisibiliteExtension $visibilite,
        private readonly FinanceTableauCriteres $criteres,
    ) {
    }

    /**
     * @param array<string, mixed> $criteres paramètres de FinanceTableauCriteres (et « order »)
     */
    public function creer(array $criteres): QueryBuilder
    {
        $qb = $this->commandes->createQueryBuilder('c');
        $noms = new QueryNameGenerator();
        $this->visibilite->applyToCollection($qb, $noms, FinanceBonCommande::class);
        $this->criteres->appliquer($qb, $noms, array_intersect_key($criteres, array_flip([...FinanceTableauCriteres::PARAMETRES, 'order'])));

        return $qb;
    }
}
