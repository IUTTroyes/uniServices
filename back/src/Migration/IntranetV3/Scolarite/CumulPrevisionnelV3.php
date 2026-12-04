<?php

declare(strict_types=1);

namespace App\Migration\IntranetV3\Scolarite;

/**
 * Réunit les lignes V3 d'un même enseignant pour un même enseignement.
 *
 * La V3 saisit des heures par groupe et additionne chaque ligne
 * (heures × groupes), y compris les lignes identiques. La V4 n'a qu'une ligne,
 * dont `heures` est le total de tous les groupes : ce total est conservé.
 * Le nombre de groupes retenu est celui commun aux lignes ; à défaut leur
 * somme lorsque les heures par groupe sont identiques, sinon le plus grand.
 */
final class CumulPrevisionnelV3
{
    private const COLONNES = [
        'CM' => ['nb_hcm', 'nb_gr_cm'],
        'TD' => ['nb_htd', 'nb_gr_td'],
        'TP' => ['nb_htp', 'nb_gr_tp'],
    ];

    /**
     * @param non-empty-list<array<string, mixed>> $lignes
     *
     * @return array{referent: bool, heures: array<string, float>, groupes: array<string, int>}
     */
    public static function cumuler(array $lignes): array
    {
        $heures = $groupes = [];
        foreach (self::COLONNES as $type => [$colonneHeures, $colonneGroupes]) {
            $total = 0.0;
            $valeurs = [];
            foreach ($lignes as $ligne) {
                $parGroupe = (float) ($ligne[$colonneHeures] ?? 0);
                $nombre = (int) ($ligne[$colonneGroupes] ?? 0);
                $total += $parGroupe * $nombre;
                if ($parGroupe > 0 && $nombre > 0) {
                    $valeurs[] = [$parGroupe, $nombre];
                }
            }

            // Sans aucune heure, conserver le nombre de groupes saisi.
            $nombres = [] !== $valeurs
                ? array_column($valeurs, 1)
                : array_map(static fn (array $ligne): int => (int) ($ligne[$colonneGroupes] ?? 0), $lignes);

            $heures[$type] = round($total, 8);
            $groupes[$type] = match (true) {
                1 === count(array_unique($nombres)) => $nombres[0],
                [] !== $valeurs && 1 === count(array_unique(array_column($valeurs, 0))) => array_sum($nombres),
                default => max($nombres),
            };
        }
        $heures['Projet'] = 0.0;
        $groupes['Projet'] = 0;

        $referent = [] !== array_filter($lignes, static fn (array $ligne): bool => (bool) $ligne['referent']);

        return ['referent' => $referent, 'heures' => $heures, 'groupes' => $groupes];
    }
}
