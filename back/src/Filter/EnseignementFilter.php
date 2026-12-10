<?php

namespace App\Filter;

use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\BackwardCompatibleFilterDescriptionTrait;
use ApiPlatform\Metadata\Operation;
use Doctrine\ORM\Query\Expr\Join;
use Doctrine\ORM\QueryBuilder;

class EnseignementFilter implements FilterInterface
{
    use BackwardCompatibleFilterDescriptionTrait;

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

    protected function filterProperty(string $property, mixed $value, QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        if (null === $value) {
            return;
        }

        $alias = $queryBuilder->getRootAliases()[0];

        $queryBuilder->distinct();

        if ('semestre' === $property) {
            $enseignementUeAlias = $this->getOrCreateInnerJoin($queryBuilder, $queryNameGenerator, $alias, 'enseignementUes', 'enseignementUe');
            $ueAlias = $this->getOrCreateInnerJoin($queryBuilder, $queryNameGenerator, $enseignementUeAlias, 'ue', 'ue');

            $queryBuilder
                ->andWhere("$ueAlias.semestre = :semestre")
                ->setParameter('semestre', $value);
        }

        if ('personnel' === $property) {
            $previsionnelAlias = $this->getOrCreateInnerJoin($queryBuilder, $queryNameGenerator, $alias, 'previsionnels', 'previsionnel');
            $personnelAlias = $this->getOrCreateInnerJoin($queryBuilder, $queryNameGenerator, $previsionnelAlias, 'personnel', 'personnel');

            $queryBuilder
                ->andWhere("$personnelAlias.id = :personnel")
                ->setParameter('personnel', $value);
            if ($context['filters']['anneeUniversitaire'] ?? null) {
                $anneeUniversitaireAlias = $this->getOrCreateInnerJoin($queryBuilder, $queryNameGenerator, $previsionnelAlias, 'anneeUniversitaire', 'anneeUniversitaire');
                $queryBuilder
                    ->andWhere("$anneeUniversitaireAlias.id = :anneeUniversitaireId")
                    ->setParameter('anneeUniversitaireId', $context['filters']['anneeUniversitaire']);
            }
        }

        if ('annee' === $property) {
            $enseignementUeAlias = $this->getOrCreateInnerJoin($queryBuilder, $queryNameGenerator, $alias, 'enseignementUes', 'enseignementUe');
            $ueAlias = $this->getOrCreateInnerJoin($queryBuilder, $queryNameGenerator, $enseignementUeAlias, 'ue', 'ue');
            $semestreAlias = $this->getOrCreateInnerJoin($queryBuilder, $queryNameGenerator, $ueAlias, 'semestre', 'semestre');

            $queryBuilder
                ->andWhere("$semestreAlias.annee = :annee")
                ->setParameter('annee', $value);
        }

        if ('departement' === $property) {
            $enseignementUeAlias = $this->getOrCreateInnerJoin($queryBuilder, $queryNameGenerator, $alias, 'enseignementUes', 'enseignementUe');
            $ueAlias = $this->getOrCreateInnerJoin($queryBuilder, $queryNameGenerator, $enseignementUeAlias, 'ue', 'ue');
            $semestreAlias = $this->getOrCreateInnerJoin($queryBuilder, $queryNameGenerator, $ueAlias, 'semestre', 'semestre');
            $anneeAlias = $this->getOrCreateInnerJoin($queryBuilder, $queryNameGenerator, $semestreAlias, 'annee', 'annee');
            $pnAlias = $this->getOrCreateInnerJoin($queryBuilder, $queryNameGenerator, $anneeAlias, 'pn', 'pn');
            $diplomeAlias = $this->getOrCreateInnerJoin($queryBuilder, $queryNameGenerator, $pnAlias, 'diplome', 'diplome');
            $departementAlias = $this->getOrCreateInnerJoin($queryBuilder, $queryNameGenerator, $diplomeAlias, 'departement', 'departement');

            $queryBuilder
                ->andWhere("$departementAlias.id = :departement")
                ->setParameter('departement', $value);

            $anneeUniversitaireId = $context['filters']['anneeUniversitaire'] ?? null;
            if ($anneeUniversitaireId) {
                $anneeUniversitaireAlias = $this->getOrCreateInnerJoin($queryBuilder, $queryNameGenerator, $pnAlias, 'anneeUniversitaire', 'anneeUniversitaire');
                $queryBuilder
                    ->andWhere("$anneeUniversitaireAlias.id = :anneeUniversitaireId")
                    ->setParameter('anneeUniversitaireId', $anneeUniversitaireId);
            }
        }

        if ('ue' === $property) {
            $enseignementUeAlias = $this->getOrCreateInnerJoin($queryBuilder, $queryNameGenerator, $alias, 'enseignementUes', 'enseignementUe');
            $ueAlias = $this->getOrCreateInnerJoin($queryBuilder, $queryNameGenerator, $enseignementUeAlias, 'ue', 'ue');

            $queryBuilder
                ->andWhere("$ueAlias.id = :ue")
                ->setParameter('ue', $value);
        }
    }

    private function getOrCreateInnerJoin(QueryBuilder $qb, QueryNameGeneratorInterface $names, string $fromAlias, string $association, string $prefix): string
    {
        $target = $fromAlias.'.'.$association;
        foreach ($qb->getDQLPart('join') as $joins) {
            foreach ($joins as $join) {
                if ($join->getJoin() === $target && $join->getJoinType() === Join::INNER_JOIN && empty($join->getCondition())) {
                    return $join->getAlias();
                }
            }
        }
        do {
            $joinAlias = $names->generateJoinAlias($prefix);
        } while (in_array($joinAlias, $qb->getAllAliases(), true));
        $qb->innerJoin($target, $joinAlias);

        return $joinAlias;
    }
}
