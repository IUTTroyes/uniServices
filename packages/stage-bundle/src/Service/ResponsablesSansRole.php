<?php

namespace StageBundle\Service;

use Doctrine\ORM\EntityManagerInterface;
use StageBundle\Entity\Stages\StagePeriode;
use StageBundle\Security\StageAccess;

/** Responsables (et co-responsables) de période désignés sans avoir le droit de la gérer (docs/VOTERS.md). */
class ResponsablesSansRole
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly StageAccess $access,
    ) {
    }

    /** @return list<array{periodeId: ?int, periode: string, departement: ?string, personne: string, fonction: string}> */
    public function sansRole(): array
    {
        // Périodes de l'année active, ou pas encore terminées.
        $periodes = $this->em->getRepository(StagePeriode::class)->createQueryBuilder('p')
            ->leftJoin('p.anneeUniversitaire', 'a')
            ->where('a.actif = true OR p.dateFin >= :aujourdhui')
            // Un brouillon n'est connu que de son auteur et de son responsable principal.
            ->andWhere('p.brouillon = false')
            ->setParameter('aujourdhui', new \DateTime('today'))
            ->orderBy('p.libelle', 'ASC')
            ->getQuery()->getResult();

        $anomalies = [];
        foreach ($periodes as $periode) {
            $designes = [];
            foreach ($periode->getCoResponsables() as $personne) {
                $designes[$personne->getId()] = [$personne, 'co-responsable'];
            }
            if (($principal = $periode->getResponsablePrincipal()) !== null) {
                $designes[$principal->getId()] = [$principal, 'responsable'];
            }
            foreach ($designes as [$personne, $fonction]) {
                // Même règle que pour l'accès réel à la période.
                if ($this->access->estGestionnaire($personne, $periode)) {
                    continue;
                }
                $anomalies[] = [
                    'periodeId' => $periode->getId(),
                    'periode' => (string) $periode->getLibelle(),
                    'departement' => $periode->getDepartement()?->getLibelle(),
                    'personne' => $personne->getDisplay(),
                    'fonction' => $fonction,
                ];
            }
        }

        return $anomalies;
    }
}
