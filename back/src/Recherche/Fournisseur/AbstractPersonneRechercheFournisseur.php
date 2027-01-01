<?php

namespace App\Recherche\Fournisseur;

use ApiPlatform\Doctrine\Orm\Util\QueryNameGenerator;
use App\Doctrine\DepartmentCollectionAccessExtension;
use App\Entity\Structure\StructureDepartement;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Organisation\ContexteEtablissement;
use App\Organisation\OrganisationQueryExtension;
use App\Recherche\FiltreTexte;
use App\Recherche\GroupeRecherche;
use App\Recherche\RechercheFournisseurInterface;
use App\Recherche\ResultatRecherche;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Recherche d'une personne. Le périmètre est celui de la collection API de l'entité (mêmes extensions Doctrine), et
 * la fiche s'ouvre dans le trombinoscope : module Intranet requis. Les étudiants ne cherchent aucune personne.
 *
 * @template T of Personnel|Etudiant
 */
abstract class AbstractPersonneRechercheFournisseur implements RechercheFournisseurInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly OrganisationQueryExtension $organisation,
        private readonly DepartmentCollectionAccessExtension $departements,
        protected readonly ContexteEtablissement $contexte,
    ) {
    }

    public function module(): string
    {
        return 'intranet';
    }

    public function accessible(Personnel|Etudiant $user): bool
    {
        return $user instanceof Personnel;
    }

    /** @return class-string<T> */
    abstract protected function classe(): string;

    /** @return list<string> champs, en plus du nom et du prénom, comparés au début de la valeur */
    abstract protected function champsIdentifiants(): array;

    /** @param T $personne */
    abstract protected function resultat(Personnel|Etudiant $personne): ResultatRecherche;

    /** DQL vrai lorsque la personne « p » relève du département « :departement ». */
    abstract protected function dansLeDepartement(): string;

    public function rechercher(Personnel|Etudiant $user, array $termes, int $limite, ?StructureDepartement $departement = null): GroupeRecherche
    {
        $qb = $this->em->createQueryBuilder()->select('p')->from($this->classe(), 'p');
        FiltreTexte::appliquer(
            $qb,
            $termes,
            ['p.nom', 'p.prenom'],
            array_map(static fn (string $champ): string => 'p.'.$champ, $this->champsIdentifiants()),
        );

        if ($departement !== null) {
            $qb->andWhere($this->dansLeDepartement())->setParameter('departement', $departement->getId());
        }

        $noms = new QueryNameGenerator();
        $this->organisation->applyToCollection($qb, $noms, $this->classe());
        $this->departements->applyToCollection($qb, $noms, $this->classe());

        $total = (int) (clone $qb)->select('COUNT(DISTINCT p.id)')->getQuery()->getSingleScalarResult();
        $personnes = $total === 0 ? [] : $qb
            // Les noms qui commencent par la saisie passent devant.
            ->addSelect('CASE WHEN p.nom LIKE :debut0 THEN 0 ELSE 1 END AS HIDDEN rang')
            ->orderBy('rang')->addOrderBy('p.nom')->addOrderBy('p.prenom')->addOrderBy('p.id')
            ->setMaxResults($limite)
            ->getQuery()->getResult();

        return new GroupeRecherche($this->type(), $this->libelle(), $total, array_map($this->resultat(...), array_values($personnes)));
    }
}
