<?php

namespace App\Repository;

use App\Entity\Users\Personnel;
use App\Repository\Traits\FindAllByIdArrayTrait;
use IntranetBundle\Entity\Previsionnel\Previsionnel;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Personnel>
 */
class PersonnelRepository extends ServiceEntityRepository
{
    use FindAllByIdArrayTrait;
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Personnel::class);
    }

    /**
     * Activité d'enseignement : au moins un prévisionnel du personnel sur l'année universitaire active.
     * L'année active est la référence commune (et non l'année sélectionnée par le client) pour que le rôle calculé
     * ne dépende pas du contexte de navigation.
     */
    public function aActiviteEnseignement(Personnel $personnel): bool
    {
        if ($personnel->getId() === null) {
            return false;
        }

        return $this->getEntityManager()->createQueryBuilder()
            ->select('1')
            ->from(Previsionnel::class, 'pr')
            ->join('pr.anneeUniversitaire', 'au')
            ->where('pr.personnel = :personnel')
            ->andWhere('au.actif = true')
            ->setParameter('personnel', $personnel->getId())
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult() !== null;
    }
}
