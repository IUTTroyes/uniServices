<?php

namespace DocumentBundle\Recherche;

use App\Entity\Structure\StructureDepartement;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Recherche\FiltreTexte;
use App\Recherche\GroupeRecherche;
use App\Recherche\RechercheFournisseurInterface;
use App\Recherche\ResultatRecherche;
use Doctrine\ORM\EntityManagerInterface;
use DocumentBundle\Doctrine\DocumentScope;
use DocumentBundle\Entity\Document;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/** Documents partagés avec la personne : même périmètre que la collection API (DocumentScope). */
#[AsTaggedItem(priority: 70)]
final readonly class DocumentRechercheFournisseur implements RechercheFournisseurInterface
{
    public function __construct(private EntityManagerInterface $em, private DocumentScope $perimetre)
    {
    }

    public function type(): string
    {
        return 'document';
    }

    public function libelle(): string
    {
        return 'Documents';
    }

    public function module(): string
    {
        return 'documents';
    }

    public function accessible(Personnel|Etudiant $user): bool
    {
        return true;
    }

    public function rechercher(Personnel|Etudiant $user, array $termes, int $limite, ?StructureDepartement $departement = null): GroupeRecherche
    {
        $qb = $this->em->createQueryBuilder()->select('d')->from(Document::class, 'd')->leftJoin('d.category', 'c');
        FiltreTexte::appliquer($qb, $termes, ['d.titre', 'd.description', 'd.author', 'c.libelle']);
        $this->perimetre->apply($qb, true);
        if ($departement !== null) {
            // Les documents sans département valent pour tous.
            $qb->andWhere('d.departement IS NULL OR d.departement = :departement')->setParameter('departement', $departement->getId());
        }

        $total = (int) (clone $qb)->select('COUNT(DISTINCT d.id)')->getQuery()->getSingleScalarResult();
        /** @var list<Document> $documents */
        $documents = $total === 0 ? [] : $qb
            ->orderBy('d.updatedAt', 'DESC')->addOrderBy('d.id', 'DESC')
            ->setMaxResults($limite)
            ->getQuery()->getResult();

        return new GroupeRecherche($this->type(), $this->libelle(), $total, array_map(fn (Document $document) => new ResultatRecherche(
            $this->type(),
            (int) $document->getId(),
            (string) $document->getTitre(),
            $document->getCategory()?->getLibelle() ?? 'Sans catégorie',
            'pi pi-file',
            '/documents?document='.$document->getId(),
        ), $documents));
    }
}
