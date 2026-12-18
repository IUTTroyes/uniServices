<?php

namespace App\Filter;

use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\BackwardCompatibleFilterDescriptionTrait;
use ApiPlatform\Metadata\Operation;
use Doctrine\ORM\QueryBuilder;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Service\Enseignement\AffectationsEnseignement;
use App\Enum\CategoriePersonnelEnum;

class PersonnelFilter implements FilterInterface
{
    use BackwardCompatibleFilterDescriptionTrait;

    public function __construct(private readonly AffectationsEnseignement $affectations)
    {
    }

    public function apply(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        if (isset($context['parameter'])) {
            $parameter = $context['parameter'];
            $property = $parameter->getProperty() ?? $parameter->getKey();
            $this->filterProperty($property, $parameter->getValue(), $queryBuilder, $queryNameGenerator, $resourceClass, $operation, $context);

            return;
        }

        foreach ($context['filters'] ?? [] as $property => $value) {
            $this->filterProperty((string) $property, $value, $queryBuilder, $queryNameGenerator, $resourceClass, $operation, $context);
        }
    }

    protected function filterProperty(
        string $property,
               $value,
        QueryBuilder $queryBuilder,
        QueryNameGeneratorInterface $queryNameGenerator,
        string $resourceClass,
        ?Operation $operation = null,
        array $context = []
    ): void {
        if (null === $value) {
            return;
        }

        $alias = $queryBuilder->getRootAliases()[0];

        if ('departement' === $property && 'aucun' === $value) {
            // Personnels sans aucune affectation de département (Gestion des accès, « Sans département »).
            $sansAlias = $queryNameGenerator->generateJoinAlias('sansDepartement');
            $queryBuilder->andWhere(sprintf('NOT EXISTS (SELECT 1 FROM %s %s WHERE %s.personnel = %s)',
                StructureDepartementPersonnel::class, $sansAlias, $sansAlias, $alias));
            return;
        }
        if ('departement' === $property) {
            $departementPersonnelAlias = $queryNameGenerator->generateJoinAlias('departementPersonnels');
            $departementAlias = $queryNameGenerator->generateJoinAlias('departement');

            $queryBuilder
                ->leftJoin(sprintf('%s.departementsPersonnel', $alias), $departementPersonnelAlias)
                ->leftJoin(sprintf('%s.departement', $departementPersonnelAlias), $departementAlias)
                ->andWhere(sprintf('%s.id = :departement', $departementAlias))
                ->setParameter('departement', $value);
        }
        if ('enseignement' === $property) {
            $source = $this->affectations->source();
            if ($source === null) {
                $queryBuilder->andWhere('1 = 0');
            } else {
                $enseignement = $queryNameGenerator->generateParameterName('enseignement');
                $queryBuilder->setParameter($enseignement, $value)->andWhere(sprintf('%s.id IN (%s)', $alias, $source->dqlPersonnels(
                    $queryNameGenerator->generateJoinAlias('affectation'), $enseignement,
                )));
            }
        }

        if (in_array($property, ['enseignant', 'biatss'], true) && filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
            // Même règle que les rôles calculés de UserEffectivePermissionService : catégorie du personnel,
            // et pour l'enseignant, un prévisionnel sur l'année universitaire active.
            $categorieParameter = $queryNameGenerator->generateParameterName('categorie');
            if ($property === 'biatss') {
                $queryBuilder->andWhere(sprintf('%s.categorie = :%s', $alias, $categorieParameter))
                    ->setParameter($categorieParameter, CategoriePersonnelEnum::BIATSS->value);
            } elseif (($source = $this->affectations->source()) !== null) {
                $affectationAlias = $queryNameGenerator->generateJoinAlias('affectationActive');
                $queryBuilder->andWhere(sprintf('(%1$s.categorie = :%2$s OR %1$s.id IN (%3$s))', $alias, $categorieParameter, $source->dqlPersonnelsActifs($affectationAlias)))
                    ->setParameter($categorieParameter, CategoriePersonnelEnum::ENSEIGNANT->value);
            } else {
                // Sans source d'affectations, seule la catégorie fait l'enseignant.
                $queryBuilder->andWhere(sprintf('%s.categorie = :%s', $alias, $categorieParameter))
                    ->setParameter($categorieParameter, CategoriePersonnelEnum::ENSEIGNANT->value);
            }
        }

        if ('nom' === $property) {
            $queryBuilder
                ->andWhere(sprintf('%s.nom LIKE :nom', $alias))
                ->setParameter('nom', "$value%");
        }

        if ('prenom' === $property) {
            $queryBuilder
                ->andWhere(sprintf('%s.prenom LIKE :prenom', $alias))
                ->setParameter('prenom', "$value%");
        }

        if ('mailUniv' === $property) {
            $queryBuilder
                ->andWhere(sprintf('%s.mailUniv LIKE :mailUniv', $alias))
                ->setParameter('mailUniv', "$value%");
        }

        if ('numeroHarpege' === $property) {
            $queryBuilder
                ->andWhere(sprintf('%s.numeroHarpege LIKE :numeroHarpege', $alias))
                ->setParameter('numeroHarpege', "$value%");
        }

        if ('username' === $property) {
            $queryBuilder
                ->andWhere(sprintf('%s.username LIKE :username', $alias))
                ->setParameter('username', "$value%");
        }

        if ('statut' === $property) {
            $queryBuilder
                ->andWhere(sprintf('%s.statut LIKE :statut', $alias))
                ->setParameter('statut', "$value%");
        }

    }


}
