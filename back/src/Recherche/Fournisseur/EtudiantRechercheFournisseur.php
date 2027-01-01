<?php

namespace App\Recherche\Fournisseur;

use App\Entity\Etudiant\EtudiantScolarite;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;
use App\Recherche\ResultatRecherche;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;

/** @extends AbstractPersonneRechercheFournisseur<Etudiant> */
#[AsTaggedItem(priority: 100)]
final class EtudiantRechercheFournisseur extends AbstractPersonneRechercheFournisseur
{
    public function type(): string
    {
        return 'etudiant';
    }

    public function libelle(): string
    {
        return 'Étudiants';
    }

    protected function classe(): string
    {
        return Etudiant::class;
    }

    protected function champsIdentifiants(): array
    {
        // Ni INE ni coordonnées personnelles : champs réservés (CAN_VIEW_ETUDIANT_SENSIBLE).
        return ['mailUniv', 'num_etudiant'];
    }

    protected function dansLeDepartement(): string
    {
        return 'EXISTS (SELECT 1 FROM '.EtudiantScolarite::class.' rs WHERE rs.etudiant = p AND rs.actif = true AND rs.departement IN (:departements))';
    }

    protected function resultat(Personnel|Etudiant $personne): ResultatRecherche
    {
        \assert($personne instanceof Etudiant);
        // Seuls les départements de l'établissement courant sont nommés.
        $etablissement = $this->contexte->courant();
        $departements = [];
        $derniere = null;
        foreach ($personne->getScolarites() as $scolarite) {
            if ($scolarite->getDepartement()?->getEtablissement() !== $etablissement) {
                continue;
            }
            if ($scolarite->isActif()) {
                $departements[] = $scolarite->getDepartement();
            }
            if ($derniere === null || $scolarite->getAnneeUniversitaire()?->getAnnee() > $derniere->getAnneeUniversitaire()?->getAnnee()) {
                $derniere = $scolarite;
            }
        }

        // Sans scolarité active, c'est un ancien étudiant : son dernier département et son année restent utiles.
        $ancien = $departements === [] && $derniere !== null;
        if ($ancien) {
            $departements[] = $derniere->getDepartement();
        }

        return new ResultatRecherche(
            $this->type(),
            (int) $personne->getId(),
            trim($personne->getPrenom().' '.$personne->getNom()),
            implode(' · ', array_filter([
                $ancien ? 'Ancien étudiant' : 'Étudiant',
                $personne->getNumEtudiant(),
                $ancien ? $derniere->getAnneeUniversitaire()?->getLibelle() : null,
            ])),
            'pi pi-graduation-cap',
            '/intranet/trombinoscope?fiche=etudiant-'.$personne->getId(),
            $departements,
        );
    }
}
