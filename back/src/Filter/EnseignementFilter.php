<?php

declare(strict_types=1);

namespace App\Filter;

use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\BackwardCompatibleFilterDescriptionTrait;
use ApiPlatform\Metadata\Operation;
use App\Doctrine\PerimetreEnseignement;
use App\Service\Enseignement\AffectationsEnseignement;
use Doctrine\ORM\QueryBuilder;

class EnseignementFilter implements FilterInterface
{
    use BackwardCompatibleFilterDescriptionTrait;

    public function __construct(private readonly AffectationsEnseignement $affectations)
    {
    }

    private const CHEMINS = [
        'ue' => 'enseignementUes.ue',
        'semestre' => 'enseignementUes.ue.semestre',
        'annee' => 'enseignementUes.ue.semestre.annee',
        'departement' => PerimetreEnseignement::PN.'.diplome.departement',
        'personnel' => PerimetreEnseignement::PN.'.anneeUniversitaire',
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
            if ($property === 'personnel') {
                // Les affectations viennent du module qui les porte (prévisionnel de l'Intranet) ; sans lui, aucune ne correspond.
                $source = $this->affectations->source();
                if ($source === null) {
                    $queryBuilder->andWhere('1 = 0');
                    continue;
                }
                PerimetreEnseignement::contraindre($queryBuilder, $queryBuilder->getRootAliases()[0], PerimetreEnseignement::PN.'.anneeUniversitaire', $value, $source);
                continue;
            }
            PerimetreEnseignement::contraindre($queryBuilder, $queryBuilder->getRootAliases()[0], self::CHEMINS[$property], $value);
        }
    }
}
