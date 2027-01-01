<?php

namespace App\Recherche;

use Doctrine\ORM\QueryBuilder;

/** Chaque mot saisi doit figurer dans l'un des champs ; les jokers SQL saisis restent du texte. */
final class FiltreTexte
{
    /**
     * @param list<string> $termes
     * @param list<string> $contient champs comparés n'importe où dans la valeur
     * @param list<string> $debut    champs comparés au début de la valeur
     */
    public static function appliquer(QueryBuilder $qb, array $termes, array $contient, array $debut = []): void
    {
        foreach ($termes as $i => $terme) {
            $echappe = addcslashes($terme, '\\%_');
            $conditions = [];
            foreach ($contient as $champ) {
                $conditions[] = $champ.' LIKE :contient'.$i;
            }
            foreach ($debut as $champ) {
                $conditions[] = $champ.' LIKE :debut'.$i;
            }
            $qb->andWhere(implode(' OR ', $conditions))->setParameter('contient'.$i, '%'.$echappe.'%');
            if ($debut !== []) {
                $qb->setParameter('debut'.$i, $echappe.'%');
            }
        }
    }
}
