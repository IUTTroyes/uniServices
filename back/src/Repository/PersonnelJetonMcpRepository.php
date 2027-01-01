<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Users\Personnel;
use App\Entity\Users\PersonnelJetonMcp;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<PersonnelJetonMcp> */
class PersonnelJetonMcpRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PersonnelJetonMcp::class);
    }

    public function trouverValide(#[\SensitiveParameter] string $jeton, \DateTimeImmutable $maintenant): ?PersonnelJetonMcp
    {
        return $this->createQueryBuilder('j')
            ->addSelect('p')
            ->innerJoin('j.personnel', 'p')
            ->where('j.empreinte = :empreinte AND j.expireLe > :maintenant')
            ->setParameter('empreinte', PersonnelJetonMcp::calculerEmpreinte($jeton))
            ->setParameter('maintenant', $maintenant, Types::DATETIME_IMMUTABLE)
            ->getQuery()->getOneOrNullResult();
    }

    public function compterValides(Personnel $personnel, \DateTimeImmutable $maintenant): int
    {
        return (int) $this->createQueryBuilder('j')->select('COUNT(j.id)')
            ->where('j.personnel = :personnel AND j.expireLe > :maintenant')
            ->setParameter('personnel', $personnel)
            ->setParameter('maintenant', $maintenant, Types::DATETIME_IMMUTABLE)
            ->getQuery()->getSingleScalarResult();
    }

    public function supprimerExpires(Personnel $personnel, \DateTimeImmutable $maintenant): void
    {
        $this->createQueryBuilder('j')->delete()
            ->where('j.personnel = :personnel AND j.expireLe <= :maintenant')
            ->setParameter('personnel', $personnel)
            ->setParameter('maintenant', $maintenant, Types::DATETIME_IMMUTABLE)
            ->getQuery()->execute();
    }

    public function revoquerTous(Personnel $personnel): void
    {
        $this->createQueryBuilder('j')->delete()
            ->where('j.personnel = :personnel')
            ->setParameter('personnel', $personnel)
            ->getQuery()->execute();
    }

    /** Requête directe : un appel MCP ne déclenche aucune autre écriture. */
    public function noterUtilisation(PersonnelJetonMcp $jeton, \DateTimeImmutable $maintenant): void
    {
        $this->createQueryBuilder('j')->update()
            ->set('j.utiliseLe', ':maintenant')
            ->where('j.id = :id')
            ->setParameter('maintenant', $maintenant, Types::DATETIME_IMMUTABLE)
            ->setParameter('id', $jeton->getId())
            ->getQuery()->execute();
    }
}
