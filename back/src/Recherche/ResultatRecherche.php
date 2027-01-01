<?php

namespace App\Recherche;

use App\Entity\Structure\StructureDepartement;

/** Résultat de la recherche globale, de même forme pour toutes les catégories. */
final readonly class ResultatRecherche
{
    /** @var list<array{libelle: ?string, couleur: ?string}> pastilles affichées quand la recherche dépasse un département */
    public array $departements;

    /** @param iterable<StructureDepartement|null> $departements */
    public function __construct(
        public string $type,
        public int|string $id,
        public string $titre,
        public string $sousTitre,
        public string $icone,
        /** Chemin du routeur Vue, sans le préfixe « /app ». */
        public string $lien,
        iterable $departements = [],
    ) {
        $pastilles = [];
        foreach ($departements as $departement) {
            if ($departement !== null) {
                $pastilles[(int) $departement->getId()] = ['libelle' => $departement->getLibelle(), 'couleur' => $departement->getCouleur()];
            }
        }
        $this->departements = array_values($pastilles);
    }
}
