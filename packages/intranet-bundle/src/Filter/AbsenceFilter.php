<?php

namespace IntranetBundle\Filter;

use ApiPlatform\Doctrine\Orm\Filter\AbstractFilter;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\ApiFilter;
use ApiPlatform\Metadata\Operation;
use Doctrine\ORM\QueryBuilder;
use IntranetBundle\Enum\EtatJustificatifEnum;

#[ApiFilter(AbsenceFilter::class)]
class AbsenceFilter extends AbstractFilter
{
    protected function filterProperty(string $property, mixed $value, QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        if (null === $value) {
            return;
        }

        $alias = $queryBuilder->getRootAliases()[0];

        if ('anneeUniversitaire' === $property) {
            $scolariteSemestreAlias = $this->getOrCreateJoin($queryBuilder, $queryNameGenerator, $alias, 'scolariteSemestre');
            $scolariteAlias = $this->getOrCreateJoin($queryBuilder, $queryNameGenerator, $scolariteSemestreAlias, 'scolarite');
            $anneeUniversitaireAlias = $this->getOrCreateJoin($queryBuilder, $queryNameGenerator, $scolariteAlias, 'anneeUniversitaire');
            $param = $queryNameGenerator->generateParameterName('anneeUniversitaire');

            $queryBuilder
                ->andWhere(sprintf('%s.id = :%s', $anneeUniversitaireAlias, $param))
                ->setParameter($param, $value);
        }

        if ('annee' === $property) {
            $scolariteSemestreAlias = $this->getOrCreateJoin($queryBuilder, $queryNameGenerator, $alias, 'scolariteSemestre');
            $semestreAlias = $this->getOrCreateJoin($queryBuilder, $queryNameGenerator, $scolariteSemestreAlias, 'semestre');
            $anneeAlias = $this->getOrCreateJoin($queryBuilder, $queryNameGenerator, $semestreAlias, 'annee');
            $param = $queryNameGenerator->generateParameterName('annee');

            $queryBuilder
                ->andWhere(sprintf('%s.id = :%s', $anneeAlias, $param))
                ->setParameter($param, $value);
        }

        if ('justifiee' === $property) {
            if (is_string($value) && '' === trim($value)) {
                return;
            }

            $justifiee = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if (null === $justifiee) {
                return;
            }

            $param = $queryNameGenerator->generateParameterName('justifiee');
            $justificatifAlias = $this->getOrCreateJoin($queryBuilder, $queryNameGenerator, $alias, 'absenceJustificatif');

            if (true === $justifiee) {
                $queryBuilder
                    ->andWhere(sprintf('%s.etat = :%s', $justificatifAlias, $param))
                    ->setParameter($param, EtatJustificatifEnum::VALIDE);
            } else {
                $queryBuilder
                    ->andWhere(sprintf('(%s.id IS NULL OR %s.etat != :%s)', $justificatifAlias, $justificatifAlias, $param))
                    ->setParameter($param, EtatJustificatifEnum::VALIDE);
            }
        }

        if ('etudiant' === $property) {
            $search = trim((string) $value);
            if ('' === $search) {
                return;
            }

            $scolariteSemestreAlias = $this->getOrCreateJoin($queryBuilder, $queryNameGenerator, $alias, 'scolariteSemestre');
            $scolariteAlias = $this->getOrCreateJoin($queryBuilder, $queryNameGenerator, $scolariteSemestreAlias, 'scolarite');
            $etudiantAlias = $this->getOrCreateJoin($queryBuilder, $queryNameGenerator, $scolariteAlias, 'etudiant');
            $param = $queryNameGenerator->generateParameterName('etudiant');

            $queryBuilder
                ->andWhere(sprintf(
                    "(LOWER(CONCAT(%s.prenom, ' ', %s.nom)) LIKE :%s OR LOWER(CONCAT(%s.nom, ' ', %s.prenom)) LIKE :%s)",
                    $etudiantAlias,
                    $etudiantAlias,
                    $param,
                    $etudiantAlias,
                    $etudiantAlias,
                    $param
                ))
                ->setParameter($param, sprintf('%%%s%%', mb_strtolower($search)));
        }

        if ('groupe' === $property) {
            if ('' === trim((string) $value)) {
                return;
            }

            $scolariteSemestreAlias = $this->getOrCreateJoin($queryBuilder, $queryNameGenerator, $alias, 'scolariteSemestre');
            $groupeAlias = $this->getOrCreateJoin($queryBuilder, $queryNameGenerator, $scolariteSemestreAlias, 'groupes');
            $param = $queryNameGenerator->generateParameterName('groupe');

            $queryBuilder
                ->andWhere(sprintf('%s.id = :%s', $groupeAlias, $param))
                ->setParameter($param, (int) $value);
        }

        if ('event' === $property) {
            $eventAlias = $this->getOrCreateJoin($queryBuilder, $queryNameGenerator, $alias, 'event');
            $param = $queryNameGenerator->generateParameterName('event');

            $queryBuilder
                ->andWhere(sprintf('%s.id = :%s', $eventAlias, $param))
                ->setParameter($param, $value);
        }

        if ('enseignement' === $property) {
            $eventAlias = $this->getOrCreateJoin($queryBuilder, $queryNameGenerator, $alias, 'event');
            $param = $queryNameGenerator->generateParameterName('enseignement');
            $queryBuilder
                ->andWhere(sprintf('IDENTITY(%s.enseignement) = :%s', $eventAlias, $param))
                ->setParameter($param, $value);
        }

        if ('personnel' === $property) {
            $personnelAlias = $this->getOrCreateJoin($queryBuilder, $queryNameGenerator, $alias, 'personnel');
            $param = $queryNameGenerator->generateParameterName('personnel');

            $queryBuilder
                ->andWhere(sprintf('%s.id = :%s', $personnelAlias, $param))
                ->setParameter($param, $value);
        }

        if ('scolariteSemestre' === $property) {
            $scolariteSemestreAlias = $this->getOrCreateJoin($queryBuilder, $queryNameGenerator, $alias, 'scolariteSemestre');
            $param = $queryNameGenerator->generateParameterName('scolariteSemestre');

            $queryBuilder
                ->andWhere(sprintf('%s.id = :%s', $scolariteSemestreAlias, $param))
                ->setParameter($param, $value);
        }
    }

    private function getOrCreateJoin(QueryBuilder $qb, QueryNameGeneratorInterface $queryNameGenerator, string $fromAlias, string $association): string
    {
        foreach ($qb->getDQLPart('join') as $joins) {
            foreach ($joins as $join) {
                if ($join->getJoin() === sprintf('%s.%s', $fromAlias, $association) && empty($join->getCondition())) {
                    return $join->getAlias();
                }
            }
        }

        $newAlias = $queryNameGenerator->generateJoinAlias($association);
        $qb->leftJoin(sprintf('%s.%s', $fromAlias, $association), $newAlias);

        return $newAlias;
    }

    public function getDescription(string $resourceClass): array
    {
        return [
            'annee' => [
                'property' => 'annee',
                'type' => 'int',
                'required' => false,
                'description' => 'Filter by annee',
            ],
            'anneeUniversitaire' => [
                'property' => 'anneeUniversitaire',
                'type' => 'int',
                'required' => false,
                'description' => 'Filter by anneeUniversitaire',
            ],
            'justifiee' => [
                'property' => 'justifiee',
                'type' => 'bool',
                'required' => false,
                'description' => 'Filter by justifiee',
            ],
            'etudiant' => [
                'property' => 'etudiant',
                'type' => 'string',
                'required' => false,
                'description' => 'Filter by student nom or prenom',
            ],
            'groupe' => [
                'property' => 'groupe',
                'type' => 'int',
                'required' => false,
                'description' => 'Filter by groupe id',
            ],
            'event' => [
                'property' => 'event',
                'type' => 'int',
                'required' => false,
                'description' => 'Filter by event',
            ],
            'personnel' => [
                'property' => 'personnel',
                'type' => 'int',
                'required' => false,
                'description' => 'Filter by personnel',
            ],
            'scolariteSemestre' => [
                'property' => 'scolariteSemestre',
                'type' => 'int',
                'required' => false,
                'description' => 'Filter by scolariteSemestre',
            ],
        ];
    }
}
