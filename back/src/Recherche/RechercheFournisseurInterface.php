<?php

namespace App\Recherche;

use App\Entity\Structure\StructureDepartement;
use App\Entity\Users\Etudiant;
use App\Entity\Users\Personnel;

/**
 * Catégorie de la recherche globale. Un service du cœur ou d'un package qui l'implémente est enregistré seul
 * (App\Kernel). La priorité du service (#[AsTaggedItem]) fixe l'ordre d'affichage.
 *
 * Chaque fournisseur applique son périmètre dans la requête, avant la limite et le comptage : la recherche ne montre
 * rien que la personne ne puisse déjà consulter.
 */
interface RechercheFournisseurInterface
{
    public function type(): string;

    public function libelle(): string;

    /**
     * Module (package) dont relèvent ces résultats ; « core » pour le cœur. S'il n'est pas actif pour la personne et
     * son établissement, le fournisseur n'est pas interrogé.
     */
    public function module(): string;

    /** Profil et droits de la personne : un fournisseur refusé n'exécute aucune requête. */
    public function accessible(Personnel|Etudiant $user): bool;

    /**
     * @param non-empty-list<string> $termes chacun doit correspondre
     * @param StructureDepartement|null $departement département auquel limiter les résultats qui en ont un ; null : tous.
     *                                          Il restreint le périmètre, sans jamais l’étendre.
     */
    public function rechercher(Personnel|Etudiant $user, array $termes, int $limite, ?StructureDepartement $departement = null): GroupeRecherche;
}
