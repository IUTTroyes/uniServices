<?php

namespace DocumentBundle\Filter;

use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\BackwardCompatibleFilterDescriptionTrait;
use ApiPlatform\Metadata\Operation;
use Doctrine\ORM\QueryBuilder;
use DocumentBundle\Repository\DocumentCategoryRepository;

/** Filtres de la liste des documents : recherche (q), catégorie et ses sous-catégories (categorie), favoris (favori). */
final class DocumentListeFilter implements FilterInterface
{
    use BackwardCompatibleFilterDescriptionTrait;

    public function __construct(private readonly DocumentCategoryRepository $categories) {}

    public function apply(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $parametre = $context['parameter'] ?? null;
        $valeur = $parametre?->getValue();
        if (!\is_scalar($valeur) || (string) $valeur === '') {
            return;
        }

        $alias = $queryBuilder->getRootAliases()[0];
        $nom = $queryNameGenerator->generateParameterName($parametre->getKey());

        match ($parametre->getKey()) {
            'q' => $queryBuilder
                ->andWhere(sprintf('(LOWER(%1$s.titre) LIKE :%2$s OR LOWER(%1$s.description) LIKE :%2$s OR LOWER(%1$s.author) LIKE :%2$s OR LOWER(%1$s.tags) LIKE :%2$s)', $alias, $nom))
                ->setParameter($nom, '%'.addcslashes(mb_strtolower(trim((string) $valeur)), '%_\\').'%'),
            'categorie' => $queryBuilder
                ->andWhere(sprintf('IDENTITY(%s.category) IN (:%s)', $alias, $nom))
                ->setParameter($nom, $this->categories->idsAvecDescendants((int) $valeur)),
            'favori' => filter_var($valeur, \FILTER_VALIDATE_BOOL) ? $queryBuilder->andWhere($alias.'.isFavorite = true') : null,
            default => null,
        };
    }
}
