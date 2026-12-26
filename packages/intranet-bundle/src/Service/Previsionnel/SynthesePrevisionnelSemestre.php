<?php

declare(strict_types=1);

namespace IntranetBundle\Service\Previsionnel;

use App\Entity\Scolarite\ScolEnseignement;
use App\Entity\Structure\StructureSemestre;
use App\Entity\Users\Personnel;
use IntranetBundle\Entity\Previsionnel\Previsionnel;

/**
 * Comparaison du prévisionnel d'un semestre avec sa maquette, commune à l'écran et à l'assistant.
 * L'appelant choisit et autorise les lignes : une sélection partielle fausse les écarts.
 *
 * @phpstan-type Ecart array{Maquette: float, Previsionnel: float, Diff: float}
 */
final class SynthesePrevisionnelSemestre
{
    public const TYPES = ['CM', 'TD', 'TP'];
    private const ZERO = ['CM' => 0, 'TD' => 0, 'TP' => 0];

    /**
     * @param iterable<Previsionnel> $lignes
     *
     * @return array{
     *     lignes: list<Previsionnel>,
     *     enseignements: array<int, array{enseignement: ScolEnseignement, personnels: list<Personnel>, groupes: array<string, int|float>, heures: array<string, Ecart>}>,
     *     totaux: array<string, Ecart>,
     *     verification: array<string, array{NbHrAttendu: float, NbHrSaisi: float, Diff: float}>,
     *     service: array<string, int|float>,
     *     nbGroupes: array{CM: int, TD: int, TP: int}
     * }
     */
    public function calculer(?StructureSemestre $semestre, iterable $lignes, ?int $enseignementId = null): array
    {
        $nbGroupes = [
            'CM' => $semestre?->getNbGroupesCm() ?? 0,
            'TD' => $semestre?->getNbGroupesTd() ?? 0,
            'TP' => $semestre?->getNbGroupesTp() ?? 0,
        ];

        $cumuls = [];
        foreach ($semestre?->getUes() ?? [] as $ue) {
            foreach ($ue->getEnseignementUes() as $lien) {
                $enseignement = $lien->getEnseignement();
                if ($enseignement && ($enseignementId === null || $enseignementId === $enseignement->getId())) {
                    $cumuls[$enseignement->getId()] = $this->initialiser($enseignement);
                }
            }
        }

        $retenues = [];
        foreach ($lignes as $ligne) {
            $enseignement = $ligne->getEnseignement();
            $personnel = $ligne->getPersonnel();
            if (!$enseignement || !$personnel) {
                continue;
            }

            $id = $enseignement->getId();
            $cumuls[$id] ??= $this->initialiser($enseignement);
            $retenues[] = $ligne;
            $cumuls[$id]['personnels'][$personnel->getId()] = $personnel;
            foreach (self::TYPES as $type) {
                $heures = $ligne->getHeures()[$type] ?? 0;
                $groupes = $ligne->getGroupes()[$type] ?? 0;
                $cumuls[$id]['heures'][$type] += $heures;
                $cumuls[$id]['groupes'][$type] += $groupes;
                $diviseur = $nbGroupes[$type] ?: $groupes;
                $cumuls[$id]['parEtudiant'][$type] += $diviseur > 0 ? $heures / $diviseur : 0;
            }
        }

        $maquette = $service = $attendu = $saisi = self::ZERO;
        $enseignements = [];
        foreach ($cumuls as $id => $cumul) {
            $heures = [];
            foreach (self::TYPES as $type) {
                $heuresMaquette = VolumeMaquetteResolver::resolve($cumul['enseignement']->getHeures()[$type] ?? []);
                $heuresService = $heuresMaquette * max(1, $nbGroupes[$type]);
                $heures[$type] = $this->ecart($heuresService, $cumul['heures'][$type]);
                $maquette[$type] += $heuresService;
                $service[$type] += $cumul['heures'][$type];
                $attendu[$type] += $heuresMaquette;
                $saisi[$type] += $cumul['parEtudiant'][$type];
            }
            $heures['Total'] = $this->ecart(array_sum(array_column($heures, 'Maquette')), array_sum($cumul['heures']));
            $enseignements[$id] = [
                'enseignement' => $cumul['enseignement'],
                'personnels' => array_values($cumul['personnels']),
                'groupes' => $cumul['groupes'],
                'heures' => $heures,
            ];
        }

        $totaux = $verification = [];
        foreach (self::TYPES as $type) {
            $totaux[$type] = $this->ecart($maquette[$type], $service[$type]);
            $verification[$type] = [
                'NbHrAttendu' => round($attendu[$type], 1),
                'NbHrSaisi' => round($saisi[$type], 1),
                'Diff' => round($saisi[$type] - $attendu[$type], 1),
            ];
        }
        $totaux['Total'] = $this->ecart(array_sum($maquette), array_sum($service));
        $service['Total'] = array_sum($service);

        return [
            'lignes' => $retenues,
            'enseignements' => $enseignements,
            'totaux' => $totaux,
            'verification' => $verification,
            'service' => $service,
            'nbGroupes' => $nbGroupes,
        ];
    }

    private function initialiser(ScolEnseignement $enseignement): array
    {
        return [
            'enseignement' => $enseignement,
            'personnels' => [],
            'heures' => self::ZERO,
            'groupes' => self::ZERO,
            'parEtudiant' => self::ZERO,
        ];
    }

    /** @return Ecart */
    private function ecart(float $attendu, float $saisi): array
    {
        return ['Maquette' => round($attendu, 1), 'Previsionnel' => round($saisi, 1), 'Diff' => round($saisi - $attendu, 1)];
    }
}
