<?php

declare(strict_types=1);

namespace App\Doctrine;

use App\Entity\Scolarite\ScolEnseignement;
use App\Extension\AffectationsEnseignementInterface;
use Doctrine\ORM\Query\Expr\Andx;
use Doctrine\ORM\Query\Expr\Func;
use Doctrine\ORM\QueryBuilder;

/** Une seule chaîne d'UE par enseignement, quel que soit l'ordre des extensions et des QueryParameter. */
final class PerimetreEnseignement implements \Stringable
{
    public const PN = 'enseignementUes.ue.semestre.annee.pn';
    private const ANNEE = self::PN.'.anneeUniversitaire';

    /** @param array<string, string> $alias */
    private function __construct(private QueryBuilder $sub, private array $alias) {}

    public function __toString(): string
    {
        return $this->sub->getDQL();
    }

    /**
     * Restreint à un chemin d'associations. Avec une source d'affectations, $id est un personnel et $chemin est ANNEE :
     * l'affectation doit porter sur l'année universitaire du périmètre, la même chaîne d'UE que les autres critères.
     */
    public static function contraindre(QueryBuilder $qb, string $racine, string $chemin, mixed $id, ?AffectationsEnseignementInterface $source = null): void
    {
        // Conserver l'objet dans le IN, sans figer le DQL au premier appel ni partager d'état entre requêtes.
        $nom = $racine.'.id IN ';
        $where = $qb->getDQLPart('where');
        $parts = $where instanceof Andx ? $where->getParts() : [];
        foreach ($parts as $index => $part) {
            if (!$part instanceof Func || $part->getName() !== $nom) {
                continue;
            }
            $existant = $part->getArguments()[0] ?? null;
            if ($existant instanceof self) {
                // Un clone du QueryBuilder peut encore référencer la même expression.
                $perimetre = new self(clone $existant->sub, $existant->alias);
                $perimetre->ajouter($qb, $chemin, $id, $source);
                $parts[$index] = new Func($nom, [$perimetre]);
                $qb->where(...$parts);

                return;
            }
        }

        [$sub, $alias] = SousRequetePerimetre::chemin($qb, ScolEnseignement::class, $chemin, 'ens');
        $perimetre = new self($sub, $alias);
        $perimetre->ajouter($qb, $chemin, $id, $source);
        $qb->andWhere(new Func($nom, [$perimetre]));
    }

    private function ajouter(QueryBuilder $qb, string $chemin, mixed $id, ?AffectationsEnseignementInterface $source): void
    {
        $parent = '';
        foreach (explode('.', $chemin) as $champ) {
            $cle = ltrim($parent.'.'.$champ, '.');
            $this->alias[$cle] ??= SousRequetePerimetre::joindre($qb, $this->sub, $this->alias[$parent], $champ, 'ens')[$champ];
            $parent = $cle;
        }

        $index = count($qb->getParameters());
        do {
            $parametre = 'ens_'.$index++;
        } while ($qb->getParameter($parametre) !== null);
        if ($source !== null) {
            $qb->setParameter($parametre, $id);
            $this->sub->andWhere('EXISTS ('.$source->dqlAffectation('aff_'.$parametre, $parametre, $this->alias[''], $this->alias[self::ANNEE]).')');

            return;
        }
        $this->sub->andWhere($this->alias[$chemin].'.id = :'.$parametre);
        $qb->setParameter($parametre, $id);
    }
}
