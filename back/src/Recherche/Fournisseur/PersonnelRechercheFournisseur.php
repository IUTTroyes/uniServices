<?php

namespace App\Recherche\Fournisseur;

use App\Entity\Structure\StructureDepartementPersonnel;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Recherche\ResultatRecherche;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/** @extends AbstractPersonneRechercheFournisseur<Personnel> */
#[AsTaggedItem(priority: 90)]
final class PersonnelRechercheFournisseur extends AbstractPersonneRechercheFournisseur
{
    public function type(): string
    {
        return 'personnel';
    }

    public function libelle(): string
    {
        return 'Personnels';
    }

    protected function classe(): string
    {
        return Personnel::class;
    }

    protected function champsIdentifiants(): array
    {
        return ['mailUniv'];
    }

    protected function dansLeDepartement(): string
    {
        return 'EXISTS (SELECT 1 FROM '.StructureDepartementPersonnel::class.' rp WHERE rp.personnel = p AND rp.departement IN (:departements))';
    }

    /** @return iterable<\App\Entity\Structure\StructureDepartement|null> ceux de l'établissement courant */
    private function departements(Personnel $personne): iterable
    {
        $etablissement = $this->contexte->courant();
        foreach ($personne->getDepartementsPersonnel() as $affectation) {
            if ($affectation->getDepartement()?->getEtablissement() === $etablissement) {
                yield $affectation->getDepartement();
            }
        }
    }

    protected function resultat(Personnel|Etudiant $personne): ResultatRecherche
    {
        \assert($personne instanceof Personnel);

        return new ResultatRecherche(
            $this->type(),
            (int) $personne->getId(),
            trim($personne->getPrenom().' '.$personne->getNom()),
            implode(' · ', array_filter([$personne->getDisplayStatut(), $personne->getMailUniv()])),
            'pi pi-user',
            '/intranet/trombinoscope?fiche=personnel-'.$personne->getId(),
            $this->departements($personne),
        );
    }
}
