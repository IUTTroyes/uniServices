<?php

declare(strict_types=1);

namespace App\Service\OReOF;

/**
 * Normalise la maquette ORéOF v2 (arbre `elements` : semestre > UE > EC) en une structure plate
 * indépendante de l'API : pas d'accès base, pas de HTTP, donc testable seule.
 *
 * Sortie :
 *   ['ects' => float, 'semestres' => [
 *       ['ordre' => int, 'ects' => float, 'ues' => [
 *           ['ordre' => int, 'libelle' => string, 'libelleOrdre' => string, 'competence' => string, 'ects' => float,
 *            'ecs' => [['sigle','libelle','nature','coefficient','description','objectifs','mccc','volumes'=>['CM','TD','TP'],'acs'=>[codes]]]]
 *       ]]
 *   ], 'avertissements' => [string]]
 */
final class OreofMaquetteParser
{
    /** @param array<string, mixed> $maquette */
    public static function parse(array $maquette): array
    {
        $avertissements = [];
        $semestres = [];

        foreach ($maquette['elements'] ?? [] as $s) {
            if (($s['typeNiveau'] ?? null) !== 'semestre') {
                $avertissements[] = sprintf('Niveau ignoré (attendu « semestre ») : %s', $s['libelleNiveau'] ?? '?');
                continue;
            }

            $ues = [];
            foreach ($s['elements'] ?? [] as $u) {
                if (($u['typeNiveau'] ?? null) !== 'ue') {
                    $avertissements[] = sprintf('Élément ignoré dans le semestre %s (attendu « ue ») : %s', $s['ordre'] ?? '?', $u['libelleNiveau'] ?? '?');
                    continue;
                }

                $ecs = [];
                foreach ($u['elements'] ?? [] as $e) {
                    if (empty($e)) {
                        continue; // entrée vide publiée par ORéOF : rien à signaler
                    }
                    if (($e['typeNiveau'] ?? null) !== 'ec' || empty($e['sigle'])) {
                        $avertissements[] = sprintf('Élément ignoré dans %s : %s', $u['libelleOrdre'] ?? '?', $e['libelleNiveau'] ?? '?');
                        continue;
                    }
                    $ecs[] = [
                        'sigle' => trim((string) $e['sigle']),
                        'libelle' => trim((string) ($e['libelle'] ?? $e['sigle'])),
                        'nature' => (string) ($e['nature_ec'] ?? ''),
                        // ORéOF exprime le coefficient de l'EC dans l'UE via le champ « ects ».
                        'coefficient' => (float) ($e['ects'] ?? 0),
                        'description' => $e['description'] ?? null,
                        'objectifs' => $e['objectifs'] ?? null,
                        // MCCC : transmises telles quelles (structure propre au type de diplôme), null si ORéOF n'en publie pas.
                        'mccc' => is_array($e['mccc'] ?? null) && $e['mccc'] !== [] ? $e['mccc'] : null,
                        'volumes' => [
                            'CM' => (float) ($e['volumes']['CM']['presentiel'] ?? 0),
                            'TD' => (float) ($e['volumes']['TD']['presentiel'] ?? 0),
                            'TP' => (float) ($e['volumes']['TP']['presentiel'] ?? 0),
                        ],
                        'acs' => array_values(array_filter(array_map(
                            static fn ($c) => is_array($c) ? ($c['code'] ?? null) : null,
                            $e['competences'] ?? [],
                        ))),
                    ];
                }

                $ues[] = [
                    'ordre' => (int) ($u['ordre'] ?? 0),
                    'libelle' => (string) ($u['libelle'] ?? ''),
                    'libelleOrdre' => (string) ($u['libelleOrdre'] ?? $u['libelle'] ?? ''),
                    // Pour un BUT, le libellé court de l'UE est le nom court de la compétence.
                    'competence' => (string) ($u['libelle'] ?? ''),
                    'ects' => (float) ($u['ects'] ?? 0),
                    'ecs' => $ecs,
                ];
            }

            $semestres[] = [
                'ordre' => (int) ($s['ordre'] ?? 0),
                'ects' => (float) ($s['ects'] ?? 0),
                'ues' => $ues,
            ];
        }

        usort($semestres, static fn (array $a, array $b) => $a['ordre'] <=> $b['ordre']);

        return [
            'ects' => (float) ($maquette['ects'] ?? 0),
            'semestres' => $semestres,
            'avertissements' => $avertissements,
        ];
    }
}
