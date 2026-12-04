<?php

declare(strict_types=1);

namespace App\Migration\IntranetV3\Rapprochement;

/**
 * Compare, clé par clé et champ par champ, les valeurs attendues depuis la V3
 * à celles lues en V4.
 */
final class Comparateur
{
    private const TOLERANCE = 0.001;

    /**
     * @param array<string, array<string, scalar|null>> $attendus
     * @param array<string, array<string, scalar|null>> $obtenus
     * @param callable(string): string                  $motif    explique l'absence d'une clé
     */
    public static function comparer(string $domaine, array $attendus, array $obtenus, callable $motif): ResultatControle
    {
        $conformes = 0;
        $absents = $differences = [];
        foreach ($attendus as $cle => $valeurs) {
            $cle = (string) $cle;
            if (!isset($obtenus[$cle])) {
                $absents[] = ['cle' => $cle, 'motif' => $motif($cle)];
                continue;
            }
            $conforme = true;
            foreach ($valeurs as $champ => $attendu) {
                $obtenu = $obtenus[$cle][$champ] ?? null;
                if (!self::egales($attendu, $obtenu)) {
                    $conforme = false;
                    $differences[] = ['cle' => $cle, 'champ' => $champ, 'v3' => $attendu, 'v4' => $obtenu];
                }
            }
            $conformes += (int) $conforme;
        }

        return new ResultatControle($domaine, \count($attendus), $conformes, $absents, $differences);
    }

    private static function egales(mixed $attendu, mixed $obtenu): bool
    {
        if (null === $attendu || null === $obtenu) {
            return $attendu === $obtenu;
        }
        if (\is_float($attendu) || \is_float($obtenu)) {
            return abs((float) $attendu - (float) $obtenu) <= self::TOLERANCE;
        }

        return (string) $attendu === (string) $obtenu;
    }
}
