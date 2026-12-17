<?php

namespace FinanceBundle\Doctrine;

use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\BackwardCompatibleFilterDescriptionTrait;
use ApiPlatform\Metadata\Operation;
use Doctrine\ORM\QueryBuilder;

/**
 * Filtres et tris du tableau des demandes d'achat sur GET /api/finance_bon_commandes (cf. FinanceTableauCriteres).
 */
final class FinanceTableauFilter implements FilterInterface
{
    use BackwardCompatibleFilterDescriptionTrait;

    public function __construct(private readonly FinanceTableauCriteres $criteres)
    {
    }

    public function apply(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $filtres = $context['filters'] ?? [];
        $criteres = array_intersect_key($filtres, array_flip([...FinanceTableauCriteres::PARAMETRES, 'order']));
        if ($criteres !== []) {
            $this->criteres->appliquer($queryBuilder, $queryNameGenerator, $criteres);
        }
    }

    public function getDescription(string $resourceClass): array
    {
        $description = [];
        foreach (FinanceTableauCriteres::PARAMETRES as $parametre) {
            $description[$parametre] = ['property' => null, 'type' => 'string', 'required' => false];
        }

        return $description;
    }
}
