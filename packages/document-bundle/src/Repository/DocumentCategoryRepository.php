<?php

namespace DocumentBundle\Repository;

use DocumentBundle\Entity\DocumentCategory;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<DocumentCategory>
 */
class DocumentCategoryRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DocumentCategory::class);
    }

    /**
     * @return DocumentCategory[]
     */
    public function findRootCategories(): array
    {
        return $this->createQueryBuilder('c')
            ->where('c.parent IS NULL')
            ->orderBy('c.libelle', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<int> la catégorie et toutes ses sous-catégories. */
    public function idsAvecDescendants(int $id): array
    {
        $enfants = [];
        foreach ($this->createQueryBuilder('c')->select('c.id AS id, IDENTITY(c.parent) AS parent')->getQuery()->getArrayResult() as $ligne) {
            $enfants[(int) $ligne['parent']][] = (int) $ligne['id'];
        }
        $ids = [$id];
        for ($i = 0; $i < \count($ids); ++$i) {
            foreach ($enfants[$ids[$i]] ?? [] as $enfant) {
                if (!\in_array($enfant, $ids, true)) {
                    $ids[] = $enfant;
                }
            }
        }

        return $ids;
    }
}
