<?php

namespace StageBundle\Service;

/**
 * Seul calcul des durées de stage : période, dossier étudiant et écrans (GET /api/stage/duree) s'en servent.
 * Un jour de présence est un jour du lundi au vendredi, hors interruptions (jours fériés non déduits).
 */
final class StageDuree
{
    public const HEURES_JOUR = 7;
    public const JOURS_SEMAINE = 5;
    /** 2 mois (308 heures) : au-delà, la gratification est obligatoire. */
    public const JOURS_GRATIFICATION = 44;
    /** 6 mois (924 heures) par année d'enseignement. */
    public const JOURS_MAX = 132;

    /**
     * @param iterable<mixed> $interruptions lignes exposant getDateDebut() et getDateFin(), ou tableaux [début, fin]
     */
    public static function joursOuvres(?\DateTimeInterface $debut, ?\DateTimeInterface $fin, iterable $interruptions = []): int
    {
        if ($debut === null || $fin === null) {
            return 0;
        }
        $plages = [];
        foreach ($interruptions as $ligne) {
            [$du, $au] = \is_array($ligne) ? $ligne : [$ligne->getDateDebut(), $ligne->getDateFin()];
            if ($du !== null && $au !== null) {
                $plages[] = [$du->format('Y-m-d'), $au->format('Y-m-d')];
            }
        }

        $jours = 0;
        $dernier = $fin->format('Y-m-d');
        for ($jour = \DateTimeImmutable::createFromInterface($debut); ($iso = $jour->format('Y-m-d')) <= $dernier; $jour = $jour->modify('+1 day')) {
            if ((int) $jour->format('N') > self::JOURS_SEMAINE) {
                continue;
            }
            foreach ($plages as [$du, $au]) {
                if ($iso >= $du && $iso <= $au) {
                    continue 2;
                }
            }
            ++$jours;
        }

        return $jours;
    }

    /** Message si la plage ne contient pas les semaines demandées ; sinon null. */
    public static function alerteMinimum(int $jours, int $semaines): ?string
    {
        $requis = $semaines * self::JOURS_SEMAINE;

        return $jours >= $requis ? null : sprintf('Durée minimale impossible : %d jours ouvrés disponibles, interruptions déduites, pour %d demandés (%d semaines).', $jours, $requis, $semaines);
    }

    /** Message si la durée dépasse 6 mois ; sinon null. */
    public static function alerteMaximum(int $jours): ?string
    {
        return $jours <= self::JOURS_MAX ? null : sprintf(
            'Un stage ne peut pas dépasser 6 mois (%d jours, soit %d heures de présence) par année d\'enseignement : %d jours prévus.',
            self::JOURS_MAX, self::JOURS_MAX * self::HEURES_JOUR, $jours
        );
    }
}
