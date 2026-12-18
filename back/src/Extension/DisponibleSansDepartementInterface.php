<?php

declare(strict_types=1);

namespace App\Extension;

/**
 * Ressource rattachée à un département, mais visible de tous les établissements quand elle n'en a pas
 * (un modèle national, par exemple). Elle porte une relation « departement ».
 */
interface DisponibleSansDepartementInterface
{
}
