<?php

namespace App\Filter;

use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\BackwardCompatibleFilterDescriptionTrait;
use ApiPlatform\Metadata\Operation;
use App\Doctrine\SousRequetePerimetre;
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

    protected function filterProperty(string $property, $value, QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        if (null === $value) {
            return;
        }

        $alias = $queryBuilder->getRootAliases()[0];
        // Chaque critère passe par une sous-requête `id IN (...)` : la requête principale n'est ni dupliquée
        // par les jointures sur les collections, ni soumise à un DISTINCT sur les colonnes TEXT/JSON.
        $anneeUniversitaireId = $context['filters']['anneeUniversitaire'] ?? null;

        if ('semestre' === $property) {
            [$sub, $a] = SousRequetePerimetre::chemin($queryBuilder, $resourceClass, 'enseignementUes.ue', 'ens_semestre');
            $parameter = $queryNameGenerator->generateParameterName('semestre');
            $sub->andWhere($a['enseignementUes.ue'].'.semestre = :'.$parameter);
            $queryBuilder->andWhere(SousRequetePerimetre::condition($queryBuilder, $resourceClass, $alias, $sub))->setParameter($parameter, $value);
        }

        if ('personnel' === $property) {
            // si il y a des previsionnels avec des personnels (même prévisionnel pour l'année universitaire)
            [$sub, $a] = SousRequetePerimetre::chemin($queryBuilder, $resourceClass, 'previsionnels.personnel', 'ens_personnel');
            $parameter = $queryNameGenerator->generateParameterName('personnel');
            $sub->andWhere($a['previsionnels.personnel'].'.id = :'.$parameter);
            $queryBuilder->setParameter($parameter, $value);
            if ($anneeUniversitaireId) {
                $b = SousRequetePerimetre::joindre($queryBuilder, $sub, $a['previsionnels'], 'anneeUniversitaire', 'ens_personnel');
                $anneeParameter = $queryNameGenerator->generateParameterName('anneeUniversitaireId');
                $sub->andWhere($b['anneeUniversitaire'].'.id = :'.$anneeParameter);
                $queryBuilder->setParameter($anneeParameter, $anneeUniversitaireId);
            }
            $queryBuilder->andWhere(SousRequetePerimetre::condition($queryBuilder, $resourceClass, $alias, $sub));
        }

        if ('annee' === $property) {
            [$sub, $a] = SousRequetePerimetre::chemin($queryBuilder, $resourceClass, 'enseignementUes.ue.semestre', 'ens_annee');
            $parameter = $queryNameGenerator->generateParameterName('annee');
            $sub->andWhere($a['enseignementUes.ue.semestre'].'.annee = :'.$parameter);
            $queryBuilder->andWhere(SousRequetePerimetre::condition($queryBuilder, $resourceClass, $alias, $sub))->setParameter($parameter, $value);
        }

        if ('departement' === $property) {
            // diplome et anneeUniversitaire portés par le même PN, comme avant
            [$sub, $a] = SousRequetePerimetre::chemin($queryBuilder, $resourceClass, 'enseignementUes.ue.semestre.annee.pn.diplome.departement', 'ens_departement');
            $parameter = $queryNameGenerator->generateParameterName('departement');
            $sub->andWhere($a['enseignementUes.ue.semestre.annee.pn.diplome.departement'].'.id = :'.$parameter);
            $queryBuilder->setParameter($parameter, $value);
            if ($anneeUniversitaireId) {
                $b = SousRequetePerimetre::joindre($queryBuilder, $sub, $a['enseignementUes.ue.semestre.annee.pn'], 'anneeUniversitaire', 'ens_departement');
                $anneeParameter = $queryNameGenerator->generateParameterName('anneeUniversitaireId');
                $sub->andWhere($b['anneeUniversitaire'].'.id = :'.$anneeParameter);
                $queryBuilder->setParameter($anneeParameter, $anneeUniversitaireId);
            }
            $queryBuilder->andWhere(SousRequetePerimetre::condition($queryBuilder, $resourceClass, $alias, $sub));
        }

        if ('ue' === $property) {
            [$sub, $a] = SousRequetePerimetre::chemin($queryBuilder, $resourceClass, 'enseignementUes.ue', 'ens_ue');
            $parameter = $queryNameGenerator->generateParameterName('ue');
            $sub->andWhere($a['enseignementUes.ue'].'.id = :'.$parameter);
            $queryBuilder->andWhere(SousRequetePerimetre::condition($queryBuilder, $resourceClass, $alias, $sub))->setParameter($parameter, $value);
        }
    }


}
