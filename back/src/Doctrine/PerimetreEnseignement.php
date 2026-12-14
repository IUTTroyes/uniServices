<?php

declare(strict_types=1);

namespace App\Doctrine;

use App\Entity\Scolarite\ScolEnseignement;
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

    public static function contraindre(QueryBuilder $qb, string $racine, string $chemin, mixed $id): void
    {
        // Conserver l'objet dans le IN, sans figer le DQL au premier appel ni partager d'état entre requêtes.
        $nom = $racine.'.id IN ';
        $where = $qb->getDQLPart('where');
        $parts = $where instanceof Andx ? $where->getParts() : [];
        foreach ($parts as $index => $part) {
            if (!$part instanceof Func || $part->getName() !== $nom) {
                continue;
            }
            $source = $part->getArguments()[0] ?? null;
            if ($source instanceof self) {
                // Un clone du QueryBuilder peut encore référencer la même expression.
                $perimetre = new self(clone $source->sub, $source->alias);
                $perimetre->ajouter($qb, $chemin, $id);
                $parts[$index] = new Func($nom, [$perimetre]);
                $qb->where(...$parts);

                return;
            }
        }

        [$sub, $alias] = SousRequetePerimetre::chemin($qb, ScolEnseignement::class, $chemin, 'ens');
        $perimetre = new self($sub, $alias);
        $perimetre->ajouter($qb, $chemin, $id);
        $qb->andWhere(new Func($nom, [$perimetre]));
    }

    private function ajouter(QueryBuilder $qb, string $chemin, mixed $id): void
    {
        $parent = '';
        foreach (explode('.', $chemin) as $champ) {
            $cle = ltrim($parent.'.'.$champ, '.');
            $this->alias[$cle] ??= SousRequetePerimetre::joindre($qb, $this->sub, $this->alias[$parent], $champ, 'ens')[$champ];
            $parent = $cle;
        }

        if (isset($this->alias['previsionnels'], $this->alias[self::ANNEE])
            && in_array($chemin, ['previsionnels.personnel', self::ANNEE], true)) {
            $this->sub->andWhere($this->alias['previsionnels'].'.anneeUniversitaire = '.$this->alias[self::ANNEE].'.id');
        }

        $index = count($qb->getParameters());
        do {
            $parametre = 'ens_'.$index++;
        } while ($qb->getParameter($parametre) !== null);
        $this->sub->andWhere($this->alias[$chemin].'.id = :'.$parametre);
        $qb->setParameter($parametre, $id);
    }
}
