<?php

declare(strict_types=1);

namespace App\Doctrine;

use Doctrine\ORM\QueryBuilder;

/**
 * Restreint une requête par un chemin d'associations sans joindre ce chemin à la requête principale.
 *
 * Joindre des collections (ex. enseignementUes) dans la requête principale multiplie ses lignes et impose
 * un DISTINCT sur toutes les colonnes, y compris TEXT/JSON. La sous-requête `root.id IN (...)` évite les deux.
 */
final class SousRequetePerimetre
{
    private static int $compteur = 0;

    /**
     * Construit la sous-requête `SELECT x.id FROM $class x JOIN x.a ... ` sur le chemin donné.
     *
     * @return array{0: QueryBuilder, 1: array<string, string>} la sous-requête et les alias indexés par chemin ('' = racine, 'a', 'a.b', ...)
     */
    public static function chemin(QueryBuilder $qb, string $class, string $path, string $prefixe = 'perimetre', bool $left = false): array
    {
        $em = $qb->getEntityManager();
        $id = $em->getClassMetadata($class)->getSingleIdentifierFieldName();
        $racine = self::alias($qb, $prefixe);
        $sub = $em->createQueryBuilder()->select($racine.'.'.$id)->from($class, $racine);
        $alias = ['' => $racine];

        return [$sub, $alias + self::joindre($qb, $sub, $racine, $path, $prefixe, $left)];
    }

    /**
     * Ajoute à la sous-requête des jointures depuis $depuis.
     *
     * @return array<string, string> les alias indexés par chemin relatif à $depuis
     */
    public static function joindre(QueryBuilder $qb, QueryBuilder $sub, string $depuis, string $path, string $prefixe = 'perimetre', bool $left = false): array
    {
        $alias = [];
        $courant = $depuis;
        $parcouru = '';
        foreach (explode('.', $path) as $champ) {
            $suivant = self::alias($qb, $prefixe);
            if ($left) {
                $sub->leftJoin($courant.'.'.$champ, $suivant);
            } else {
                $sub->innerJoin($courant.'.'.$champ, $suivant);
            }
            $parcouru = ltrim($parcouru.'.'.$champ, '.');
            $alias[$parcouru] = $suivant;
            $courant = $suivant;
        }

        return $alias;
    }

    /** Condition DQL à ajouter à la requête principale ; les paramètres de la sous-requête doivent être posés sur $qb. */
    public static function condition(QueryBuilder $qb, string $class, string $rootAlias, QueryBuilder $sub): string
    {
        $id = $qb->getEntityManager()->getClassMetadata($class)->getSingleIdentifierFieldName();

        return sprintf('%s.%s IN (%s)', $rootAlias, $id, $sub->getDQL());
    }

    /** Les alias d'une sous-requête DQL partagent l'espace de noms de la requête principale. */
    private static function alias(QueryBuilder $qb, string $prefixe): string
    {
        do {
            $alias = $prefixe.'_sq'.++self::$compteur;
        } while (in_array($alias, $qb->getAllAliases(), true));

        return $alias;
    }
}
