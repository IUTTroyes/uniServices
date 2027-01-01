<?php

namespace MessageBundle\Repository;

use App\Entity\Users\Personnel;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use MessageBundle\Entity\Message;

/**
 * @extends ServiceEntityRepository<Message>
 */
class MessageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Message::class);
    }

    /**
     * Sans jointure sur les destinataires : la limite porte bien sur des messages, pas sur des lignes jointes.
     *
     * @return Message[]
     */
    public function findSentByPersonnel(Personnel $personnel, int $limit = 50, int $offset = 0): array
    {
        return $this->createQueryBuilder('m')
            ->where('m.expediteur = :expediteur')
            ->setParameter('expediteur', $personnel)
            ->orderBy('m.createdAt', 'DESC')
            ->addOrderBy('m.id', 'DESC')
            ->setFirstResult($offset)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * @return Message[]
     */
    public function findMessagesOlderThan(\DateTimeInterface $date, int $limit = 200): array
    {
        return $this->createQueryBuilder('m')
            ->leftJoin('m.destinataires', 'd')
            ->leftJoin('m.piecesJointes', 'pj')
            ->addSelect('d')
            ->addSelect('pj')
            ->where('m.createdAt < :date')
            ->setParameter('date', $date)
            ->orderBy('m.createdAt', 'ASC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    public function countMessagesOlderThan(\DateTimeInterface $date): int
    {
        return (int) $this->createQueryBuilder('m')
            ->select('COUNT(m.id)')
            ->where('m.createdAt < :date')
            ->setParameter('date', $date)
            ->getQuery()
            ->getSingleScalarResult();
    }
}

