<?php

namespace FinanceBundle\Service;

use FinanceBundle\Doctrine\FinanceTableauCriteres as Criteres;
use FinanceBundle\Enum\StatutCommandeEnum as Statut;

/**
 * Agrégats de la page d'analyse, calculés sur des lignes déjà restreintes à ce que la personne a le droit de voir.
 * Montant d'une demande : TTC, à défaut HT. « Engagé » et « en instruction » suivent les regroupements du tableau de
 * bord ; les brouillons sont ignorés et les demandes rejetées n'entrent que dans le taux de rejet.
 */
final class FinanceAnalyse
{
    /**
     * @param list<array<string, mixed>> $lignes
     *
     * @return array<string, mixed>
     */
    public function calculer(array $lignes, ?int $annee): array
    {
        $engages = Criteres::valeurs(Criteres::STATUTS_ENGAGES);
        $instruction = Criteres::valeurs(Criteres::STATUTS_INSTRUCTION);
        $payes = Criteres::valeurs(Criteres::STATUTS_TERMINES);

        $structures = $fournisseurs = $types = $mois = $statuts = [];
        $delaisEngagement = $delaisPaiement = [];
        $deposees = $rejetees = $retenues = 0;
        $montantEngage = $montantInstruction = $montantPaye = $montantMarche = 0.0;

        foreach ($lignes as $ligne) {
            $statut = self::valeur($ligne['statut']);
            if ($statut === Statut::BROUILLON->value) {
                continue;
            }
            ++$deposees;
            $montant = (float) ($ligne['montantTtc'] ?? $ligne['montantHt'] ?? 0);
            $statuts[$statut] ??= ['statut' => $statut, 'nombre' => 0, 'montant' => 0.0];
            ++$statuts[$statut]['nombre'];
            $statuts[$statut]['montant'] += $montant;
            if ($statut === Statut::REJETE->value) {
                ++$rejetees;
                continue;
            }
            $serie = \in_array($statut, $engages, true) ? 'engage' : (\in_array($statut, $instruction, true) ? 'instruction' : null);
            if ($serie === null) {
                continue;
            }
            ++$retenues;
            if ($serie === 'engage') {
                $montantEngage += $montant;
                if ($ligne['commandeSurMarche']) $montantMarche += $montant;
            } else {
                $montantInstruction += $montant;
            }
            if (\in_array($statut, $payes, true)) $montantPaye += $montant;

            if ($ligne['serviceId'] !== null) {
                self::ajouter($structures, 's'.$ligne['serviceId'], ['libelle' => $ligne['serviceLibelle'], 'type' => 'Service'], $serie, $montant);
            } elseif ($ligne['departementId'] !== null) {
                self::ajouter($structures, 'd'.$ligne['departementId'], ['libelle' => $ligne['departementLibelle'], 'type' => 'Département'], $serie, $montant);
            } else {
                self::ajouter($structures, 'aucune', ['libelle' => 'Non imputée', 'type' => null], $serie, $montant);
            }
            $ligne['fournisseurId'] !== null
                ? self::ajouter($fournisseurs, 'f'.$ligne['fournisseurId'], ['libelle' => $ligne['fournisseurNom'], 'numero' => $ligne['fournisseurNumero']], $serie, $montant)
                : self::ajouter($fournisseurs, 'aucun', ['libelle' => 'Non référencé', 'numero' => null], $serie, $montant);
            $type = self::valeur($ligne['prestation']);
            self::ajouter($types, $type, ['libelle' => $type], $serie, $montant);

            if ($ligne['dateDemande'] instanceof \DateTimeInterface) {
                $cle = $ligne['dateDemande']->format('Y-m');
                self::ajouter($mois, $cle, ['mois' => $cle], $serie, $montant);
                if ($ligne['dateVisaEngagement'] instanceof \DateTimeInterface) {
                    $delaisEngagement[] = self::jours($ligne['dateDemande'], $ligne['dateVisaEngagement']);
                }
            }
            if ($ligne['dateArriveeFacture'] instanceof \DateTimeInterface && $ligne['datePaiement'] instanceof \DateTimeInterface) {
                $delaisPaiement[] = self::jours($ligne['dateArriveeFacture'], $ligne['datePaiement']);
            }
        }

        $fournisseurs = self::classer($fournisseurs);
        $total = $montantEngage + $montantInstruction;
        $references = array_values(array_filter($fournisseurs, static fn (array $f): bool => $f['libelle'] !== 'Non référencé'));
        $cinqPremiers = array_sum(array_map(static fn (array $f): float => $f['engage'] + $f['instruction'], \array_slice($references, 0, 5)));

        return [
            'synthese' => [
                'demandes' => $deposees,
                'montantEngage' => round($montantEngage, 2),
                'montantInstruction' => round($montantInstruction, 2),
                'montantPaye' => round($montantPaye, 2),
                'montantMoyen' => $retenues ? round($total / $retenues, 2) : null,
                'tauxRejet' => $deposees ? round(100 * $rejetees / $deposees, 1) : null,
                'partMarche' => $montantEngage > 0 ? round(100 * $montantMarche / $montantEngage, 1) : null,
                'partCinqFournisseurs' => $total > 0 ? round(100 * $cinqPremiers / $total, 1) : null,
                'delaiEngagement' => self::moyenne($delaisEngagement),
                'delaiPaiement' => self::moyenne($delaisPaiement),
            ],
            'mensuel' => self::mensuel($mois, $annee),
            'structures' => self::classer($structures),
            'fournisseurs' => $fournisseurs,
            'types' => self::classer($types),
            'statuts' => array_map(
                static fn (array $s): array => [...$s, 'montant' => round($s['montant'], 2)],
                // Ordre du circuit.
                array_values(array_filter(array_map(static fn (Statut $s): ?array => $statuts[$s->value] ?? null, Statut::cases()))),
            ),
        ];
    }

    /**
     * @param array<string, array<string, mixed>> $groupes
     * @param array<string, mixed>                $identite
     */
    private static function ajouter(array &$groupes, string $cle, array $identite, string $serie, float $montant): void
    {
        $groupes[$cle] ??= [...$identite, 'nombre' => 0, 'engage' => 0.0, 'instruction' => 0.0];
        ++$groupes[$cle]['nombre'];
        $groupes[$cle][$serie] += $montant;
    }

    /**
     * Du plus gros montant au plus petit.
     *
     * @param array<string, array<string, mixed>> $groupes
     *
     * @return list<array<string, mixed>>
     */
    private static function classer(array $groupes): array
    {
        $liste = array_map(static fn (array $g): array => [...$g, 'engage' => round($g['engage'], 2), 'instruction' => round($g['instruction'], 2)], array_values($groupes));
        usort($liste, static fn (array $a, array $b): int => ($b['engage'] + $b['instruction']) <=> ($a['engage'] + $a['instruction']));

        return $liste;
    }

    /**
     * Mois continus : l'année demandée en entier, sinon du premier au dernier mois connu.
     *
     * @param array<string, array<string, mixed>> $mois
     *
     * @return list<array<string, mixed>>
     */
    private static function mensuel(array $mois, ?int $annee): array
    {
        if ($mois === []) {
            return [];
        }
        ksort($mois);
        $courant = new \DateTimeImmutable(($annee !== null ? $annee.'-01' : array_key_first($mois)).'-01');
        $fin = $annee !== null ? $annee.'-12' : array_key_last($mois);
        $serie = [];
        while ($courant->format('Y-m') <= $fin) {
            $cle = $courant->format('Y-m');
            $groupe = $mois[$cle] ?? ['mois' => $cle, 'nombre' => 0, 'engage' => 0.0, 'instruction' => 0.0];
            $serie[] = [...$groupe, 'engage' => round($groupe['engage'], 2), 'instruction' => round($groupe['instruction'], 2)];
            $courant = $courant->modify('+1 month');
        }

        return $serie;
    }

    private static function valeur(mixed $v): string
    {
        return $v instanceof \BackedEnum ? (string) $v->value : (string) $v;
    }

    private static function jours(\DateTimeInterface $debut, \DateTimeInterface $fin): int
    {
        return max(0, (int) $debut->diff($fin)->format('%r%a'));
    }

    /** @param list<int> $valeurs */
    private static function moyenne(array $valeurs): ?float
    {
        return $valeurs === [] ? null : round(array_sum($valeurs) / \count($valeurs), 1);
    }
}
