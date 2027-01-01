<?php

declare(strict_types=1);

namespace App\Assistant;

use App\Assistant\Exception\ModeleIndisponibleException;

interface ModeleInterface
{
    public function estConfigure(): bool;

    /**
     * @param list<array<string, mixed>> $messages format « chat completions »
     * @param list<array<string, mixed>> $outils
     * @param float                      $delai    durée maximale de l'échange, en secondes
     *
     * @return array{contenu: string, appels: list<array{id: string, nom: string, arguments: string}>}
     *
     * @throws ModeleIndisponibleException
     */
    public function repondre(array $messages, array $outils, float $delai): array;
}
