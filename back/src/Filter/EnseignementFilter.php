<?php

declare(strict_types=1);

namespace App\Filter;

use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\BackwardCompatibleFilterDescriptionTrait;
use ApiPlatform\Metadata\Operation;
use App\Doctrine\PerimetreEnseignement;
use Doctrine\ORM\QueryBuilder;

class EnseignementFilter implements FilterInterface
{
    use BackwardCompatibleFilterDescriptionTrait;

    private const CHEMINS = [
        'ue' => 'enseignementUes.ue',
        'semestre' => 'enseignementUes.ue.semestre',
        'annee' => 'enseignementUes.ue.semestre.annee',
        'departement' => PerimetreEnseignement::PN.'.diplome.departement',
        'personnel' => 'previsionnels.personnel',
    ];

    public function apply(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $parameter = $context['parameter'] ?? null;
        $filters = $context['filters'] ?? [];
        if ($parameter !== null) {
            // API Platform transmet un seul paramètre. AnnualQueryExtension résout aussi les en-têtes et les IRI.
            $filters = [($parameter->getProperty() ?? $parameter->getKey()) => $parameter->getValue()];
        } elseif (isset($filters['anneeUniversitaire'])) {
            PerimetreEnseignement::contraindre($queryBuilder, $queryBuilder->getRootAliases()[0], PerimetreEnseignement::PN.'.anneeUniversitaire', $filters['anneeUniversitaire']);
        }

        foreach ($filters as $property => $value) {
            if ($value === null || !isset(self::CHEMINS[$property])) {
                continue;
            }
            if ($property === 'personnel' && !$queryBuilder->getEntityManager()->getClassMetadata($resourceClass)->hasAssociation('previsionnels')) {
                // Sans le module Intranet, aucun prévisionnel ne peut correspondre.
                $queryBuilder->andWhere('1 = 0');
                continue;
            }
            PerimetreEnseignement::contraindre($queryBuilder, $queryBuilder->getRootAliases()[0], self::CHEMINS[$property], $value);
        }
    }
}
