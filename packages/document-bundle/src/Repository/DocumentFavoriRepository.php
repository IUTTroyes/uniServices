<?php

namespace DocumentBundle\Repository;

use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use DocumentBundle\Entity\Document;
use DocumentBundle\Entity\DocumentFavori;

/**
 * @extends ServiceEntityRepository<DocumentFavori>
 */
class DocumentFavoriRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, DocumentFavori::class);
    }

    /** Restreint une requête de documents aux favoris du compte ; le périmètre visible reste à appliquer. */
    public static function restreindre(QueryBuilder $qb, Personnel|Etudiant $compte): QueryBuilder
    {
        return $qb
            ->andWhere(sprintf(
                'EXISTS (SELECT dfav.id FROM %s dfav WHERE dfav.document = %s AND dfav.%s = :documentFavoriDe)',
                DocumentFavori::class,
                $qb->getRootAliases()[0],
                self::champ($compte),
            ))
            ->setParameter('documentFavoriDe', $compte);
    }

    public function trouver(Document $document, Personnel|Etudiant $compte): ?DocumentFavori
    {
        return $this->findOneBy(['document' => $document, self::champ($compte) => $compte]);
    }

    /** @return array<int, true> identifiants des documents favoris du compte. */
    public function idsFavoris(Personnel|Etudiant $compte): array
    {
        $ids = $this->createQueryBuilder('f')
            ->select('IDENTITY(f.document)')
            ->where('f.'.self::champ($compte).' = :compte')
            ->setParameter('compte', $compte)
            ->getQuery()->getSingleColumnResult();

        return array_fill_keys(array_map('intval', $ids), true);
    }

    private static function champ(Personnel|Etudiant $compte): string
    {
        return $compte instanceof Personnel ? 'personnel' : 'etudiant';
    }
}
