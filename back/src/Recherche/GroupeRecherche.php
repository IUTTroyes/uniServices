<?php

namespace App\Recherche;

final readonly class GroupeRecherche
{
    /**
     * @param list<ResultatRecherche> $resultats
     * @param int                     $total     nombre de correspondances dans le périmètre, avant la limite
     */
    public function __construct(
        public string $type,
        public string $libelle,
        public int $total,
        public array $resultats,
    ) {
    }
}
