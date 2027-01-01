<?php

namespace App\Recherche\Fournisseur;

use App\Entity\LienUtile;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Recherche\FiltreTexte;
use App\Recherche\GroupeRecherche;
use App\Recherche\RechercheFournisseurInterface;
use App\Recherche\ResultatRecherche;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/** Liens utiles de l'installation, lisibles par toute personne connectée comme leur collection API. */
#[AsTaggedItem(priority: 60)]
final readonly class LienUtileRechercheFournisseur implements RechercheFournisseurInterface
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    public function type(): string
    {
        return 'lien';
    }

    public function libelle(): string
    {
        return 'Liens utiles';
    }

    public function module(): string
    {
        return 'core';
    }

    public function accessible(Personnel|Etudiant $user): bool
    {
        return true;
    }

    public function rechercher(Personnel|Etudiant $user, array $termes, int $limite, ?StructureDepartement $departement = null): GroupeRecherche
    {
        // Adresses web seulement : le navigateur les ouvre telles quelles.
        $qb = $this->em->createQueryBuilder()->select('l')->from(LienUtile::class, 'l')
            ->andWhere('l.url LIKE :http OR l.url LIKE :https')
            ->setParameter('http', 'http://%')->setParameter('https', 'https://%');
        FiltreTexte::appliquer($qb, $termes, ['l.libelle', 'l.url']);

        $total = (int) (clone $qb)->select('COUNT(l.id)')->getQuery()->getSingleScalarResult();
        /** @var list<LienUtile> $liens */
        $liens = $total === 0 ? [] : $qb->orderBy('l.libelle')->addOrderBy('l.id')->setMaxResults($limite)->getQuery()->getResult();

        return new GroupeRecherche($this->type(), $this->libelle(), $total, array_map(fn (LienUtile $lien) => new ResultatRecherche(
            $this->type(),
            (int) $lien->getId(),
            (string) $lien->getLibelle(),
            'Nouvel onglet · '.(parse_url((string) $lien->getUrl(), \PHP_URL_HOST) ?: 'site externe'),
            'pi pi-external-link',
            (string) $lien->getUrl(),
        ), $liens));
    }
}
