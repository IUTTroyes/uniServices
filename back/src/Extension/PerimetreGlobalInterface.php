<?php

declare(strict_types=1);

namespace App\Extension;

/** Un package indique si la personne connectée a une vue globale (toute l'instance) sur ses données. */
interface PerimetreGlobalInterface
{
    /** Clé du module, telle que le front la lit dans `globaux`. */
    public function module(): string;

    public function global(): bool;
}
