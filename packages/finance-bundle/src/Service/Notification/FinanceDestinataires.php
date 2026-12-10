<?php

namespace FinanceBundle\Service\Notification;

use App\Entity\Structure\StructureDepartement;
use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Users\Personnel;
use Doctrine\ORM\EntityManagerInterface;
use FinanceBundle\Security\FinanceAccess;

/**
 * Destinataires des notifications du package : personnels qui ont EXPLICITEMENT un rôle du package dans un département
 * (rôle attribué ou hérité, package « finance » actif). Le super administrateur, qui a tous les droits partout, n'est pas
 * destinataire à ce seul titre : il ne reçoit rien qu'il n'ait demandé.
 */
class FinanceDestinataires
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly \FinanceBundle\Security\FinanceVoter $voter,
    ) {
    }

    /**
     * Personnels ayant ce rôle dans le département. Le service financier (ROLE_FINANCE_MANAGER) couvre tout
     * l'établissement : ses gestionnaires sont destinataires quel que soit le département. Sans département (demande
     * imputée à un service), c'est aussi lui qui instruit, quel que soit le rôle demandé.
     *
     * @return list<Personnel>
     */
    public function avecRole(?StructureDepartement $departement, string $role, ?\FinanceBundle\Entity\FinanceBonCommande $commande = null): array
    {
        if ($commande === null) {
            if ($departement === null) return [];
            $commande = (new \FinanceBundle\Entity\FinanceBonCommande())->setDepartement($departement);
        }
        $requested = $departement === null ? FinanceAccess::ROLE_GESTIONNAIRE : $role;
        $result = [];
        foreach ($this->parRole([$requested]) as $entry) {
            $p = $entry['personnel'];
            $allowed = $requested === FinanceAccess::ROLE_GESTIONNAIRE || $departement === null
                ? $this->voter->rolePourCommande($p, $requested, $commande)
                : $this->voter->roleDans($p, $requested, $departement);
            if ($allowed) $result[] = $p;
        }
        return $result;
    }

    /**
     * Pour le récapitulatif : chaque personnel ayant l'un des rôles quelque part, avec ses départements par rôle.
     *
     * @param list<string> $roles
     *
     * @return array<int, array{personnel: Personnel, roles: array<string, list<int>>}> indexé par id du personnel
     */
    public function parRole(array $roles): array
    {
        $resultat = [];
        // Charger les affectations ensemble pour inclure les personnels directement rattachés.
        $personnels = $this->em->getRepository(Personnel::class)->createQueryBuilder('p')
            ->leftJoin('p.departementsPersonnel', 'dp')->addSelect('dp')
            ->leftJoin('dp.departement', 'd')->addSelect('d')
            ->leftJoin('p.etablissementsPersonnel', 'pe')->addSelect('pe')
            ->getQuery()->getResult();
        foreach ($personnels as $personnel) {
            foreach ($roles as $role) {
                if (!$this->voter->roleQuelquePart($personnel, $role)) continue;
                $id = $personnel->getId();
                $resultat[$id] ??= ['personnel' => $personnel, 'roles' => []];
                $resultat[$id]['roles'][$role] = [];
                foreach ($personnel->getDepartementsPersonnel() as $assignment) {
                    $department = $assignment->getDepartement();
                    if ($department !== null && $this->voter->roleDans($personnel, $role, $department)) $resultat[$id]['roles'][$role][] = $department->getId();
                }
            }
        }
        return $resultat;
    }
}
