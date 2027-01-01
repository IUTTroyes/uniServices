<?php

namespace DocumentBundle\Filter;

use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\BackwardCompatibleFilterDescriptionTrait;
use ApiPlatform\Metadata\Operation;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use Doctrine\ORM\QueryBuilder;
use DocumentBundle\Repository\DocumentCategoryRepository;
use DocumentBundle\Repository\DocumentFavoriRepository;
use Symfony\Bundle\SecurityBundle\Security;

/** Filtres de la liste des documents : recherche (q), catégorie et ses sous-catégories (categorie), favoris (favori), département affiché avec les documents communs (departement). */
final class DocumentListeFilter implements FilterInterface
{
    use BackwardCompatibleFilterDescriptionTrait;

    public function __construct(
        private readonly DocumentCategoryRepository $categories,
        private readonly Security $security,
    ) {}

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
            'favori' => filter_var($valeur, \FILTER_VALIDATE_BOOL) ? $this->favoris($queryBuilder) : null,
            'departement' => self::departement($queryBuilder, (int) $valeur),
            default => null,
        };
    }

    /** Choix d'affichage, qui s'ajoute aux droits : le département sélectionné et les documents communs. */
    public static function departement(QueryBuilder $queryBuilder, int $departement): void
    {
        $alias = $queryBuilder->getRootAliases()[0];
        $queryBuilder
            ->andWhere(sprintf('(%1$s.departement IS NULL OR IDENTITY(%1$s.departement) = :documentDepartementAffiche)', $alias))
            ->setParameter('documentDepartementAffiche', $departement);
    }

    private function favoris(QueryBuilder $queryBuilder): void
    {
        $compte = $this->security->getUser();
        if ($compte instanceof Personnel || $compte instanceof Etudiant) {
            DocumentFavoriRepository::restreindre($queryBuilder, $compte);
        } else {
            $queryBuilder->andWhere('1 = 0');
        }
    }
}
