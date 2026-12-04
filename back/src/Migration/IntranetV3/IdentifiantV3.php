<?php

declare(strict_types=1);

namespace App\Migration\IntranetV3;

use Symfony\Component\Uid\Uuid;

/**
 * UUID V4 des données reprises, calculé depuis la table et l'id V3.
 *
 * Les UUID V3 ne sont pas repris : des exports les ont altérés et plusieurs
 * lignes se retrouvent avec la même valeur. L'id V3, lui, est unique. Le calcul
 * est stable : relancer l'import retrouve les lignes déjà créées.
 */
final class IdentifiantV3
{
    /** Espace de noms de la reprise. Le changer dupliquerait les données au prochain import. */
    private const ESPACE = '6f1c9a52-3b7e-4d0a-9c41-8e2f5a7b1d93';

    public static function uuid(string $table, int $id): Uuid
    {
        return Uuid::v5(Uuid::fromString(self::ESPACE), $table.':'.$id);
    }
}
