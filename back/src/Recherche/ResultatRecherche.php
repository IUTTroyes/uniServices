<?php

namespace App\Recherche;

/** Résultat de la recherche globale, de même forme pour toutes les catégories. */
final readonly class ResultatRecherche
{
    public function __construct(
        public string $type,
        public int|string $id,
        public string $titre,
        public string $sousTitre,
        public string $icone,
        /** Chemin du routeur Vue, sans le préfixe « /app ». */
        public string $lien,
    ) {
    }
}
